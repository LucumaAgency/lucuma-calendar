<?php
namespace LucumaCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cliente mínimo de Google Calendar (OAuth 2.0 + REST), sin dependencias.
 */
class Google {

	const OPTION = 'lucuma_calendar_google';
	const API    = 'https://www.googleapis.com/calendar/v3';
	const SCOPES = array(
		'openid',
		'email',
		'https://www.googleapis.com/auth/calendar.events',
		'https://www.googleapis.com/auth/calendar.freebusy',
	);

	/** 'lucuma' = conexión de un clic vía el broker de Lucuma; 'own' = credenciales propias del sitio. */
	public static function mode() {
		return 'own' === Settings::get()['auth_mode'] ? 'own' : 'lucuma';
	}

	public static function broker_url( $path ) {
		return trailingslashit( Settings::get()['broker_url'] ) . 'wp-json/' . Broker::NS . '/' . $path;
	}

	public static function redirect_uri() {
		return rest_url( 'lucuma-calendar/v1/oauth' );
	}

	private static function tokens() {
		$t = get_option( self::OPTION, array() );
		return is_array( $t ) ? $t : array();
	}

	public static function is_connected() {
		$t = self::tokens();
		return ! empty( $t['refresh_token'] );
	}

	public static function status() {
		$t = self::tokens();
		return array(
			'connected' => ! empty( $t['refresh_token'] ),
			'email'     => $t['email'] ?? '',
			'mode'      => $t['mode'] ?? '',
			'error'     => $t['error'] ?? '',
		);
	}

	public static function auth_url() {
		$s     = Settings::get();
		$state = wp_generate_password( 32, false );
		set_transient( 'lucuma_cal_state_' . $state, get_current_user_id(), 15 * MINUTE_IN_SECONDS );

		if ( 'lucuma' === self::mode() ) {
			return add_query_arg(
				array(
					'return' => rawurlencode( self::redirect_uri() ),
					'state'  => $state,
				),
				self::broker_url( 'connect' )
			);
		}

		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
			array(
				'client_id'              => $s['client_id'],
				'redirect_uri'           => self::redirect_uri(),
				'response_type'          => 'code',
				'scope'                  => implode( ' ', self::SCOPES ),
				'access_type'            => 'offline',
				'prompt'                 => 'consent',
				'include_granted_scopes' => 'true',
				'state'                  => $state,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Callback OAuth (ruta REST pública: la seguridad la da el "state" de un solo uso).
	 */
	public static function handle_callback( \WP_REST_Request $r ) {
		$back  = admin_url( 'admin.php?page=' . Settings::SLUG );
		$go    = function ( $msg ) use ( $back ) {
			$res = new \WP_REST_Response( null, 302 );
			$res->header( 'Location', add_query_arg( 'lc_msg', $msg, $back ) );
			return $res;
		};
		$state = (string) $r->get_param( 'state' );

		if ( '' === $state || false === get_transient( 'lucuma_cal_state_' . $state ) ) {
			return $go( 'oauth_state' );
		}
		delete_transient( 'lucuma_cal_state_' . $state );

		if ( $r->get_param( 'error' ) ) {
			return $go( 'access_denied' === $r->get_param( 'error' ) ? 'oauth_denied' : 'oauth_token' );
		}

		// Conexión vía broker de Lucuma: canjear el código de un solo uso por los tokens.
		if ( $r->get_param( 'handoff' ) ) {
			$res = wp_remote_post(
				self::broker_url( 'handoff' ),
				array(
					'timeout' => 15,
					'body'    => array(
						'handoff' => (string) $r->get_param( 'handoff' ),
						'state'   => $state,
					),
				)
			);
			$d = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );
			if ( empty( $d['access_token'] ) ) {
				return $go( 'oauth_token' );
			}
			if ( empty( $d['refresh_token'] ) ) {
				return $go( 'oauth_no_refresh' );
			}
			self::save_tokens( $d['refresh_token'], $d['access_token'], $d['expires_in'] ?? 3600, $d['email'] ?? '', 'lucuma' );
			return $go( 'connected' );
		}

		if ( ! $r->get_param( 'code' ) ) {
			return $go( 'oauth_denied' );
		}

		$s   = Settings::get();
		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => (string) $r->get_param( 'code' ),
					'client_id'     => $s['client_id'],
					'client_secret' => $s['client_secret'],
					'redirect_uri'  => self::redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);
		$d = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );

		if ( empty( $d['access_token'] ) ) {
			return $go( 'oauth_token' );
		}
		if ( empty( $d['refresh_token'] ) ) {
			return $go( 'oauth_no_refresh' );
		}

		$email = '';
		$info  = wp_remote_get(
			'https://openidconnect.googleapis.com/v1/userinfo',
			array(
				'timeout' => 10,
				'headers' => array( 'Authorization' => 'Bearer ' . $d['access_token'] ),
			)
		);
		if ( ! is_wp_error( $info ) ) {
			$u     = json_decode( wp_remote_retrieve_body( $info ), true );
			$email = sanitize_email( $u['email'] ?? '' );
		}

