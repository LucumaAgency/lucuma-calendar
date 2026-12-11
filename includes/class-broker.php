<?php
namespace LucumaCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modo broker: el sitio de Lucuma guarda UNA app OAuth de Google y hace de intermediario,
 * para que cada cliente conecte su Google con un solo clic (sin crear proyecto en Google Cloud).
 *
 * Se activa en el wp-config.php del sitio broker (lucumaagency.com):
 *   define( 'LUCUMA_CAL_BROKER_CLIENT_ID', '…apps.googleusercontent.com' );
 *   define( 'LUCUMA_CAL_BROKER_CLIENT_SECRET', '…' );
 *   define( 'LUCUMA_CAL_BROKER_ALLOWED_HOSTS', 'cliente1.com,cliente2.pe' ); // opcional
 *
 * El broker no guarda tokens: entrega el refresh token al sitio del cliente (una sola vez) y
 * después solo lo canjea por access tokens, porque eso requiere el client secret.
 */
class Broker {

	const NS = 'lucuma-calendar/v1/broker';

	public static function enabled() {
		return defined( 'LUCUMA_CAL_BROKER_CLIENT_ID' ) && defined( 'LUCUMA_CAL_BROKER_CLIENT_SECRET' )
			&& LUCUMA_CAL_BROKER_CLIENT_ID && LUCUMA_CAL_BROKER_CLIENT_SECRET;
	}

	public static function init() {
		if ( self::enabled() ) {
			add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		}
	}

	public static function callback_uri() {
		return rest_url( self::NS . '/callback' );
	}

	public static function routes() {
		$open = '__return_true';
		register_rest_route( self::NS, '/connect', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'connect' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/callback', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'callback' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/handoff', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'handoff' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/refresh', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'refresh' ), 'permission_callback' => $open ) );
	}

	/* ---------- utilidades ---------- */

	private static function b64( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
	}

	private static function unb64( $s ) {
		return base64_decode( strtr( $s, '-_', '+/' ) );
	}

	private static function sign( $data ) {
		return hash_hmac( 'sha256', $data, LUCUMA_CAL_BROKER_CLIENT_SECRET . wp_salt( 'auth' ) );
	}

	private static function redirect( $url ) {
		$res = new \WP_REST_Response( null, 302 );
		$res->header( 'Location', $url );
		return $res;
	}

	private static function error( $msg, $status = 400 ) {
		return new \WP_Error( 'lc_broker', $msg, array( 'status' => $status ) );
	}

	/** Solo se acepta volver al endpoint OAuth del plugin, por https y (si se configuró) a hosts permitidos. */
	private static function valid_return( $url ) {
		$p = wp_parse_url( $url );
		if ( empty( $p['host'] ) || 'https' !== ( $p['scheme'] ?? '' ) ) {
			return false;
		}
		$path_ok  = preg_match( '#/wp-json/lucuma-calendar/v1/oauth/?$#', $p['path'] ?? '' );
		$query_ok = isset( $p['query'] ) && false !== strpos( urldecode( $p['query'] ), 'rest_route=/lucuma-calendar/v1/oauth' );
		if ( ! $path_ok && ! $query_ok ) {
			return false;
		}
		if ( defined( 'LUCUMA_CAL_BROKER_ALLOWED_HOSTS' ) && LUCUMA_CAL_BROKER_ALLOWED_HOSTS ) {
			$allowed = array_map( 'trim', explode( ',', strtolower( LUCUMA_CAL_BROKER_ALLOWED_HOSTS ) ) );
			$host    = strtolower( preg_replace( '/^www\./', '', $p['host'] ) );
			if ( ! in_array( $host, $allowed, true ) && ! in_array( 'www.' . $host, $allowed, true ) ) {
				return false;
			}
		}
		return true;
	}

	private static function limit( $key, $max ) {
		$k = 'lcb_rl_' . md5( $key );
		$n = (int) get_transient( $k );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	/* ---------- endpoints ---------- */

	/** GET /broker/connect?return=…&state=…  → Google */
	public static function connect( \WP_REST_Request $r ) {
		$return = esc_url_raw( (string) $r->get_param( 'return' ) );
		$state  = sanitize_text_field( (string) $r->get_param( 'state' ) );
		if ( ! $return || ! $state || ! self::valid_return( $return ) ) {
			return self::error( 'Sitio no autorizado para conectar con Lucuma Calendar.', 403 );
		}

		$payload = self::b64( wp_json_encode( array( 'r' => $return, 's' => $state, 't' => time() ) ) );
		$gstate  = $payload . '.' . self::sign( $payload );

		return self::redirect(
			'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
				array(
					'client_id'     => LUCUMA_CAL_BROKER_CLIENT_ID,
					'redirect_uri'  => self::callback_uri(),
					'response_type' => 'code',
					'scope'         => implode( ' ', Google::SCOPES ),
					'access_type'   => 'offline',
					'prompt'        => 'consent',
					'state'         => $gstate,
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			)
		);
	}

	/** GET /broker/callback  (Google vuelve aquí) → sitio del cliente con un código de un solo uso. */
	public static function callback( \WP_REST_Request $r ) {
		$parts = explode( '.', (string) $r->get_param( 'state' ) );
		if ( 2 !== count( $parts ) || ! hash_equals( self::sign( $parts[0] ), $parts[1] ) ) {
			return self::error( 'Estado inválido.', 400 );
		}
		$st = json_decode( self::unb64( $parts[0] ), true );
		if ( ! is_array( $st ) || time() - (int) ( $st['t'] ?? 0 ) > 15 * MINUTE_IN_SECONDS || ! self::valid_return( $st['r'] ?? '' ) ) {
			return self::error( 'La conexión expiró. Vuelve a intentarlo desde tu sitio.', 400 );
		}
		$back = function ( $args ) use ( $st ) {
			return self::redirect( add_query_arg( array_merge( array( 'state' => rawurlencode( $st['s'] ) ), $args ), $st['r'] ) );
		};

		if ( $r->get_param( 'error' ) || ! $r->get_param( 'code' ) ) {
			return $back( array( 'error' => 'access_denied' ) );
		}

		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => (string) $r->get_param( 'code' ),
					'client_id'     => LUCUMA_CAL_BROKER_CLIENT_ID,
					'client_secret' => LUCUMA_CAL_BROKER_CLIENT_SECRET,
					'redirect_uri'  => self::callback_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);
		$d = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $d['access_token'] ) ) {
			return $back( array( 'error' => 'token' ) );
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

		$code = wp_generate_password( 40, false );
		set_transient(
			'lcb_h_' . $code,
			array(
				'refresh_token' => $d['refresh_token'] ?? '',
				'access_token'  => $d['access_token'],
				'expires_in'    => (int) ( $d['expires_in'] ?? 3600 ),
				'email'         => $email,
				'state'         => $st['s'],
			),
			2 * MINUTE_IN_SECONDS
		);
		return $back( array( 'handoff' => $code ) );
	}

