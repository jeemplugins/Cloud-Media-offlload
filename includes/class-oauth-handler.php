<?php
/**
 * Drives the OAuth2 authorization-code flow for Google Drive, Dropbox, and
 * OneDrive via admin-post.php endpoints. Amazon S3 uses static keys and
 * never goes through this class.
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

	/** @return string */
	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=cmo_oauth_callback' );
	}

	private function check_access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cloud-media-offload' ) );
		}
	}

	private function allowed_provider( $provider ) {
		return in_array( $provider, array( 'google_drive', 'dropbox', 'onedrive' ), true );
	}

	public function handle_connect() {
		$this->check_access();
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		if ( ! $this->allowed_provider( $provider ) ) {
			wp_die( esc_html__( 'Unknown storage provider.', 'cloud-media-offload' ) );
		}
		check_admin_referer( 'cmo_oauth_connect_' . $provider );

		$settings = CMO_Settings::get_settings();
		$state    = wp_generate_password( 32, false );
		set_transient( 'cmo_oauth_state_' . $provider, $state, 10 * MINUTE_IN_SECONDS );

		$redirect_uri = self::redirect_uri();
		$url          = '';

		if ( 'google_drive' === $provider ) {
			if ( '' === $settings['google_drive']['client_id'] ) {
				wp_die( esc_html__( 'Save a Google Drive client ID and client secret before connecting.', 'cloud-media-offload' ) );
			}
			$url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( array(
				'client_id'     => $settings['google_drive']['client_id'],
				'redirect_uri'  => $redirect_uri,
				'response_type' => 'code',
				'scope'         => 'https://www.googleapis.com/auth/drive.file openid email',
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $provider . ':' . $state,
			) );
		} elseif ( 'dropbox' === $provider ) {
			if ( '' === $settings['dropbox']['app_key'] ) {
				wp_die( esc_html__( 'Save a Dropbox app key and app secret before connecting.', 'cloud-media-offload' ) );
			}
			$url = 'https://www.dropbox.com/oauth2/authorize?' . http_build_query( array(
				'client_id'         => $settings['dropbox']['app_key'],
				'redirect_uri'      => $redirect_uri,
				'response_type'     => 'code',
				'token_access_type' => 'offline',
				'state'             => $provider . ':' . $state,
			) );
		} elseif ( 'onedrive' === $provider ) {
			if ( '' === $settings['onedrive']['client_id'] ) {
				wp_die( esc_html__( 'Save a OneDrive application (client) ID and client secret before connecting.', 'cloud-media-offload' ) );
			}
			$tenant = $settings['onedrive']['tenant'] ? $settings['onedrive']['tenant'] : 'common';
			$url    = 'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/authorize?' . http_build_query( array(
				'client_id'     => $settings['onedrive']['client_id'],
				'redirect_uri'  => $redirect_uri,
				'response_type' => 'code',
				'response_mode' => 'query',
				'scope'         => 'offline_access Files.ReadWrite',
				'state'         => $provider . ':' . $state,
			) );
		}

		wp_redirect( $url );
		exit;
	}

	public function handle_callback() {
		$this->check_access();

		$raw_state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$parts     = explode( ':', $raw_state, 2 );
		$provider  = isset( $parts[0] ) ? $parts[0] : '';
		$state     = isset( $parts[1] ) ? $parts[1] : '';

		if ( ! $this->allowed_provider( $provider ) ) {
			wp_die( esc_html__( 'Unknown storage provider.', 'cloud-media-offload' ) );
		}

		$stored_state = get_transient( 'cmo_oauth_state_' . $provider );
		delete_transient( 'cmo_oauth_state_' . $provider );

		if ( ! $state || ! is_string( $stored_state ) || '' === $stored_state || ! hash_equals( $stored_state, $state ) ) {
			wp_die( esc_html__( 'Invalid or expired authorization request. Please try connecting again.', 'cloud-media-offload' ) );
		}

		if ( isset( $_GET['error'] ) ) {
			$this->redirect_to_settings( $provider, 'error', sanitize_text_field( wp_unslash( $_GET['error'] ) ) );
			return;
		}

		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		if ( ! $code ) {
			$this->redirect_to_settings( $provider, 'error', 'missing_code' );
			return;
		}

		$token = $this->exchange_code( $provider, $code );
		if ( is_wp_error( $token ) ) {
			$this->redirect_to_settings( $provider, 'error', $token->get_error_message() );
			return;
		}

		CMO_Settings::update_provider_token( $provider, $token );

		$email = $this->fetch_account_email( $provider, $token['access_token'] );
		if ( $email ) {
			CMO_Settings::update_provider_account_email( $provider, $email );
		}

		$this->redirect_to_settings( $provider, 'connected' );
	}

	/**
	 * @param string $provider
	 * @param string $access_token
	 * @return string
	 */
	private function fetch_account_email( $provider, $access_token ) {
		if ( 'google_drive' === $provider ) {
			$response = wp_remote_get( 'https://www.googleapis.com/oauth2/v3/userinfo', array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $access_token ),
			) );
		} elseif ( 'dropbox' === $provider ) {
			$response = wp_remote_post( 'https://api.dropboxapi.com/2/users/get_current_account', array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type'  => 'application/json',
				),
				'body'    => 'null',
			) );
		} elseif ( 'onedrive' === $provider ) {
			$response = wp_remote_get( 'https://graph.microsoft.com/v1.0/me', array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $access_token ),
			) );
		} else {
			return '';
		}

		if ( is_wp_error( $response ) ) {
			return '';
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 'onedrive' === $provider ) {
			return isset( $body['mail'] ) ? $body['mail'] : ( isset( $body['userPrincipalName'] ) ? $body['userPrincipalName'] : '' );
		}
		return isset( $body['email'] ) ? $body['email'] : '';
	}

	/**
	 * @param string $provider
	 * @param string $code
	 * @return array|WP_Error
	 */
	private function exchange_code( $provider, $code ) {
		$settings     = CMO_Settings::get_settings();
		$redirect_uri = self::redirect_uri();

		if ( 'google_drive' === $provider ) {
			$response = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
				'timeout' => 30,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $settings['google_drive']['client_id'],
					'client_secret' => CMO_Encryption::decrypt( $settings['google_drive']['client_secret'] ),
					'redirect_uri'  => $redirect_uri,
					'grant_type'    => 'authorization_code',
				),
			) );
		} elseif ( 'dropbox' === $provider ) {
			$response = wp_remote_post( 'https://api.dropbox.com/oauth2/token', array(
				'timeout' => 30,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $settings['dropbox']['app_key'],
					'client_secret' => CMO_Encryption::decrypt( $settings['dropbox']['app_secret'] ),
					'redirect_uri'  => $redirect_uri,
					'grant_type'    => 'authorization_code',
				),
			) );
		} elseif ( 'onedrive' === $provider ) {
			$tenant   = $settings['onedrive']['tenant'] ? $settings['onedrive']['tenant'] : 'common';
			$response = wp_remote_post( 'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/token', array(
				'timeout' => 30,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $settings['onedrive']['client_id'],
					'client_secret' => CMO_Encryption::decrypt( $settings['onedrive']['client_secret'] ),
					'redirect_uri'  => $redirect_uri,
					'grant_type'    => 'authorization_code',
					'scope'         => 'offline_access Files.ReadWrite',
				),
			) );
		} else {
			return new WP_Error( 'cmo_unknown_provider', __( 'Unknown storage provider.', 'cloud-media-offload' ) );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			$message = isset( $body['error_description'] ) ? $body['error_description'] : __( 'Could not complete the authorization.', 'cloud-media-offload' );
			return new WP_Error( 'cmo_token_exchange_failed', $message );
		}

		return array(
			'access_token'  => $body['access_token'],
			'refresh_token' => isset( $body['refresh_token'] ) ? $body['refresh_token'] : '',
			'expires_at'    => time() + ( isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 3600 ),
		);
	}

	public function handle_disconnect() {
		$this->check_access();
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		if ( ! $this->allowed_provider( $provider ) ) {
			wp_die( esc_html__( 'Unknown storage provider.', 'cloud-media-offload' ) );
		}
		check_admin_referer( 'cmo_oauth_disconnect_' . $provider );
		CMO_Settings::clear_provider_token( $provider );
		$this->redirect_to_settings( $provider, 'disconnected' );
	}

	/**
	 * @param string $provider
	 * @param string $status
	 * @param string $message
	 */
	private function redirect_to_settings( $provider, $status, $message = '' ) {
		$url = add_query_arg( array(
			'page'        => 'cloud-media-offload',
			'tab'         => $provider,
			'cmo_status'  => $status,
			'cmo_message' => rawurlencode( $message ),
		), admin_url( 'admin.php' ) );
		wp_redirect( $url );
		exit;
	}
}
