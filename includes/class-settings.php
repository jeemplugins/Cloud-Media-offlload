<?php
/**
 * Owns the `cmo_settings` option: schema defaults, validated writes, secret
 * encryption, and building configured provider instances.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Settings {

	const OPTION_KEY = 'cmo_settings';

	/** @var string[] */
	const PROVIDERS = array( 's3', 'google_drive', 'dropbox', 'onedrive' );

	/** @var array Field names, per provider, whose values are encrypted at rest. */
	private static $secret_fields = array(
		's3'           => array( 'secret_key' ),
		'google_drive' => array( 'client_secret', 'access_token', 'refresh_token' ),
		'dropbox'      => array( 'app_secret', 'access_token', 'refresh_token' ),
		'onedrive'     => array( 'client_secret', 'access_token', 'refresh_token' ),
	);

	/** @return array */
	public static function defaults() {
		return array(
			'active_provider' => '',
			'delete_local'    => false,
			'auto_repair'     => true,
			'remote_integrity' => false,
			's3'              => array(
				'access_key' => '',
				'secret_key' => '',
				'region'     => 'us-east-1',
				'bucket'     => '',
				'endpoint'   => '',
				'path_style' => false,
				'acl'        => 'public-read',
				'prefix'     => '',
				'public_url' => '',
			),
			'google_drive'    => array(
				'client_id'     => '',
				'client_secret' => '',
				'folder_id'     => '',
				'access_token'  => '',
				'refresh_token' => '',
				'expires_at'    => 0,
				'account_email' => '',
			),
			'dropbox'         => array(
				'app_key'       => '',
				'app_secret'    => '',
				'folder_path'   => 'wp-media',
				'access_token'  => '',
				'refresh_token' => '',
				'expires_at'    => 0,
				'account_email' => '',
			),
			'onedrive'        => array(
				'client_id'     => '',
				'client_secret' => '',
				'tenant'        => 'common',
				'folder_path'   => 'wp-media',
				'access_token'  => '',
				'refresh_token' => '',
				'expires_at'    => 0,
				'account_email' => '',
			),
		);
	}

	/**
	 * @param string $provider
	 * @return string Translated label.
	 */
	public static function label( $provider ) {
		$labels = array(
			's3'           => __( 'Amazon S3', 'loom-cloud-media-offload' ),
			'google_drive' => __( 'Google Drive', 'loom-cloud-media-offload' ),
			'dropbox'      => __( 'Dropbox', 'loom-cloud-media-offload' ),
			'onedrive'     => __( 'OneDrive', 'loom-cloud-media-offload' ),
		);
		return isset( $labels[ $provider ] ) ? $labels[ $provider ] : (string) $provider;
	}

	/**
	 * @param array $stored
	 * @return array
	 */
	private static function merge_defaults( array $stored ) {
		foreach ( self::defaults() as $key => $value ) {
			if ( is_array( $value ) ) {
				$stored[ $key ] = array_merge( $value, isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array() );
			} elseif ( ! array_key_exists( $key, $stored ) ) {
				$stored[ $key ] = $value;
			}
		}
		return $stored;
	}

	/**
	 * Raw settings as stored, secrets still encrypted.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$stored = get_option( self::OPTION_KEY, array() );
		return self::merge_defaults( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Settings with every secret field and sign-in token removed, for
	 * backups. Safe to hand to the site owner.
	 *
	 * @return array
	 */
	public static function export() {
		$settings = self::get_settings();
		foreach ( self::$secret_fields as $provider => $fields ) {
			foreach ( $fields as $field ) {
				unset( $settings[ $provider ][ $field ] );
			}
			unset( $settings[ $provider ]['expires_at'] );
		}
		return $settings;
	}

	/**
	 * Settings with every provider's secret fields decrypted, for provider use only.
	 * Never render these values back into HTML.
	 *
	 * @return array
	 */
	public static function get_decrypted_settings() {
		$settings = self::get_settings();
		foreach ( self::$secret_fields as $provider => $fields ) {
			foreach ( $fields as $field ) {
				if ( '' !== (string) $settings[ $provider ][ $field ] ) {
					$settings[ $provider ][ $field ] = CMO_Encryption::decrypt( $settings[ $provider ][ $field ] );
				}
			}
		}
		return $settings;
	}

	/**
	 * Re-encrypts any secret stored in the 1.0.x (unauthenticated CBC) format.
	 */
	public static function migrate_encryption() {
		$settings = self::get_settings();
		$changed  = false;
		foreach ( self::$secret_fields as $provider => $fields ) {
			foreach ( $fields as $field ) {
				$value = (string) $settings[ $provider ][ $field ];
				if ( '' !== $value && ! CMO_Encryption::is_current_format( $value ) ) {
					$settings[ $provider ][ $field ] = CMO_Encryption::encrypt( CMO_Encryption::decrypt( $value ) );
					$changed                         = true;
				}
			}
		}
		if ( $changed ) {
			update_option( self::OPTION_KEY, $settings );
		}
	}

	/**
	 * Secrets are kept byte-for-byte apart from surrounding whitespace and
	 * control characters (sanitize_text_field() could corrupt them, e.g. by
	 * stripping "%xx" sequences).
	 *
	 * @param mixed $value
	 * @return string
	 */
	private static function sanitize_secret( $value ) {
		return trim( preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $value ) );
	}

	/**
	 * Accepts "https://host[:port]" (scheme optional). Anything that is not
	 * HTTPS is rejected: the plugin never talks to storage over plain HTTP.
	 *
	 * @param string $value
	 * @return string|WP_Error "" for empty input, "https://host[:port][/path]" otherwise.
	 */
	public static function sanitize_https_url( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $value ) ) {
			$value = 'https://' . ltrim( $value, '/' );
		}
		if ( ! CMO_Http::is_https( $value ) ) {
			return new WP_Error( 'cmo_insecure_url', __( 'Only https:// addresses are allowed. Plain http:// connections are blocked to protect your files and credentials.', 'loom-cloud-media-offload' ) );
		}
		$url   = esc_url_raw( $value, array( 'https' ) );
		$parts = wp_parse_url( $url );
		if ( ! $url || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return new WP_Error( 'cmo_invalid_url', __( 'That address is not a valid URL.', 'loom-cloud-media-offload' ) );
		}
		return 'https://' . strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . ( isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '' );
	}

	/**
	 * @param string $value
	 * @return string Relative folder path without traversal segments.
	 */
	private static function sanitize_folder( $value ) {
		$value = sanitize_text_field( (string) $value );
		return CMO_Provider_Base::clean_path( $value );
	}

	/**
	 * Saves general + per-provider connection settings. Never touches OAuth
	 * tokens; use update_provider_token()/clear_provider_token() for those.
	 * Caller is responsible for the capability check and nonce verification.
	 *
	 * @param array $input Raw, unslashed input (e.g. from $_POST).
	 * @return string[] Validation messages for fields that were not saved.
	 */
	public static function update_settings( array $input ) {
		$current = self::get_settings();
		$errors  = array();

		if ( array_key_exists( 'active_provider', $input ) ) {
			$provider                   = sanitize_key( (string) $input['active_provider'] );
			$current['active_provider'] = in_array( $provider, self::PROVIDERS, true ) ? $provider : '';
		}
		if ( array_key_exists( 'general_form', $input ) ) {
			$current['delete_local'] = ! empty( $input['delete_local'] );
			$current['auto_repair']  = ! empty( $input['auto_repair'] );
			$current['remote_integrity'] = ! empty( $input['remote_integrity'] );
		}

		if ( isset( $input['s3'] ) && is_array( $input['s3'] ) ) {
			$errors = array_merge( $errors, self::update_s3( $current, $input['s3'] ) );
		}

		if ( isset( $input['google_drive'] ) && is_array( $input['google_drive'] ) ) {
			$gd = $input['google_drive'];
			if ( isset( $gd['client_id'] ) ) {
				$current['google_drive']['client_id'] = sanitize_text_field( $gd['client_id'] );
			}
			if ( isset( $gd['folder_id'] ) ) {
				$folder = trim( (string) $gd['folder_id'] );
				if ( '' === $folder || preg_match( '/^[A-Za-z0-9_-]{5,}$/', $folder ) ) {
					$current['google_drive']['folder_id'] = $folder;
				} else {
					$errors[] = __( 'Google Drive folder ID: use only the ID from the folder URL (letters, numbers, - and _).', 'loom-cloud-media-offload' );
				}
			}
			if ( ! empty( $gd['client_secret'] ) ) {
				$current['google_drive']['client_secret'] = CMO_Encryption::encrypt( self::sanitize_secret( $gd['client_secret'] ) );
			}
		}

		if ( isset( $input['dropbox'] ) && is_array( $input['dropbox'] ) ) {
			$db = $input['dropbox'];
			if ( isset( $db['app_key'] ) ) {
				$current['dropbox']['app_key'] = sanitize_text_field( $db['app_key'] );
			}
			if ( isset( $db['folder_path'] ) ) {
				$current['dropbox']['folder_path'] = self::sanitize_folder( $db['folder_path'] );
			}
			if ( ! empty( $db['app_secret'] ) ) {
				$current['dropbox']['app_secret'] = CMO_Encryption::encrypt( self::sanitize_secret( $db['app_secret'] ) );
			}
		}

		if ( isset( $input['onedrive'] ) && is_array( $input['onedrive'] ) ) {
			$od = $input['onedrive'];
			if ( isset( $od['client_id'] ) ) {
				$current['onedrive']['client_id'] = sanitize_text_field( $od['client_id'] );
			}
			if ( isset( $od['tenant'] ) ) {
				$tenant = trim( (string) $od['tenant'] );
				if ( '' === $tenant ) {
					$current['onedrive']['tenant'] = 'common';
				} elseif ( preg_match( '/^[A-Za-z0-9.-]{1,100}$/', $tenant ) ) {
					$current['onedrive']['tenant'] = $tenant;
				} else {
					$errors[] = __( 'OneDrive tenant: use "common", "organizations", "consumers", a tenant ID or a domain name.', 'loom-cloud-media-offload' );
				}
			}
			if ( isset( $od['folder_path'] ) ) {
				$current['onedrive']['folder_path'] = self::sanitize_folder( $od['folder_path'] );
			}
			if ( ! empty( $od['client_secret'] ) ) {
				$current['onedrive']['client_secret'] = CMO_Encryption::encrypt( self::sanitize_secret( $od['client_secret'] ) );
			}
		}

		update_option( self::OPTION_KEY, $current );
		return $errors;
	}

	/**
	 * @param array $current Settings, updated in place.
	 * @param array $s3      Raw input.
	 * @return string[] Errors.
	 */
	private static function update_s3( array &$current, array $s3 ) {
		$errors = array();

		if ( isset( $s3['access_key'] ) ) {
			$current['s3']['access_key'] = self::sanitize_secret( $s3['access_key'] );
		}
		if ( isset( $s3['region'] ) ) {
			$region = strtolower( trim( (string) $s3['region'] ) );
			if ( '' === $region || preg_match( '/^[a-z0-9-]{2,32}$/', $region ) ) {
				$current['s3']['region'] = '' === $region ? 'us-east-1' : $region;
			} else {
				$errors[] = __( 'S3 region: use the region code, for example us-east-1, eu-west-2 or auto.', 'loom-cloud-media-offload' );
			}
		}
		if ( isset( $s3['bucket'] ) ) {
			$bucket = trim( (string) $s3['bucket'] );
			// Bucket names end up in the request host name, so be strict.
			if ( '' === $bucket || preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{1,61}[A-Za-z0-9]$/', $bucket ) ) {
				$current['s3']['bucket'] = $bucket;
			} else {
				$errors[] = __( 'S3 bucket name: 3-63 characters, letters, numbers, dots, hyphens and underscores only.', 'loom-cloud-media-offload' );
			}
		}
		foreach ( array(
			'endpoint'   => __( 'S3 custom endpoint', 'loom-cloud-media-offload' ),
			'public_url' => __( 'Public file URL', 'loom-cloud-media-offload' ),
		) as $field => $label ) {
			if ( ! isset( $s3[ $field ] ) ) {
				continue;
			}
			$url = self::sanitize_https_url( $s3[ $field ] );
			if ( is_wp_error( $url ) ) {
				/* translators: 1: field name, 2: validation message */
				$errors[] = sprintf( __( '%1$s: %2$s', 'loom-cloud-media-offload' ), $label, $url->get_error_message() );
			} else {
				$current['s3'][ $field ] = $url;
			}
		}
		if ( isset( $s3['prefix'] ) ) {
			$current['s3']['prefix'] = self::sanitize_folder( $s3['prefix'] );
		}
		// Unchecked checkboxes are not submitted; "form" marks a full S3 form post.
		if ( isset( $s3['form'] ) ) {
			$current['s3']['path_style'] = ! empty( $s3['path_style'] );
		}
		if ( isset( $s3['acl'] ) && in_array( $s3['acl'], array( 'public-read', 'private', 'none' ), true ) ) {
			$current['s3']['acl'] = $s3['acl'];
		}
		if ( ! empty( $s3['secret_key'] ) ) {
			$current['s3']['secret_key'] = CMO_Encryption::encrypt( self::sanitize_secret( $s3['secret_key'] ) );
		}

		return $errors;
	}

	/**
	 * Stores freshly obtained OAuth tokens for a provider. Keeps the previous
	 * refresh token if the provider didn't resend one (Dropbox, for example,
	 * only sends it on the very first authorization).
	 *
	 * @param string $provider
	 * @param array  $token
	 */
	public static function update_provider_token( $provider, array $token ) {
		if ( ! self::is_oauth_provider( $provider ) ) {
			return;
		}
		$current = self::get_settings();

		$refresh_token = isset( $token['refresh_token'] ) ? (string) $token['refresh_token'] : '';
		if ( '' === $refresh_token && '' !== $current[ $provider ]['refresh_token'] ) {
			$refresh_token = CMO_Encryption::decrypt( $current[ $provider ]['refresh_token'] );
		}

		$current[ $provider ]['access_token']  = CMO_Encryption::encrypt( isset( $token['access_token'] ) ? $token['access_token'] : '' );
		$current[ $provider ]['refresh_token'] = CMO_Encryption::encrypt( $refresh_token );
		$current[ $provider ]['expires_at']    = isset( $token['expires_at'] ) ? (int) $token['expires_at'] : 0;

		update_option( self::OPTION_KEY, $current );
	}

	/**
	 * @param string $provider
	 * @param string $email
	 */
	public static function update_provider_account_email( $provider, $email ) {
		if ( ! self::is_oauth_provider( $provider ) ) {
			return;
		}
		$current                               = self::get_settings();
		$current[ $provider ]['account_email'] = sanitize_email( $email );
		update_option( self::OPTION_KEY, $current );
	}

	/** @param string $provider */
	public static function clear_provider_token( $provider ) {
		if ( ! self::is_oauth_provider( $provider ) ) {
			return;
		}
		$current                               = self::get_settings();
		$current[ $provider ]['access_token']  = '';
		$current[ $provider ]['refresh_token'] = '';
		$current[ $provider ]['expires_at']    = 0;
		$current[ $provider ]['account_email'] = '';
		update_option( self::OPTION_KEY, $current );
	}

	/**
	 * @param string $provider
	 * @return bool
	 */
	public static function is_oauth_provider( $provider ) {
		return in_array( $provider, array( 'google_drive', 'dropbox', 'onedrive' ), true );
	}

	/**
	 * @param string $provider
	 * @return bool
	 */
	public static function is_connected( $provider ) {
		$settings = self::get_settings();
		if ( 's3' === $provider ) {
			return '' !== $settings['s3']['access_key'] && '' !== $settings['s3']['secret_key'] && '' !== $settings['s3']['bucket'];
		}
		return self::is_oauth_provider( $provider ) && '' !== $settings[ $provider ]['refresh_token'];
	}

	/**
	 * Builds a ready-to-use provider instance, wired to persist refreshed
	 * OAuth tokens back to the options table automatically.
	 *
	 * @param string $provider Defaults to the active provider.
	 * @return CMO_Provider_Interface|WP_Error
	 */
	public static function get_provider( $provider = '' ) {
		$settings = self::get_decrypted_settings();
		$provider = $provider ? $provider : $settings['active_provider'];

		switch ( $provider ) {
			case 's3':
				return new CMO_Provider_S3( $settings['s3'] );

			case 'google_drive':
				$config                  = $settings['google_drive'];
				$config['token_updater'] = array( __CLASS__, 'token_updater_google_drive' );
				return new CMO_Provider_Google_Drive( $config );

			case 'dropbox':
				$config                  = $settings['dropbox'];
				$config['token_updater'] = array( __CLASS__, 'token_updater_dropbox' );
				return new CMO_Provider_Dropbox( $config );

			case 'onedrive':
				$config                  = $settings['onedrive'];
				$config['token_updater'] = array( __CLASS__, 'token_updater_onedrive' );
				return new CMO_Provider_OneDrive( $config );

			default:
				return new WP_Error( 'cmo_no_provider', __( 'No storage provider is configured.', 'loom-cloud-media-offload' ) );
		}
	}

	/** @param array $token */
	public static function token_updater_google_drive( array $token ) {
		self::update_provider_token( 'google_drive', $token );
	}

	/** @param array $token */
	public static function token_updater_dropbox( array $token ) {
		self::update_provider_token( 'dropbox', $token );
	}

	/** @param array $token */
	public static function token_updater_onedrive( array $token ) {
		self::update_provider_token( 'onedrive', $token );
	}
}
