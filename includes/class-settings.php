<?php
namespace LucumaCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ajustes del plugin + página de administración.
 */
class Settings {

	const OPTION = 'lucuma_calendar_settings';
	const SLUG   = 'lucuma-calendar';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_lucuma_calendar_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_lucuma_calendar_disconnect', array( __CLASS__, 'disconnect' ) );
	}

	public static function defaults() {
		return array(
			'auth_mode'      => 'lucuma',
			'broker_url'     => 'https://lucumaagency.com',
			'client_id'      => '',
			'client_secret'  => '',
			'calendar_id'    => 'primary',
			'busy_calendars' => 'primary',
			'timezone'       => wp_timezone_string(),
			'duration'       => 30,
			'step'           => 30,
			'buffer'         => 0,
			'min_notice'     => 12,
			'max_days'       => 30,
			'hours'          => array(
				'1' => '09:00-13:00, 14:00-18:00',
				'2' => '09:00-13:00, 14:00-18:00',
				'3' => '09:00-13:00, 14:00-18:00',
				'4' => '09:00-13:00, 14:00-18:00',
				'5' => '09:00-13:00, 14:00-18:00',
				'6' => '',
				'0' => '',
			),
			'blocked'        => '',
			'meeting_title'  => 'Reunión con Lucuma Agency',
			'meeting_desc'   => 'Conversemos sobre tu proyecto. Elige el día y la hora que te acomoden.',
			'event_title'    => 'Reunión: {name} · Lucuma Agency',
			'event_desc'     => "Agendado desde {site}\n\nNombre: {name}\nCorreo: {email}\nTeléfono: {phone}\n\nNotas:\n{notes}",
			'create_meet'    => 1,
			'phone_required' => 0,
			'notify_email'   => get_option( 'admin_email' ),
			'accent'         => '#174FCA',
			'success_msg'    => '¡Listo! Te enviamos la invitación a tu correo.',
			'redirect_url'   => '',
			'gtm_user_data'  => 0,
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$s     = wp_parse_args( $saved, self::defaults() );
		$s['hours'] = wp_parse_args( is_array( $s['hours'] ) ? $s['hours'] : array(), self::defaults()['hours'] );
		return $s;
	}

	public static function menu() {
		add_menu_page( 'Lucuma Calendar', 'Lucuma Calendar', 'manage_options', self::SLUG, array( __CLASS__, 'page' ), 'dashicons-calendar-alt', 56 );
		add_submenu_page( self::SLUG, 'Ajustes', 'Ajustes', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting(
			'lucuma_calendar',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public static function sanitize( $in ) {
		$old = self::get();
		$d   = self::defaults();
		$in  = is_array( $in ) ? $in : array();
		$out = array();

		$out['auth_mode']     = ( $in['auth_mode'] ?? '' ) === 'own' ? 'own' : 'lucuma';
		$out['broker_url']    = untrailingslashit( esc_url_raw( $in['broker_url'] ?? '' ) ) ?: $d['broker_url'];
		$out['client_id']     = sanitize_text_field( $in['client_id'] ?? '' );
		$secret               = trim( (string) ( $in['client_secret'] ?? '' ) );
		$out['client_secret'] = '' === $secret ? $old['client_secret'] : sanitize_text_field( $secret );

		$out['calendar_id']    = sanitize_text_field( $in['calendar_id'] ?? '' ) ?: 'primary';
		$out['busy_calendars'] = sanitize_text_field( $in['busy_calendars'] ?? '' ) ?: $out['calendar_id'];

		$tz = sanitize_text_field( $in['timezone'] ?? '' );
		try {
			new \DateTimeZone( $tz );
			$out['timezone'] = $tz;
		} catch ( \Exception $e ) {
			$out['timezone'] = $old['timezone'];
			add_settings_error( self::OPTION, 'tz', 'Zona horaria no válida, se mantuvo la anterior.' );
		}

		$out['duration']   = max( 5, min( 480, absint( $in['duration'] ?? $d['duration'] ) ) );
		$out['step']       = max( 5, min( 480, absint( $in['step'] ?? $d['step'] ) ) );
		$out['buffer']     = min( 240, absint( $in['buffer'] ?? 0 ) );
		$out['min_notice'] = min( 24 * 60, absint( $in['min_notice'] ?? 0 ) );
		$out['max_days']   = max( 1, min( 365, absint( $in['max_days'] ?? $d['max_days'] ) ) );

		$out['hours'] = array();
		foreach ( array( '1', '2', '3', '4', '5', '6', '0' ) as $w ) {
			$out['hours'][ $w ] = sanitize_text_field( $in['hours'][ $w ] ?? '' );
		}

		$out['blocked']        = sanitize_textarea_field( $in['blocked'] ?? '' );
		$out['meeting_title']  = sanitize_text_field( $in['meeting_title'] ?? '' );
		$out['meeting_desc']   = sanitize_textarea_field( $in['meeting_desc'] ?? '' );
		$out['event_title']    = sanitize_text_field( $in['event_title'] ?? '' ) ?: $d['event_title'];
		$out['event_desc']     = sanitize_textarea_field( $in['event_desc'] ?? '' );
		$out['create_meet']    = empty( $in['create_meet'] ) ? 0 : 1;
		$out['phone_required'] = empty( $in['phone_required'] ) ? 0 : 1;
		$out['notify_email']   = sanitize_text_field( $in['notify_email'] ?? '' );
		$out['accent']         = sanitize_hex_color( $in['accent'] ?? '' ) ?: $d['accent'];
		$out['success_msg']    = sanitize_text_field( $in['success_msg'] ?? '' ) ?: $d['success_msg'];
		$out['redirect_url']   = esc_url_raw( $in['redirect_url'] ?? '' );
		$out['gtm_user_data']  = empty( $in['gtm_user_data'] ) ? 0 : 1;

		return $out;
	}

	/* ---------- Conexión con Google ---------- */

	public static function connect() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'lucuma_calendar_connect' ) ) {
			wp_die( 'No autorizado' );
		}
		$s = self::get();
		if ( 'own' === $s['auth_mode'] && ( ! $s['client_id'] || ! $s['client_secret'] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&lc_msg=missing_credentials' ) );
			exit;
		}
		wp_redirect( Google::auth_url() ); // Dominio externo (broker de Lucuma o accounts.google.com).
		exit;
	}

	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'lucuma_calendar_disconnect' ) ) {
			wp_die( 'No autorizado' );
		}
		Google::disconnect();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&lc_msg=disconnected' ) );
		exit;
	}

	/* ---------- Página ---------- */

	private static function notice() {
		$msg = isset( $_GET['lc_msg'] ) ? sanitize_key( $_GET['lc_msg'] ) : '';
		$map = array(
			'connected'           => array( 'success', 'Google Calendar conectado.' ),
			'disconnected'        => array( 'warning', 'Google Calendar desconectado.' ),
			'missing_credentials' => array( 'error', 'Primero guarda el Client ID y el Client Secret.' ),
			'oauth_state'         => array( 'error', 'La sesión de conexión expiró. Intenta de nuevo.' ),
			'oauth_denied'        => array( 'error', 'Google rechazó la conexión (permiso denegado).' ),
			'oauth_token'         => array( 'error', 'No se pudo obtener el token de Google. Revisa Client ID, Secret y la URI de redirección.' ),
			'oauth_no_refresh'    => array( 'error', 'Google no devolvió refresh token. Quita el acceso de la app en myaccount.google.com/permissions y vuelve a conectar.' ),
		);
		if ( isset( $map[ $msg ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
		}
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = self::get();
		$n    = self::OPTION;
		$g    = Google::status();
		$days = array(
			'1' => 'Lunes',
			'2' => 'Martes',
			'3' => 'Miércoles',
			'4' => 'Jueves',
			'5' => 'Viernes',
			'6' => 'Sábado',
			'0' => 'Domingo',
		);
		?>
		<div class="wrap">
			<h1>Lucuma Calendar</h1>
			<?php self::notice(); settings_errors( self::OPTION ); ?>

			<div style="background:#fff;border:1px solid #dcdcde;padding:16px 20px;margin:16px 0;max-width:900px">
				<h2 style="margin-top:0">1. Conecta tu Google Calendar</h2>
				<?php if ( $g['connected'] ) : ?>
					<p>✅ Conectado como <strong><?php echo esc_html( $g['email'] ?: '(cuenta de Google)' ); ?></strong>.</p>
					<?php if ( $g['error'] ) : ?>
						<p style="color:#b32d2e">⚠️ Último error: <?php echo esc_html( $g['error'] ); ?>. Si persiste, desconecta y vuelve a conectar.</p>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lucuma_calendar_disconnect">
						<?php wp_nonce_field( 'lucuma_calendar_disconnect' ); ?>
						<button class="button">Desconectar</button>
					</form>
				<?php else : ?>
					<p>Pulsa el botón, inicia sesión con la cuenta de Google cuyo calendario quieres usar y acepta los permisos. Eso es todo.</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lucuma_calendar_connect">
						<?php wp_nonce_field( 'lucuma_calendar_connect' ); ?>
						<button class="button button-primary button-hero" <?php disabled( 'own' === $s['auth_mode'] && ( ! $s['client_id'] || ! $s['client_secret'] ) ); ?>>Conectar con Google</button>
					</form>
					<p class="description">Mientras no lo conectes, la agenda igual funciona, pero solo bloquea con las reservas hechas aquí y no crea eventos ni enlaces de Meet.</p>
				<?php endif; ?>
			</div>

			<?php if ( Broker::enabled() ) : ?>
				<div style="background:#f0f6fc;border:1px solid #72aee6;padding:12px 20px;margin:16px 0;max-width:900px">
					<p><strong>Este sitio es el broker de Lucuma Calendar.</strong> Los sitios de clientes se conectan a Google a través de él.</p>
					<p>URI de redirección que debe estar registrada en la app OAuth de Lucuma (Google Cloud):<br><code style="user-select:all"><?php echo esc_html( Broker::callback_uri() ); ?></code></p>
					<p>Hosts permitidos: <code><?php echo esc_html( defined( 'LUCUMA_CAL_BROKER_ALLOWED_HOSTS' ) && LUCUMA_CAL_BROKER_ALLOWED_HOSTS ? LUCUMA_CAL_BROKER_ALLOWED_HOSTS : 'todos (https)' ); ?></code></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php" style="max-width:900px">
				<?php settings_fields( 'lucuma_calendar' ); ?>

				<h2>Calendarios</h2>
				<table class="form-table" role="presentation">
					<tr><th>Calendario donde se crean los eventos</th><td><input class="regular-text" name="<?php echo esc_attr( $n ); ?>[calendar_id]" value="<?php echo esc_attr( $s['calendar_id'] ); ?>"><p class="description"><code>primary</code> = calendario principal de la cuenta conectada.</p></td></tr>
					<tr><th>Calendarios que bloquean horarios</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[busy_calendars]" value="<?php echo esc_attr( $s['busy_calendars'] ); ?>"><p class="description">IDs separados por coma. Cualquier evento “ocupado” en estos calendarios quita el horario.</p></td></tr>
				</table>

				<h2>Disponibilidad</h2>
				<table class="form-table" role="presentation">
					<tr><th>Zona horaria del negocio</th><td>
						<input class="regular-text" list="lc-tz" name="<?php echo esc_attr( $n ); ?>[timezone]" value="<?php echo esc_attr( $s['timezone'] ); ?>">
						<datalist id="lc-tz"><?php foreach ( timezone_identifiers_list() as $tz ) { echo '<option value="' . esc_attr( $tz ) . '">'; } ?></datalist>
						<p class="description">Ej.: <code>America/Lima</code>. El visitante ve los horarios convertidos a su propia zona.</p>
					</td></tr>
					<?php foreach ( $days as $w => $label ) : ?>
						<tr><th><?php echo esc_html( $label ); ?></th><td><input class="regular-text" placeholder="Cerrado" name="<?php echo esc_attr( $n ); ?>[hours][<?php echo esc_attr( $w ); ?>]" value="<?php echo esc_attr( $s['hours'][ $w ] ); ?>"></td></tr>
					<?php endforeach; ?>
					<tr><th></th><td><p class="description">Rangos <code>HH:MM-HH:MM</code> separados por coma. Vacío = no se atiende ese día.</p></td></tr>
					<tr><th>Duración de la reunión (min)</th><td><input type="number" min="5" name="<?php echo esc_attr( $n ); ?>[duration]" value="<?php echo esc_attr( $s['duration'] ); ?>"></td></tr>
					<tr><th>Intervalo entre horarios (min)</th><td><input type="number" min="5" name="<?php echo esc_attr( $n ); ?>[step]" value="<?php echo esc_attr( $s['step'] ); ?>"><p class="description">Cada cuánto empieza un horario (30 = 9:00, 9:30, 10:00…).</p></td></tr>
					<tr><th>Margen antes/después (min)</th><td><input type="number" min="0" name="<?php echo esc_attr( $n ); ?>[buffer]" value="<?php echo esc_attr( $s['buffer'] ); ?>"><p class="description">Tiempo libre que se respeta alrededor de otros eventos.</p></td></tr>
					<tr><th>Aviso mínimo (horas)</th><td><input type="number" min="0" name="<?php echo esc_attr( $n ); ?>[min_notice]" value="<?php echo esc_attr( $s['min_notice'] ); ?>"></td></tr>
					<tr><th>Agenda abierta hasta (días)</th><td><input type="number" min="1" name="<?php echo esc_attr( $n ); ?>[max_days]" value="<?php echo esc_attr( $s['max_days'] ); ?>"></td></tr>
					<tr><th>Fechas bloqueadas</th><td><textarea class="large-text" rows="3" name="<?php echo esc_attr( $n ); ?>[blocked]" placeholder="2026-12-25"><?php echo esc_textarea( $s['blocked'] ); ?></textarea><p class="description">Una fecha por línea (AAAA-MM-DD): feriados, vacaciones.</p></td></tr>
				</table>

				<h2>Reunión</h2>
				<table class="form-table" role="presentation">
					<tr><th>Título visible</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[meeting_title]" value="<?php echo esc_attr( $s['meeting_title'] ); ?>"></td></tr>
					<tr><th>Descripción visible</th><td><textarea class="large-text" rows="2" name="<?php echo esc_attr( $n ); ?>[meeting_desc]"><?php echo esc_textarea( $s['meeting_desc'] ); ?></textarea></td></tr>
					<tr><th>Título del evento en Google</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[event_title]" value="<?php echo esc_attr( $s['event_title'] ); ?>"></td></tr>
					<tr><th>Descripción del evento</th><td><textarea class="large-text" rows="6" name="<?php echo esc_attr( $n ); ?>[event_desc]"><?php echo esc_textarea( $s['event_desc'] ); ?></textarea><p class="description">Variables: <code>{name}</code> <code>{email}</code> <code>{phone}</code> <code>{notes}</code> <code>{site}</code></p></td></tr>
					<tr><th>Google Meet</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[create_meet]" value="1" <?php checked( $s['create_meet'] ); ?>> Crear enlace de Meet en cada reunión</label></td></tr>
					<tr><th>Teléfono</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[phone_required]" value="1" <?php checked( $s['phone_required'] ); ?>> Obligatorio</label></td></tr>
					<tr><th>Avisar a</th><td><input class="regular-text" name="<?php echo esc_attr( $n ); ?>[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>"><p class="description">Correos separados por coma. Vacío = sin aviso.</p></td></tr>
				</table>

				<h2>Apariencia y conversión</h2>
				<table class="form-table" role="presentation">
					<tr><th>Color principal</th><td><input type="color" name="<?php echo esc_attr( $n ); ?>[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"></td></tr>
					<tr><th>Mensaje de éxito</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[success_msg]" value="<?php echo esc_attr( $s['success_msg'] ); ?>"></td></tr>
					<tr><th>Redirigir a (opcional)</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[redirect_url]" value="<?php echo esc_attr( $s['redirect_url'] ); ?>" placeholder="https://…/gracias/"><p class="description">Página de gracias tras agendar. Vacío = se muestra el mensaje en el mismo bloque.</p></td></tr>
					<tr><th>GTM: datos del usuario</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[gtm_user_data]" value="1" <?php checked( $s['gtm_user_data'] ); ?>> Incluir <code>user_data</code> (correo y teléfono) en el evento de reserva, para conversiones mejoradas de Google Ads</label><p class="description">No mandes esa variable a GA4: está pensada solo para la etiqueta de Google Ads.</p></td></tr>
				</table>

				<details style="margin:24px 0" <?php echo 'own' === $s['auth_mode'] ? 'open' : ''; ?>>
					<summary style="cursor:pointer;font-weight:600">Avanzado: modo de conexión con Google</summary>
					<table class="form-table" role="presentation">
						<tr><th>Modo</th><td>
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[auth_mode]" value="lucuma" <?php checked( $s['auth_mode'], 'lucuma' ); ?>> Conexión Lucuma (un clic, recomendado)</label><br>
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[auth_mode]" value="own" <?php checked( $s['auth_mode'], 'own' ); ?>> Credenciales propias de Google Cloud (el sitio no depende de Lucuma)</label>
							<p class="description">Si cambias de modo, desconecta y vuelve a conectar.</p>
						</td></tr>
						<tr><th>Servidor de conexión Lucuma</th><td><input class="regular-text" name="<?php echo esc_attr( $n ); ?>[broker_url]" value="<?php echo esc_attr( $s['broker_url'] ); ?>"></td></tr>
						<tr><th>Client ID (propio)</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[client_id]" value="<?php echo esc_attr( $s['client_id'] ); ?>"></td></tr>
						<tr><th>Client Secret (propio)</th><td><input class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr( $n ); ?>[client_secret]" placeholder="<?php echo $s['client_secret'] ? '•••••••• guardado (déjalo vacío para mantenerlo)' : ''; ?>"></td></tr>
						<tr><th>URI de redirección (propio)</th><td><code style="user-select:all"><?php echo esc_html( Google::redirect_uri() ); ?></code><p class="description">Solo en modo credenciales propias: regístrala en tu cliente OAuth.</p></td></tr>
					</table>
				</details>

				<?php submit_button(); ?>
			</form>

			<h2>Uso</h2>
			<p>Pega el shortcode <code>[lucuma_calendar]</code> en una página o en un elemento Shortcode de Bricks.</p>
		</div>
		<?php
	}
}