		self::save_tokens( $d['refresh_token'], $d['access_token'], $d['expires_in'] ?? 3600, $email, 'own' );
		return $go( 'connected' );
	}

	private static function save_tokens( $refresh, $access, $expires_in, $email, $mode ) {
		update_option(
			self::OPTION,
			array(
				'refresh_token' => $refresh,
				'access_token'  => $access,
				'expires'       => time() + (int) $expires_in - 60,
				'email'         => sanitize_email( $email ),
				'mode'          => $mode,
				'error'         => '',
			),
			false
		);
	}

	public static function disconnect() {
		$t = self::tokens();
		if ( ! empty( $t['refresh_token'] ) ) {
			wp_remote_post(
				'https://oauth2.googleapis.com/revoke',
				array(
					'timeout' => 10,
					'body'    => array( 'token' => $t['refresh_token'] ),
				)
			);
		}
		delete_option( self::OPTION );
	}

	private static function access_token() {
		$t = self::tokens();
		if ( empty( $t['refresh_token'] ) ) {
			return new \WP_Error( 'lc_not_connected', 'Google Calendar no está conectado.' );
		}
		if ( ! empty( $t['access_token'] ) && ( $t['expires'] ?? 0 ) > time() ) {
			return $t['access_token'];
		}

		$s = Settings::get();
		if ( 'lucuma' === ( $t['mode'] ?? 'own' ) ) {
			$res = wp_remote_post(
				self::broker_url( 'refresh' ),
				array(
					'timeout' => 15,
					'body'    => array( 'refresh_token' => $t['refresh_token'] ),
				)
			);
		} else {
			$res = wp_remote_post(
				'https://oauth2.googleapis.com/token',
				array(
					'timeout' => 15,
					'body'    => array(
						'client_id'     => $s['client_id'],
						'client_secret' => $s['client_secret'],
						'refresh_token' => $t['refresh_token'],
						'grant_type'    => 'refresh_token',
					),
				)
			);
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$d = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $d['access_token'] ) ) {
			$err        = $d['error'] ?? 'token_error';
			$t['error'] = 'invalid_grant' === $err ? 'Google revocó el acceso (invalid_grant)' : $err;
			update_option( self::OPTION, $t, false );
			return new \WP_Error( 'lc_token', 'No se pudo renovar el acceso a Google: ' . $err );
		}

		$t['access_token'] = $d['access_token'];
		$t['expires']      = time() + (int) ( $d['expires_in'] ?? 3600 ) - 60;
		$t['error']        = '';
		update_option( self::OPTION, $t, false );
		return $t['access_token'];
	}

	private static function request( $method, $url, $body = null ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$d    = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			$msg = $d['error']['message'] ?? ( 'HTTP ' . $code );
			return new \WP_Error( 'lc_google_' . $code, 'Google Calendar: ' . $msg, array( 'status' => $code ) );
		}
		return is_array( $d ) ? $d : array();
	}

	/**
	 * Intervalos ocupados [[inicio_ts, fin_ts], ...] en los calendarios indicados.
	 */
	public static function freebusy( $from_ts, $to_ts, array $calendars ) {
		$items = array();
		foreach ( $calendars as $id ) {
			$items[] = array( 'id' => $id );
		}
		$d = self::request(
			'POST',
			self::API . '/freeBusy',
			array(
				'timeMin' => gmdate( 'Y-m-d\TH:i:s\Z', $from_ts ),
				'timeMax' => gmdate( 'Y-m-d\TH:i:s\Z', $to_ts ),
				'items'   => $items,
			)
		);
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$busy = array();
		foreach ( (array) ( $d['calendars'] ?? array() ) as $id => $cal ) {
			if ( ! empty( $cal['errors'] ) ) {
				return new \WP_Error( 'lc_freebusy', 'Google no dejó leer el calendario ' . $id . ' (' . ( $cal['errors'][0]['reason'] ?? 'error' ) . ').' );
			}
			foreach ( (array) ( $cal['busy'] ?? array() ) as $b ) {
				$busy[] = array( strtotime( $b['start'] ), strtotime( $b['end'] ) );
			}
		}
		return $busy;
	}

	public static function create_event( $calendar_id, array $event, $with_meet ) {
		$url = self::API . '/calendars/' . rawurlencode( $calendar_id ) . '/events?sendUpdates=all';
		if ( $with_meet ) {
			$url                    .= '&conferenceDataVersion=1';
			$event['conferenceData'] = array(
				'createRequest' => array(
					'requestId'             => wp_generate_uuid4(),
					'conferenceSolutionKey' => array( 'type' => 'hangoutsMeet' ),
				),
			);
		}
		return self::request( 'POST', $url, $event );
	}

	public static function delete_event( $calendar_id, $event_id ) {
		$url = self::API . '/calendars/' . rawurlencode( $calendar_id ) . '/events/' . rawurlencode( $event_id ) . '?sendUpdates=all';
		return self::request( 'DELETE', $url );
	}
}
