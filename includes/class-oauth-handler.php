<?php
/**
 * Drives the OAuth2 authorization-code flow (with PKCE) for Google Drive,
 * Dropbox, and OneDrive via admin-post.php endpoints. Amazon S3 uses static
 * keys and never goes through this class.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CMO_OAuth_Handler {

	public function __construct() {
		add_action( 'admin_post_cmo_oauth_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_cmo_oauth_callback', array( $this, 'handle_callback' ) );
		add_action( 'admin_post_cmo_oauth_disconnect', array( $this, 'handle_disconnect' ) );
	}

	/**
	 * Always HTTPS: Google, Dropbox and Microsoft only accept HTTPS redirect
	 * URIs for non-localhost sites, and the authorization code must not
	 * travel over plain HTTP.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=cmo_oauth_callback', 'https' );
	}

	private function check_access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'loom-cloud-media-offload' ), 403 );
		}
	}

	/**
	 * @param string $provider
	 * @return string
	 */
	private static function state_key( $provider ) {
		return 'cmo_oauth_' . get_current_user_id() . '_' . $provider;
	}

	/**
	 * @param int $length
	 * @return string
	 */
	private static function random_token( $length ) {
		$bytes = random_bytes( $length );
		return substr( rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ), 0, $length );
	}

	public function handle_connect() {
		$this->check_access();
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		if ( ! CMO_Settings::is_oauth_provider( $provider ) ) {
			wp_die( esc_html__( 'Unknown storage provider.', 'loom-cloud-media-offload' ), 400 );
		}
		check_admin_referer( 'cmo_oauth_connect_' . $provider );

		$settings = CMO_Settings::get_settings();
		$id_field = 'dropbox' === $provider ? 'app_key' : 'client_id';
		if ( '' === $settings[ $provider ][ $id_field ] ) {
			CMO_Admin_Page::add_notice( 'error', __( 'Save the app credentials before connecting.', 'loom-cloud-media-offload' ) );
			$this->redirect_to_settings( $provider );
		}

		$state    = self::random_token( 32 );
		$verifier = self::random_token( 64 );
		set_transient(
			self::state_key( $provider ),
			array(
				'state'    => $state,
				'verifier' => $verifier,
			),
			10 * MINUTE_IN_SECONDS
		);

		$common = array(
			'redirect_uri'          => self::redirect_uri(),
			'response_type'         => 'code',
			'state'                 => $provider . ':' . $state,
			'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
			'code_challenge_method' => 'S256',
		);

		if ( 'google_drive' === $provider ) {
			$url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
				array_merge(
					$common,
					array(
						'client_id'   => $settings['google_drive']['client_id'],
						'scope'       => 'https://www.googleapis.com/auth/drive.file openid email',
						'access_type' => 'offline',
						'prompt'      => 'consent',
					)
				)
			);
		} elseif ( 'dropbox' === $provider ) {
			$url = 'https://www.dropbox.com/oauth2/authorize?' . http_build_query(
				array_merge(
					$common,
					array(
						'client_id'         => $settings['dropbox']['app_key'],
						'token_access_type' => 'offline',
					)
				)
			);
		} else {
			$url = 'https://login.microsoftonline.com/' . rawurlencode( $settings['onedrive']['tenant'] ? $settings['onedrive']['tenant'] : 'common' ) . '/oauth2/v2.0/authorize?' . http_build_query(
				array_merge(
					$common,
					array(
						'client_id'     => $settings['onedrive']['client_id'],
						'response_mode' => 'query',
						'scope'         => CMO_Provider_OneDrive::SCOPE,
					)
				)
			);
		}

		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed provider authorization URLs.
		exit;
	}

	public function handle_callback() {
		$this->check_access();

		$raw_state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the OAuth state is the CSRF token.
		$parts     = explode( ':', $raw_state, 2 );
		$provider  = $parts[0];
		$state     = isset( $parts[1] ) ? $parts[1] : '';

		if ( ! CMO_Settings::is_oauth_provider( $provider ) ) {
			wp_die( esc_html__( 'Unknown storage provider.', 'loom-cloud-media-offload' ), 400 );
		}

		$stored = get_transient( self::state_key( $provider ) );
		delete_transient( self::state_key( $provider ) );

		if ( '' === $state || ! is_array( $stored ) || empty( $stored['state'] ) || ! hash_equals( $stored['state'], $state ) ) {
			wp_die( esc_html__( 'Invalid or expired authorization request. Please try connecting again.', 'loom-cloud-media-offload' ), 400 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- state verified above.
		if ( isset( $_GET['error'] ) ) {
			$reason = isset( $_GET['error_description'] )
				? sanitize_text_field( wp_unslash( $_GET['error_description'] ) )
				: sanitize_text_field( wp_unslash( $_GET['error'] ) );
			/* translators: %s: error message from the storage provider */
			CMO_Admin_Page::add_notice( 'error', sprintf( __( 'Connection failed: %s', 'loom-cloud-media-offload' ), $reason ) );
			$this->redirect_to_settings( $provider );
		}

		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable
		if ( '' === $code ) {
			CMO_Admin_Page::add_notice( 'error', __( 'Connection failed: the provider did not return an authorization code.', 'loom-cloud-media-offload' ) );
			$this->redirect_to_settings( $provider );
		}

		$token = $this->exchange_code( $provider, $code, $stored['verifier'] );
		if ( is_wp_error( $token ) ) {
			/* translators: %s: error message from the storage provider */
			CMO_Admin_Page::add_notice( 'error', sprintf( __( 'Connection failed: %s', 'loom-cloud-media-offload' ), $token->get_error_message() ) );
			$this->redirect_to_settings( $provider );
		}

		CMO_Settings::update_provider_token( $provider, $token );

		$email = $this->fetch_account_email( $provider, $token['access_token'] );
		CMO_Settings::update_provider_account_email( $provider, $email );

		CMO_Logger::log(
			'info',
			/* translators: %s: provider name */
			sprintf( __( 'Connected to %s.', 'loom-cloud-media-offload' ), CMO_Settings::label( $provider ) )
		);
		CMO_Admin_Page::add_notice( 'success', __( 'Connected successfully. Use "Test Connection" to confirm files load over HTTPS.', 'loom-cloud-media-offload' ) );
		$this->redirect_to_settings( $provider );
	}

	/**
	 * @param string $provider
	 * @param string $access_token
	 * @return string
	 */
	private function fetch_account_email( $provider, $access_token ) {
		$args = array(
			'timeout' => 15,
			'headers' => array( 'Authorization' => 'Bearer ' . $access_token ),
		);
		if ( 'google_drive' === $provider ) {
			$body = CMO_Http::json( CMO_Http::request( 'https://openidconnect.googleapis.com/v1/userinfo', $args ) );
			return isset( $body['email'] ) ? (string) $body['email'] : '';
		}
		if ( 'dropbox' === $provider ) {
			$args['method']                  = 'POST';
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = 'null';
			$body                            = CMO_Http::json( CMO_Http::request( 'https://api.dropboxapi.com/2/users/get_current_account', $args ) );
			return isset( $body['email'] ) ? (string) $body['email'] : '';
		}
		$body = CMO_Http::json( CMO_Http::request( 'https://graph.microsoft.com/v1.0/me?$select=mail,userPrincipalName', $args ) );
		if ( ! empty( $body['mail'] ) ) {
			return (string) $body['mail'];
		}
		return isset( $body['userPrincipalName'] ) ? (string) $body['userPrincipalName'] : '';
	}

	/**
	 * @param string $provider
	 * @param string $code
	 * @param string $verifier PKCE code verifier.
	 * @return array|WP_Error
	 */
	private function exchange_code( $provider, $code, $verifier ) {
		$settings = CMO_Settings::get_decrypted_settings();
		$body     = array(
			'code'          => $code,
			'redirect_uri'  => self::redirect_uri(),
			'grant_type'    => 'authorization_code',
			'code_verifier' => $verifier,
		);

		if ( 'google_drive' === $provider ) {
			$endpoint              = 'https://oauth2.googleapis.com/token';
			$body['client_id']     = $settings['google_drive']['client_id'];
			$body['client_secret'] = $settings['google_drive']['client_secret'];
		} elseif ( 'dropbox' === $provider ) {
			$endpoint              = 'https://api.dropboxapi.com/oauth2/token';
			$body['client_id']     = $settings['dropbox']['app_key'];
			$body['client_secret'] = $settings['dropbox']['app_secret'];
		} else {
			$tenant                = $settings['onedrive']['tenant'] ? $settings['onedrive']['tenant'] : 'common';
			$endpoint              = 'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/token';
			$body['client_id']     = $settings['onedrive']['client_id'];
			$body['client_secret'] = $settings['onedrive']['client_secret'];
			$body['scope']         = CMO_Provider_OneDrive::SCOPE;
		}

		$response = CMO_Http::request(
			$endpoint,
			array(
				'method' => 'POST',
				'body'   => $body,
			)
		);
		$data     = CMO_Http::json( $response );
		if ( ! CMO_Http::is_success( $response ) || empty( $data['access_token'] ) ) {
			return CMO_Http::error( 'cmo_token_exchange_failed', __( 'Completing the authorization', 'loom-cloud-media-offload' ), $response );
		}

		return array(
			'access_token'  => (string) $data['access_token'],
			'refresh_token' => isset( $data['refresh_token'] ) ? (string) $data['refresh_token'] : '',
			'expires_at'    => time() + ( isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600 ),
		);
	}

	public function handle_disconnect() {
		$this->check_access();
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		if ( ! CMO_Settings::is_oauth_provider( $provider ) ) {
			wp_die( esc_html__( 'Unknown storage provider.', 'loom-cloud-media-offload' ), 400 );
		}
		check_admin_referer( 'cmo_oauth_disconnect_' . $provider );
		CMO_Settings::clear_provider_token( $provider );
		CMO_Admin_Page::add_notice( 'info', __( 'Disconnected. Files already offloaded keep their links, but they can no longer be repaired or moved until you reconnect.', 'loom-cloud-media-offload' ) );
		$this->redirect_to_settings( $provider );
	}

	/**
	 * @param string $provider
	 */
	private function redirect_to_settings( $provider ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => CMO_Admin_Page::PAGE_SLUG,
					'tab'  => $provider,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
