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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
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
			'services_title' => '¿Qué te interesa?',
			'services'       => array(),
			'fields'         => array(),
		);
	}

	const FIELD_TYPES = array(
		'text'     => 'Texto corto',
		'textarea' => 'Párrafo',
		'tel'      => 'Teléfono',
		'select'   => 'Lista de opciones',
		'checkbox' => 'Casilla (sí/no)',
	);

	/** Campos fijos: no se pueden borrar; nombre y correo siempre visibles y obligatorios. */
	const BUILTIN_FIELDS = array( 'name', 'email', 'phone', 'notes' );

	/** Ids que no puede tomar un campo propio (chocan con datos de la reserva). */
	const RESERVED_IDS = array( 'name', 'email', 'phone', 'notes', 'service', 'start', 'tz', 'source', 'website', 'fields', 'answers', 'site' );

	private static function default_fields( array $s ) {
		return array(
			array( 'id' => 'name', 'type' => 'text', 'label' => 'Nombre', 'placeholder' => '', 'options' => array(), 'required' => 1, 'active' => 1 ),
			array( 'id' => 'email', 'type' => 'email', 'label' => 'Correo', 'placeholder' => '', 'options' => array(), 'required' => 1, 'active' => 1 ),
			array( 'id' => 'phone', 'type' => 'tel', 'label' => 'Teléfono / WhatsApp', 'placeholder' => '', 'options' => array(), 'required' => (int) $s['phone_required'], 'active' => 1 ),
			array( 'id' => 'notes', 'type' => 'textarea', 'label' => '¿Algo que debamos saber?', 'placeholder' => '', 'options' => array(), 'required' => 0, 'active' => 1 ),
		);
	}

	/**
	 * Campos del formulario en orden. Garantiza nombre y correo (visibles y obligatorios).
	 *
	 * @param bool $only_active Solo los visibles.
	 */
	public static function fields( $only_active = true ) {
		$s    = self::get();
		$list = $s['fields'] ?: self::default_fields( $s );
		$ids  = array_column( $list, 'id' );
		foreach ( array_reverse( array_slice( self::default_fields( $s ), 0, 2 ) ) as $must ) {
			if ( ! in_array( $must['id'], $ids, true ) ) {
				array_unshift( $list, $must );
			}
		}
		$out = array();
		foreach ( $list as $f ) {
			if ( in_array( $f['id'], array( 'name', 'email' ), true ) ) {
				$f['required'] = 1;
				$f['active']   = 1;
			}
			$f['builtin'] = in_array( $f['id'], self::BUILTIN_FIELDS, true );
			if ( ! $only_active || ! empty( $f['active'] ) ) {
				$out[] = $f;
			}
		}
		return $out;
	}

	/** Servicio por defecto (instalaciones anteriores a la v0.3.0 o sin servicios creados). */
	private static function default_service( array $s ) {
		return array(
			'id'       => 'reunion',
			'name'     => $s['meeting_title'] ?: 'Reunión',
			'desc'     => '',
			'duration' => (int) $s['duration'],
			'price'    => '',
			'active'   => 1,
		);
	}

	/** Servicios activos, en el orden del panel. Siempre devuelve al menos uno. */
	public static function services( $only_active = true ) {
		$s   = self::get();
		$out = array();
		foreach ( $s['services'] as $sv ) {
			if ( ! $only_active || ! empty( $sv['active'] ) ) {
				$out[] = $sv;
			}
		}
		if ( ! $out && $only_active ) {
			$out[] = self::default_service( $s );
		}
		return $out;
	}

	/** Servicio activo por id; sin id (o id inválido) devuelve null. */
	public static function service( $id ) {
		foreach ( self::services() as $sv ) {
			if ( $sv['id'] === $id ) {
				return $sv;
			}
		}
		return null;
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$s     = wp_parse_args( $saved, self::defaults() );
		// Unión (+), no wp_parse_args: array_merge renumera las claves numéricas de los días y mezcla los horarios.
		$hours = array();
		foreach ( self::defaults()['hours'] as $w => $def ) {
			$hours[ (string) $w ] = is_array( $s['hours'] ) && array_key_exists( $w, $s['hours'] ) ? (string) $s['hours'][ $w ] : $def;
		}
		$s['hours'] = $hours;
		if ( ! is_array( $s['services'] ) ) {
			$s['services'] = array();
		}
		if ( ! is_array( $s['fields'] ) ) {
			$s['fields'] = array();
		}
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

		$out['duration']   = max( 5, min( 480, absint( $in['duration'] ?? $old['duration'] ) ) );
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
		$out['services_title'] = sanitize_text_field( $in['services_title'] ?? '' ) ?: $d['services_title'];

		$out['services'] = array();
		$seen            = array();
		foreach ( (array) ( $in['services'] ?? array() ) as $row ) {
			$name = sanitize_text_field( $row['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$id = sanitize_key( $row['id'] ?? '' ) ?: sanitize_title( $name );
			$id = $id ?: 'servicio';
			$base = $id;
			for ( $i = 2; isset( $seen[ $id ] ); $i++ ) {
				$id = $base . '-' . $i;
			}
			$seen[ $id ]       = true;
			$out['services'][] = array(
				'id'       => $id,
				'name'     => $name,
				'desc'     => sanitize_textarea_field( $row['desc'] ?? '' ),
				'duration' => max( 5, min( 480, absint( $row['duration'] ?? $d['duration'] ) ) ),
				'price'    => sanitize_text_field( $row['price'] ?? '' ),
				'active'   => empty( $row['active'] ) ? 0 : 1,
			);
		}
		// Campos del formulario.
		$out['fields'] = array();
		$fseen         = array();
		$defaults_f    = array_column( self::default_fields( $old ), null, 'id' );
		foreach ( array_slice( (array) ( $in['fields'] ?? array() ), 0, 30 ) as $row ) {
			$id      = sanitize_key( $row['id'] ?? '' );
			$builtin = in_array( $id, self::BUILTIN_FIELDS, true );
			$label   = sanitize_text_field( $row['label'] ?? '' );
			if ( '' === $label ) {
				if ( ! $builtin ) {
					continue;
				}
				$label = $defaults_f[ $id ]['label'];
			}
			if ( ! $builtin ) {
				$id = $id ?: 'f-' . ( sanitize_title( $label ) ?: 'campo' );
				if ( in_array( $id, self::RESERVED_IDS, true ) ) {
					$id = 'f-' . $id;
				}
				$id = substr( $id, 0, 40 );
			}
			$base = $id;
			for ( $i = 2; isset( $fseen[ $id ] ); $i++ ) {
				$id = $base . '-' . $i;
			}
			if ( $builtin && isset( $fseen[ $base ] ) ) {
				continue;
			}
			$fseen[ $id ] = true;

			$type = $builtin ? $defaults_f[ $base ]['type'] : (string) ( $row['type'] ?? 'text' );
			if ( ! $builtin && ! isset( self::FIELD_TYPES[ $type ] ) ) {
				$type = 'text';
			}
			$options = array();
			if ( 'select' === $type ) {
				foreach ( preg_split( '/\R/', (string) ( $row['options'] ?? '' ) ) as $o ) {
					$o = sanitize_text_field( $o );
					if ( '' !== $o && ! in_array( $o, $options, true ) && count( $options ) < 40 ) {
						$options[] = $o;
					}
				}
				if ( ! $options ) {
					add_settings_error( self::OPTION, 'opts_' . $id, 'El campo “' . $label . '” es una lista sin opciones: escribe una opción por línea.' );
				}
			}
			$always = in_array( $id, array( 'name', 'email' ), true );
			$out['fields'][] = array(
				'id'          => $id,
				'type'        => $type,
				'label'       => $label,
				'placeholder' => sanitize_text_field( $row['placeholder'] ?? '' ),
				'options'     => $options,
				'required'    => $always || ! empty( $row['required'] ) ? 1 : 0,
				'active'      => $always || ! empty( $row['active'] ) ? 1 : 0,
			);
		}
		if ( ! $out['fields'] ) {
			$out['fields'] = $old['fields'];
		}
		// Compatibilidad: phone_required refleja el campo teléfono.
		$out['phone_required'] = 0;
		foreach ( $out['fields'] as $f ) {
			if ( 'phone' === $f['id'] ) {
				$out['phone_required'] = $f['active'] && $f['required'] ? 1 : 0;
			}
		}

		// Duración por defecto = la del primer servicio (la usa el modo sin servicios).
		$out['duration'] = $out['services'] ? $out['services'][0]['duration'] : $out['duration'];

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

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'lucuma-calendar-admin', LUCUMA_CAL_URL . 'assets/admin.css', array(), LUCUMA_CAL_VERSION );
		wp_enqueue_script( 'lucuma-calendar-admin', LUCUMA_CAL_URL . 'assets/admin.js', array(), LUCUMA_CAL_VERSION, true );
	}

	/** Fila del editor de servicios. $i puede ser un índice o el marcador __i__ de la plantilla. */
	private static function service_row( $i, array $sv ) {
		$n  = self::OPTION . '[services][' . $i . ']';
		$id = $sv['id'] ?? '';
		?>
		<div class="lc-svc" data-lc-svc>
			<div class="lc-svc-head">
				<strong class="lc-svc-title"><?php echo esc_html( ( $sv['name'] ?? '' ) ?: 'Nuevo servicio' ); ?></strong>
				<label class="lc-switch" title="Visible en la agenda">
					<input type="checkbox" name="<?php echo esc_attr( $n ); ?>[active]" value="1" <?php checked( ! empty( $sv['active'] ) ); ?>>
					<span></span> <em>Activo</em>
				</label>
				<button type="button" class="button-link lc-svc-up" title="Subir">↑</button>
				<button type="button" class="button-link lc-svc-down" title="Bajar">↓</button>
				<button type="button" class="button-link lc-svc-del" title="Eliminar">Eliminar</button>
			</div>
			<input type="hidden" name="<?php echo esc_attr( $n ); ?>[id]" value="<?php echo esc_attr( $id ); ?>">
			<div class="lc-svc-grid">
				<label class="lc-fld lc-fld-wide">Nombre
					<input type="text" class="lc-svc-name" name="<?php echo esc_attr( $n ); ?>[name]" value="<?php echo esc_attr( $sv['name'] ?? '' ); ?>" placeholder="Ej.: Diagnóstico de tu web" maxlength="80">
				</label>
				<label class="lc-fld">Duración
					<span class="lc-unit"><input type="number" min="5" max="480" step="5" name="<?php echo esc_attr( $n ); ?>[duration]" value="<?php echo esc_attr( $sv['duration'] ?? 30 ); ?>"><span>min</span></span>
				</label>
				<label class="lc-fld"><span>Precio o nota <span class="lc-hint">(opcional)</span></span>
					<input type="text" name="<?php echo esc_attr( $n ); ?>[price]" value="<?php echo esc_attr( $sv['price'] ?? '' ); ?>" placeholder="Gratis · S/ 200" maxlength="40">
				</label>
				<label class="lc-fld lc-fld-full"><span>Descripción <span class="lc-hint">(opcional, se muestra al elegir)</span></span>
					<textarea rows="2" name="<?php echo esc_attr( $n ); ?>[desc]" maxlength="400"><?php echo esc_textarea( $sv['desc'] ?? '' ); ?></textarea>
				</label>
			</div>
			<?php if ( $id ) : ?>
				<p class="lc-svc-code">Enlace directo a este servicio: <code>[lucuma_calendar service="<?php echo esc_html( $id ); ?>"]</code></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Fila del editor de campos. */
	private static function field_row( $i, array $f ) {
		$n       = self::OPTION . '[fields][' . $i . ']';
		$id      = $f['id'] ?? '';
		$builtin = in_array( $id, self::BUILTIN_FIELDS, true );
		$always  = in_array( $id, array( 'name', 'email' ), true );
		$type    = $f['type'] ?? 'text';
		$tlabel  = self::FIELD_TYPES[ $type ] ?? ( 'email' === $type ? 'Correo' : 'Texto corto' );
		?>
		<div class="lc-svc lc-fieldrow <?php echo $builtin ? 'is-builtin' : ''; ?>" data-lc-field data-type="<?php echo esc_attr( $type ); ?>">
			<div class="lc-svc-head">
				<strong class="lc-svc-title"><?php echo esc_html( ( $f['label'] ?? '' ) ?: 'Nuevo campo' ); ?></strong>
				<span class="lc-badge lc-type-badge"><?php echo esc_html( $tlabel ); ?></span>
				<?php if ( $always ) : ?>
					<span class="lc-badge lc-badge-soft">Siempre visible y obligatorio</span>
				<?php else : ?>
					<label class="lc-switch" title="Se muestra en el formulario"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[active]" value="1" <?php checked( ! empty( $f['active'] ) ); ?>><span></span> <em>Visible</em></label>
					<label class="lc-switch"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[required]" value="1" <?php checked( ! empty( $f['required'] ) ); ?>><span></span> <em>Obligatorio</em></label>
				<?php endif; ?>
				<button type="button" class="button-link lc-svc-up" title="Subir">↑</button>
				<button type="button" class="button-link lc-svc-down" title="Bajar">↓</button>
				<?php if ( ! $builtin ) : ?>
					<button type="button" class="button-link lc-svc-del" title="Eliminar">Eliminar</button>
				<?php endif; ?>
			</div>
			<input type="hidden" name="<?php echo esc_attr( $n ); ?>[id]" value="<?php echo esc_attr( $id ); ?>">
			<?php if ( $always ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $n ); ?>[active]" value="1"><input type="hidden" name="<?php echo esc_attr( $n ); ?>[required]" value="1">
			<?php endif; ?>
			<div class="lc-svc-grid">
				<label class="lc-fld lc-fld-wide">Pregunta o etiqueta
					<input type="text" class="lc-svc-name" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $f['label'] ?? '' ); ?>" placeholder="Ej.: ¿Cuál es tu presupuesto?" maxlength="120">
				</label>
				<label class="lc-fld">Tipo
					<?php if ( $builtin ) : ?>
						<input type="text" value="<?php echo esc_attr( $tlabel ); ?>" disabled>
					<?php else : ?>
						<select class="lc-type" name="<?php echo esc_attr( $n ); ?>[type]">
							<?php foreach ( self::FIELD_TYPES as $k => $lbl ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $type, $k ); ?>><?php echo esc_html( $lbl ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>
				</label>
				<label class="lc-fld lc-f-ph"><span>Texto de ayuda <span class="lc-hint">(opcional)</span></span>
					<input type="text" name="<?php echo esc_attr( $n ); ?>[placeholder]" value="<?php echo esc_attr( $f['placeholder'] ?? '' ); ?>" maxlength="120">
				</label>
				<label class="lc-fld lc-fld-full lc-f-opts"><span>Opciones <span class="lc-hint">(una por línea)</span></span>
					<textarea rows="4" name="<?php echo esc_attr( $n ); ?>[options]" placeholder="Menos de S/ 1.000&#10;S/ 1.000 a S/ 3.000&#10;Más de S/ 3.000"><?php echo esc_textarea( implode( "\n", (array) ( $f['options'] ?? array() ) ) ); ?></textarea>
				</label>
			</div>
		</div>
		<?php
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
		$services = $s['services'] ?: array( self::default_service( $s ) );
		$tabs     = array(
			'servicios'      => 'Servicios',
			'disponibilidad' => 'Disponibilidad',
			'formulario'     => 'Formulario',
			'reserva'        => 'Reserva y avisos',
			'apariencia'     => 'Apariencia',
			'avanzado'       => 'Avanzado',
		);
		?>
		<div class="wrap lc-admin">
			<h1 class="lc-h1"><span class="dashicons dashicons-calendar-alt"></span> Lucuma Calendar</h1>
			<?php self::notice(); settings_errors( self::OPTION ); ?>

			<div class="lc-card lc-conn <?php echo $g['connected'] ? 'is-on' : 'is-off'; ?>">
				<?php if ( $g['connected'] ) : ?>
					<div>
						<strong>Google Calendar conectado</strong>
						<span><?php echo esc_html( $g['email'] ?: '(cuenta de Google)' ); ?></span>
						<?php if ( $g['error'] ) : ?>
							<span class="lc-err">Último error: <?php echo esc_html( $g['error'] ); ?>. Si persiste, desconecta y vuelve a conectar.</span>
						<?php endif; ?>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lucuma_calendar_disconnect">
						<?php wp_nonce_field( 'lucuma_calendar_disconnect' ); ?>
						<button class="button">Desconectar</button>
					</form>
				<?php else : ?>
					<div>
						<strong>Conecta tu Google Calendar</strong>
						<span>Inicia sesión con la cuenta cuyo calendario quieres usar y acepta los permisos. Sin conexión la agenda funciona, pero no crea eventos ni enlaces de Meet.</span>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lucuma_calendar_connect">
						<?php wp_nonce_field( 'lucuma_calendar_connect' ); ?>
						<button class="button button-primary button-large" <?php disabled( 'own' === $s['auth_mode'] && ( ! $s['client_id'] || ! $s['client_secret'] ) ); ?>>Conectar con Google</button>
					</form>
				<?php endif; ?>
			</div>

			<?php if ( Broker::enabled() ) : ?>
				<div class="lc-card lc-broker">
					<strong>Este sitio es el broker de Lucuma Calendar.</strong> Los sitios de clientes se conectan a Google a través de él.
					Redirección: <code><?php echo esc_html( Broker::callback_uri() ); ?></code> ·
					Hosts permitidos: <code><?php echo esc_html( defined( 'LUCUMA_CAL_BROKER_ALLOWED_HOSTS' ) && LUCUMA_CAL_BROKER_ALLOWED_HOSTS ? LUCUMA_CAL_BROKER_ALLOWED_HOSTS : 'todos (https)' ); ?></code>
				</div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper lc-tabs">
				<?php foreach ( $tabs as $k => $label ) : ?>
					<a href="#<?php echo esc_attr( $k ); ?>" class="nav-tab" data-lc-tab="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="options.php" class="lc-form">
				<?php settings_fields( 'lucuma_calendar' ); ?>

				<!-- Servicios -->
				<section class="lc-panel" data-lc-panel="servicios">
					<div class="lc-card">
						<h2>Servicios</h2>
						<p class="description">Lo que la persona puede agendar. Si hay más de un servicio activo, primero elige uno y después la fecha. Con uno solo, va directo al calendario.</p>
						<label class="lc-fld lc-fld-inline">Título del paso de servicios
							<input type="text" name="<?php echo esc_attr( $n ); ?>[services_title]" value="<?php echo esc_attr( $s['services_title'] ); ?>">
						</label>
						<div class="lc-svcs" data-lc-svcs>
							<?php foreach ( array_values( $services ) as $i => $sv ) { self::service_row( $i, $sv ); } ?>
						</div>
						<template id="lc-svc-tpl"><?php self::service_row( '__i__', array( 'duration' => 30, 'active' => 1 ) ); ?></template>
						<button type="button" class="button lc-svc-add">+ Agregar servicio</button>
					</div>
				</section>

				<!-- Disponibilidad -->
				<section class="lc-panel" data-lc-panel="disponibilidad">
					<div class="lc-card">
						<h2>Horario semanal</h2>
						<p class="description">Activa los días que atiendes y agrega uno o más bloques de horas. Los horarios ocupados en Google Calendar se quitan solos.</p>
						<div class="lc-week-editor">
							<?php foreach ( $days as $w => $label ) : ?>
								<div class="lc-day-row" data-lc-day="<?php echo esc_attr( $w ); ?>">
									<label class="lc-switch"><input type="checkbox" class="lc-day-on"><span></span> <strong><?php echo esc_html( $label ); ?></strong></label>
									<div class="lc-ranges"></div>
									<div class="lc-day-actions">
										<button type="button" class="button-link lc-range-add">+ Bloque</button>
										<button type="button" class="button-link lc-copy" title="Copiar este horario a los demás días activos">Copiar a todos</button>
									</div>
									<input class="lc-raw regular-text" name="<?php echo esc_attr( $n ); ?>[hours][<?php echo esc_attr( $w ); ?>]" value="<?php echo esc_attr( $s['hours'][ $w ] ); ?>" placeholder="09:00-13:00, 14:00-18:00">
								</div>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="lc-card">
						<h2>Reglas de la agenda</h2>
						<div class="lc-rules">
							<label class="lc-fld">Zona horaria del negocio
								<input type="text" class="regular-text" list="lc-tz" name="<?php echo esc_attr( $n ); ?>[timezone]" value="<?php echo esc_attr( $s['timezone'] ); ?>">
								<datalist id="lc-tz"><?php foreach ( timezone_identifiers_list() as $tz ) { echo '<option value="' . esc_attr( $tz ) . '">'; } ?></datalist>
								<span class="lc-hint">El visitante ve los horarios en su propia zona.</span>
							</label>
							<label class="lc-fld">Intervalo entre horarios
								<span class="lc-unit"><input type="number" min="5" step="5" name="<?php echo esc_attr( $n ); ?>[step]" value="<?php echo esc_attr( $s['step'] ); ?>"><span>min</span></span>
								<span class="lc-hint">30 = 9:00, 9:30, 10:00…</span>
							</label>
							<label class="lc-fld">Margen entre reuniones
								<span class="lc-unit"><input type="number" min="0" step="5" name="<?php echo esc_attr( $n ); ?>[buffer]" value="<?php echo esc_attr( $s['buffer'] ); ?>"><span>min</span></span>
								<span class="lc-hint">Tiempo libre antes y después de otros eventos.</span>
							</label>
							<label class="lc-fld">Aviso mínimo
								<span class="lc-unit"><input type="number" min="0" name="<?php echo esc_attr( $n ); ?>[min_notice]" value="<?php echo esc_attr( $s['min_notice'] ); ?>"><span>horas</span></span>
								<span class="lc-hint">No se puede agendar con menos anticipación.</span>
							</label>
							<label class="lc-fld">Agenda abierta hasta
								<span class="lc-unit"><input type="number" min="1" name="<?php echo esc_attr( $n ); ?>[max_days]" value="<?php echo esc_attr( $s['max_days'] ); ?>"><span>días</span></span>
								<span class="lc-hint">Cuántos días hacia adelante se muestran.</span>
							</label>
						</div>
					</div>

					<div class="lc-card">
						<h2>Días bloqueados</h2>
						<p class="description">Feriados, vacaciones o días sin atención. Puedes bloquear un día o un rango.</p>
						<div class="lc-block-add">
							<label class="lc-fld">Desde <input type="date" class="lc-b-from"></label>
							<label class="lc-fld"><span>Hasta <span class="lc-hint">(opcional)</span></span><input type="date" class="lc-b-to"></label>
							<button type="button" class="button lc-b-add">Bloquear</button>
						</div>
						<ul class="lc-chips"></ul>
						<textarea class="lc-raw large-text" rows="3" name="<?php echo esc_attr( $n ); ?>[blocked]" placeholder="2026-12-25&#10;2026-12-28..2027-01-02"><?php echo esc_textarea( $s['blocked'] ); ?></textarea>
					</div>
				</section>

				<!-- Formulario -->
				<section class="lc-panel" data-lc-panel="formulario">
					<div class="lc-card">
						<h2>Campos del formulario</h2>
						<p class="description">Lo que se le pide a la persona después de elegir el horario. Nombre y correo son obligatorios porque con ellos se envía la invitación. Las respuestas llegan en el correo de aviso, en la reserva y en la descripción del evento de Google.</p>
						<div class="lc-svcs" data-lc-fields>
							<?php foreach ( array_values( self::fields( false ) ) as $i => $f ) { self::field_row( $i, $f ); } ?>
						</div>
						<template id="lc-field-tpl"><?php self::field_row( '__i__', array( 'type' => 'text', 'active' => 1 ) ); ?></template>
						<button type="button" class="button lc-field-add">+ Agregar campo</button>
					</div>
				</section>

				<!-- Reserva y avisos -->
				<section class="lc-panel" data-lc-panel="reserva">
					<div class="lc-card">
						<h2>Calendarios</h2>
						<table class="form-table" role="presentation">
							<tr><th>Calendario donde se crean los eventos</th><td><input class="regular-text" name="<?php echo esc_attr( $n ); ?>[calendar_id]" value="<?php echo esc_attr( $s['calendar_id'] ); ?>"><p class="description"><code>primary</code> = calendario principal de la cuenta conectada.</p></td></tr>
							<tr><th>Calendarios que bloquean horarios</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[busy_calendars]" value="<?php echo esc_attr( $s['busy_calendars'] ); ?>"><p class="description">IDs separados por coma. Cualquier evento “ocupado” en estos calendarios quita el horario.</p></td></tr>
						</table>
					</div>
					<div class="lc-card">
						<h2>Evento y avisos</h2>
						<table class="form-table" role="presentation">
							<tr><th>Título del evento en Google</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[event_title]" value="<?php echo esc_attr( $s['event_title'] ); ?>"></td></tr>
							<tr><th>Descripción del evento</th><td><textarea class="large-text" rows="6" name="<?php echo esc_attr( $n ); ?>[event_desc]"><?php echo esc_textarea( $s['event_desc'] ); ?></textarea><p class="description">Variables: <code>{answers}</code> (respuestas de los campos propios; si no la pones se agregan al final) <code>{service}</code> <code>{name}</code> <code>{email}</code> <code>{phone}</code> <code>{notes}</code> <code>{site}</code></p></td></tr>
							<tr><th>Google Meet</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[create_meet]" value="1" <?php checked( $s['create_meet'] ); ?>> Crear enlace de Meet en cada reunión</label></td></tr>
							<tr><th>Avisar a</th><td><input class="regular-text" name="<?php echo esc_attr( $n ); ?>[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>"><p class="description">Correos separados por coma. Vacío = sin aviso.</p></td></tr>
						</table>
					</div>
				</section>

				<!-- Apariencia -->
				<section class="lc-panel" data-lc-panel="apariencia">
					<div class="lc-card">
						<h2>Apariencia y conversión</h2>
						<table class="form-table" role="presentation">
							<tr><th>Título de la agenda</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[meeting_title]" value="<?php echo esc_attr( $s['meeting_title'] ); ?>"></td></tr>
							<tr><th>Descripción</th><td><textarea class="large-text" rows="2" name="<?php echo esc_attr( $n ); ?>[meeting_desc]"><?php echo esc_textarea( $s['meeting_desc'] ); ?></textarea></td></tr>
							<tr><th>Color principal</th><td><input type="color" name="<?php echo esc_attr( $n ); ?>[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"></td></tr>
							<tr><th>Mensaje de éxito</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[success_msg]" value="<?php echo esc_attr( $s['success_msg'] ); ?>"></td></tr>
							<tr><th>Redirigir a (opcional)</th><td><input class="large-text" name="<?php echo esc_attr( $n ); ?>[redirect_url]" value="<?php echo esc_attr( $s['redirect_url'] ); ?>" placeholder="https://…/gracias/"><p class="description">Página de gracias tras agendar. Vacío = se muestra el mensaje en el mismo bloque.</p></td></tr>
							<tr><th>GTM: datos del usuario</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[gtm_user_data]" value="1" <?php checked( $s['gtm_user_data'] ); ?>> Incluir <code>user_data</code> (correo y teléfono) en el evento de reserva, para conversiones mejoradas de Google Ads</label><p class="description">No mandes esa variable a GA4: está pensada solo para la etiqueta de Google Ads.</p></td></tr>
						</table>
						<p><strong>Uso:</strong> pega <code>[lucuma_calendar]</code> en una página o en un elemento Shortcode de Bricks. Con <code>service="id"</code> abre directo en ese servicio.</p>
					</div>
				</section>

				<!-- Avanzado -->
				<section class="lc-panel" data-lc-panel="avanzado">
					<div class="lc-card">
						<h2>Modo de conexión con Google</h2>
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
					</div>
				</section>

				<div class="lc-save"><?php submit_button( 'Guardar cambios', 'primary', 'submit', false ); ?></div>
			</form>
		</div>
		<?php
	}
}