	/** POST /broker/handoff {handoff, state} → tokens (una sola vez, servidor a servidor). */
	public static function handoff( \WP_REST_Request $r ) {
		$code = preg_replace( '/[^A-Za-z0-9]/', '', (string) $r->get_param( 'handoff' ) );
		$data = $code ? get_transient( 'lcb_h_' . $code ) : false;
		if ( $code ) {
			delete_transient( 'lcb_h_' . $code );
		}
		if ( ! is_array( $data ) || ! hash_equals( (string) $data['state'], (string) $r->get_param( 'state' ) ) ) {
			return self::error( 'Código de conexión inválido o vencido.', 400 );
		}
		unset( $data['state'] );
		return rest_ensure_response( $data );
	}

	/** POST /broker/refresh {refresh_token} → access token nuevo. */
	public static function refresh( \WP_REST_Request $r ) {
		$rt = (string) $r->get_param( 'refresh_token' );
		if ( '' === $rt || strlen( $rt ) > 512 ) {
			return self::error( 'Falta refresh_token.' );
		}
		if ( ! self::limit( 'rt' . $rt, 120 ) ) {
			return self::error( 'Demasiadas solicitudes.', 429 );
		}
		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'client_id'     => LUCUMA_CAL_BROKER_CLIENT_ID,
					'client_secret' => LUCUMA_CAL_BROKER_CLIENT_SECRET,
					'refresh_token' => $rt,
					'grant_type'    => 'refresh_token',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return self::error( 'Google no respondió.', 502 );
		}
		$d = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $d['access_token'] ) ) {
			return rest_ensure_response( array( 'error' => $d['error'] ?? 'token_error' ) );
		}
		return rest_ensure_response(
			array(
				'access_token' => $d['access_token'],
				'expires_in'   => (int) ( $d['expires_in'] ?? 3600 ),
			)
		);
	}
}
