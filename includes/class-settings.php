<?php
/**
 * Owns the `cmo_settings` option: schema defaults, sanitized reads/writes,
 * secret encryption, and building configured provider instances.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_Settings {

	const OPTION_KEY = 'cmo_settings';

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
			's3'              => array(
				'access_key' => '',
				'secret_key' => '',
				'region'     => 'us-east-1',
				'bucket'     => '',
				'endpoint'   => '',
				'path_style' => false,
				'acl'        => 'public-read',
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

	private static function merge_defaults( array $stored ) {
		$defaults = self::defaults();
		foreach ( $defaults as $key => $value ) {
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
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return self::merge_defaults( $stored );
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
				if ( '' !== $settings[ $provider ][ $field ] ) {
					$settings[ $provider ][ $field ] = CMO_Encryption::decrypt( $settings[ $provider ][ $field ] );
				}
			}
		}
		return $settings;
	}

	/**
	 * Saves general + per-provider connection settings (access keys, bucket
	 * names, folder paths, ...). Never touches OAuth tokens; use
	 * update_provider_token()/clear_provider_token() for those. Caller is
	 * responsible for the capability check and nonce verification.
	 *
	 * @param array $input Raw, unsanitized input (e.g. from $_POST).
	 */
	public static function update_settings( array $input ) {
		$current = self::get_settings();

		$current['active_provider'] = sanitize_key( isset( $input['active_provider'] ) ? $input['active_provider'] : $current['active_provider'] );
		$current['delete_local']    = ! empty( $input['delete_local'] );

		if ( isset( $input['s3'] ) && is_array( $input['s3'] ) ) {
			$s3 = $input['s3'];
			$current['s3']['access_key'] = sanitize_text_field( isset( $s3['access_key'] ) ? $s3['access_key'] : $current['s3']['access_key'] );
			$current['s3']['region']     = sanitize_text_field( isset( $s3['region'] ) ? $s3['region'] : $current['s3']['region'] );
			$current['s3']['bucket']     = sanitize_text_field( isset( $s3['bucket'] ) ? $s3['bucket'] : $current['s3']['bucket'] );
			$current['s3']['endpoint']   = esc_url_raw( isset( $s3['endpoint'] ) ? $s3['endpoint'] : $current['s3']['endpoint'] );
			$current['s3']['path_style'] = ! empty( $s3['path_style'] );
			$current['s3']['acl']        = in_array( isset( $s3['acl'] ) ? $s3['acl'] : '', array( 'public-read', 'private', 'none' ), true )
				? $s3['acl']
				: $current['s3']['acl'];
			if ( ! empty( $s3['secret_key'] ) ) {
				$current['s3']['secret_key'] = CMO_Encryption::encrypt( sanitize_text_field( $s3['secret_key'] ) );
			}
		}

		if ( isset( $input['google_drive'] ) && is_array( $input['google_drive'] ) ) {
			$gd = $input['google_drive'];
			$current['google_drive']['client_id'] = sanitize_text_field( isset( $gd['client_id'] ) ? $gd['client_id'] : $current['google_drive']['client_id'] );
			$current['google_drive']['folder_id'] = sanitize_text_field( isset( $gd['folder_id'] ) ? $gd['folder_id'] : $current['google_drive']['folder_id'] );
			if ( ! empty( $gd['client_secret'] ) ) {
				$current['google_drive']['client_secret'] = CMO_Encryption::encrypt( sanitize_text_field( $gd['client_secret'] ) );
			}
		}

		if ( isset( $input['dropbox'] ) && is_array( $input['dropbox'] ) ) {
			$db = $input['dropbox'];
			$current['dropbox']['app_key']     = sanitize_text_field( isset( $db['app_key'] ) ? $db['app_key'] : $current['dropbox']['app_key'] );
			$current['dropbox']['folder_path'] = sanitize_text_field( isset( $db['folder_path'] ) ? $db['folder_path'] : $current['dropbox']['folder_path'] );
			if ( ! empty( $db['app_secret'] ) ) {
				$current['dropbox']['app_secret'] = CMO_Encryption::encrypt( sanitize_text_field( $db['app_secret'] ) );
			}
		}

		if ( isset( $input['onedrive'] ) && is_array( $input['onedrive'] ) ) {
			$od = $input['onedrive'];
			$current['onedrive']['client_id']   = sanitize_text_field( isset( $od['client_id'] ) ? $od['client_id'] : $current['onedrive']['client_id'] );
			$current['onedrive']['tenant']      = sanitize_text_field( ! empty( $od['tenant'] ) ? $od['tenant'] : 'common' );
			$current['onedrive']['folder_path'] = sanitize_text_field( isset( $od['folder_path'] ) ? $od['folder_path'] : $current['onedrive']['folder_path'] );
			if ( ! empty( $od['client_secret'] ) ) {
				$current['onedrive']['client_secret'] = CMO_Encryption::encrypt( sanitize_text_field( $od['client_secret'] ) );
			}
		}

		update_option( self::OPTION_KEY, $current );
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
		if ( ! isset( self::$secret_fields[ $provider ] ) || 's3' === $provider ) {
			return;
		}
		$current = self::get_settings();

		$refresh_token = isset( $token['refresh_token'] ) ? $token['refresh_token'] : '';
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
		if ( ! isset( self::$secret_fields[ $provider ] ) || 's3' === $provider ) {
			return;
		}
		$current                                = self::get_settings();
		$current[ $provider ]['account_email']  = sanitize_email( $email );
		update_option( self::OPTION_KEY, $current );
	}

	/** @param string $provider */
	public static function clear_provider_token( $provider ) {
		if ( ! isset( self::$secret_fields[ $provider ] ) || 's3' === $provider ) {
			return;
		}
		$current = self::get_settings();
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
	public static function is_connected( $provider ) {
		$settings = self::get_settings();
		if ( 's3' === $provider ) {
			return '' !== $settings['s3']['access_key'] && '' !== $settings['s3']['secret_key'] && '' !== $settings['s3']['bucket'];
		}
		return isset( $settings[ $provider ] ) && '' !== $settings[ $provider ]['refresh_token'];
	}

	/**
	 * Builds a ready-to-use provider instance, wired to persist refreshed
	 * OAuth tokens back to the options table automatically.
	 *
	 * @param string $provider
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
				$config['token_updater'] = array( 'CMO_Settings', 'token_updater_google_drive' );
				return new CMO_Provider_Google_Drive( $config );

			case 'dropbox':
				$config                  = $settings['dropbox'];
				$config['token_updater'] = array( 'CMO_Settings', 'token_updater_dropbox' );
				return new CMO_Provider_Dropbox( $config );

			case 'onedrive':
				$config                  = $settings['onedrive'];
				$config['token_updater'] = array( 'CMO_Settings', 'token_updater_onedrive' );
				return new CMO_Provider_OneDrive( $config );

			default:
				return new WP_Error( 'cmo_no_provider', __( 'No storage provider is configured.', 'cloud-media-offload' ) );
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
