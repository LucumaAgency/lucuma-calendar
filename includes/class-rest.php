<?php
namespace LucumaCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Endpoints públicos: /availability, /book y el callback OAuth.
 */
class Rest {

	const NS = 'lucuma-calendar/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/availability',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'availability' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'from'    => array( 'required' => true ),
					'to'      => array( 'required' => true ),
					'service' => array( 'required' => false ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/book',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'book' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/oauth',
			array(
				'methods'             => 'GET',
				'callback'            => array( Google::class, 'handle_callback' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	private static function valid_date( $d ) {
		return is_string( $d ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d );
	}

	/** Servicio pedido; sin id usa el primero activo. null = id que no existe o está inactivo. */
	private static function pick_service( $id ) {
		$id = sanitize_key( (string) $id );
		if ( '' === $id ) {
			return Settings::services()[0];
		}
		return Settings::service( $id );
	}

	private static function error( $code, $msg, $status ) {
		return new \WP_Error( $code, $msg, array( 'status' => $status ) );
	}

	/**
	 * GET /availability?from=AAAA-MM-DD&to=AAAA-MM-DD
	 * Devuelve los inicios libres en UTC (ISO 8601). El navegador los agrupa en la zona del visitante,
	 * por eso se amplía un día a cada lado.
	 */
	public static function availability( \WP_REST_Request $r ) {
		$from = $r->get_param( 'from' );
		$to   = $r->get_param( 'to' );
		if ( ! self::valid_date( $from ) || ! self::valid_date( $to ) || $to < $from ) {
			return self::error( 'lc_range', 'Rango de fechas no válido.', 400 );
		}
		$a = new \DateTimeImmutable( $from );
		$b = new \DateTimeImmutable( $to );
		if ( $a->diff( $b )->days > 45 ) {
			return self::error( 'lc_range', 'Rango demasiado largo.', 400 );
		}

		$sv = self::pick_service( $r->get_param( 'service' ) );
		if ( ! $sv ) {
			return self::error( 'lc_service', 'Ese servicio ya no está disponible.', 404 );
		}

		$slots = Availability::slots( $a->modify( '-1 day' )->format( 'Y-m-d' ), $b->modify( '+1 day' )->format( 'Y-m-d' ), true, $sv['duration'] );
		if ( is_wp_error( $slots ) ) {
			return self::error( 'lc_unavailable', 'La agenda no está disponible en este momento. Intenta más tarde.', 503 );
		}

		$res = rest_ensure_response(
			array(
				'timezone' => Availability::tz()->getName(),
				'service'  => $sv['id'],
				'duration' => (int) $sv['duration'],
				'slots'    => array_map(
					function ( $ts ) {
						return gmdate( 'Y-m-d\TH:i:s\Z', $ts );
					},
					$slots
				),
			)
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * POST /book  { service, start, name, email, phone, notes, tz, source, website (trampa anti-bots) }
	 */
	public static function book( \WP_REST_Request $r ) {
		$p = $r->get_json_params();
		if ( ! is_array( $p ) ) {
			$p = $r->get_body_params();
		}
		$s = Settings::get();

		if ( ! empty( $p['website'] ) ) {
			return self::error( 'lc_spam', 'No se pudo agendar.', 400 );
		}

		// Límite simple por IP: 5 reservas por hora.
		$ip   = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$rl   = 'lucuma_cal_rl_' . md5( $ip );
		$hits = (int) get_transient( $rl );
		if ( $hits >= 5 ) {
			return self::error( 'lc_rate', 'Demasiados intentos. Intenta en un rato.', 429 );
		}

		$name  = sanitize_text_field( $p['name'] ?? '' );
		$email = sanitize_email( $p['email'] ?? '' );
		$phone = sanitize_text_field( $p['phone'] ?? '' );
		$notes = mb_substr( sanitize_textarea_field( $p['notes'] ?? '' ), 0, 2000 );
		$vtz   = sanitize_text_field( $p['tz'] ?? '' );
		$src   = esc_url_raw( $p['source'] ?? '' );
		$start = strtotime( (string) ( $p['start'] ?? '' ) );

		if ( '' === $name || mb_strlen( $name ) > 120 ) {
			return self::error( 'lc_name', 'Escribe tu nombre.', 400 );
		}
		if ( ! is_email( $email ) ) {
			return self::error( 'lc_email', 'Escribe un correo válido.', 400 );
		}
		// Campos configurables: visibles, obligatorios y propios.
		$vals    = isset( $p['fields'] ) && is_array( $p['fields'] ) ? $p['fields'] : array();
		$answers = array();
		$custom  = array();
		$active  = array();
		foreach ( Settings::fields() as $f ) {
			$active[ $f['id'] ] = true;
			if ( 'name' === $f['id'] || 'email' === $f['id'] ) {
				continue;
			}
			if ( 'phone' === $f['id'] ) {
				$v = $phone;
			} elseif ( 'notes' === $f['id'] ) {
				$v = $notes;
			} else {
				$raw = $vals[ $f['id'] ] ?? '';
				$raw = is_scalar( $raw ) ? (string) $raw : '';
				switch ( $f['type'] ) {
					case 'checkbox':
						$v = '' !== $raw && '0' !== $raw ? 'Sí' : '';
						break;
					case 'textarea':
						$v = mb_substr( sanitize_textarea_field( $raw ), 0, 2000 );
						break;
					case 'select':
						$v = sanitize_text_field( $raw );
						if ( '' !== $v && ! in_array( $v, (array) $f['options'], true ) ) {
							return self::error( 'lc_field', 'Elige una opción válida en: ' . $f['label'], 400 );
						}
						break;
					default:
						$v = mb_substr( sanitize_text_field( $raw ), 0, 300 );
				}
			}
			if ( $f['required'] && '' === $v ) {
				return self::error( 'lc_field', ( 'checkbox' === $f['type'] ? 'Marca la casilla: ' : 'Completa: ' ) . $f['label'], 400 );
			}
			if ( '' !== $v && ! $f['builtin'] ) {
				$answers[ $f['label'] ] = $v;
				$custom[ $f['id'] ]     = $v;
			}
		}
		// Un campo fijo oculto no se guarda aunque llegue.
		if ( empty( $active['phone'] ) ) {
			$phone = '';
		}
		if ( empty( $active['notes'] ) ) {
			$notes = '';
		}
		if ( ! $start ) {
			return self::error( 'lc_start', 'Elige un horario.', 400 );
		}
		$sv = self::pick_service( $p['service'] ?? '' );
		if ( ! $sv ) {
			return self::error( 'lc_service', 'Ese servicio ya no está disponible. Recarga la página.', 400 );
		}
		$dur = (int) $sv['duration'];

		// Candado para que dos personas no tomen el mismo horario a la vez.
		$lock = 'lucuma_cal_lock_' . $start;
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( time() - (int) get_option( $lock ) > 60 ) {
				delete_option( $lock );
			}
			return self::error( 'lc_taken', 'Ese horario se acaba de ocupar. Elige otro.', 409 );
		}

		try {
			$tz   = Availability::tz();
			$day  = ( new \DateTimeImmutable( '@' . $start ) )->setTimezone( $tz )->format( 'Y-m-d' );
			$free = Availability::slots( $day, $day, false, $dur );

			if ( is_wp_error( $free ) ) {
				return self::error( 'lc_unavailable', 'La agenda no está disponible en este momento. Intenta más tarde.', 503 );
			}
			if ( ! in_array( $start, $free, true ) ) {
				return self::error( 'lc_taken', 'Ese horario ya no está disponible. Elige otro.', 409 );
			}

			set_transient( $rl, $hits + 1, HOUR_IN_SECONDS );

			$end     = $start + $dur * 60;
			$booking = array(
				'service'      => $sv['id'],
				'service_name' => $sv['name'],
				'answers'      => $answers,
				'start'  => $start,
				'end'    => $end,
				'name'   => $name,
				'email'  => $email,
				'phone'  => $phone,
				'notes'  => $notes,
				'tz'     => $vtz,
				'source' => $src,
			);
			$id      = Bookings::create( $booking );
			if ( is_wp_error( $id ) ) {
				return self::error( 'lc_save', 'No se pudo guardar la reserva.', 500 );
			}

			$meet      = '';
			$google_ok = false;
			if ( Google::is_connected() ) {
				$ans_txt = '';
				foreach ( $answers as $q => $a ) {
					$ans_txt .= $q . ': ' . $a . "\n";
				}
				$ans_txt = trim( $ans_txt );
				$desc_tpl = $s['event_desc'];
				if ( $ans_txt && false === strpos( $desc_tpl, '{answers}' ) ) {
					$desc_tpl .= "\n\n{answers}";
				}
				$vars  = array(
					'{answers}' => $ans_txt,
					'{service}' => $sv['name'],
					'{name}'  => $name,
					'{email}' => $email,
					'{phone}' => $phone ?: '—',
					'{notes}' => $notes ?: '—',
					'{site}'  => $src ?: home_url(),
				);
				$event = Google::create_event(
					$s['calendar_id'],
					array(
						'summary'     => strtr( $s['event_title'], $vars + self::field_vars( $custom ) ),
						'description' => strtr( $desc_tpl, $vars + self::field_vars( $custom ) ),
						'start'       => array(
							'dateTime' => gmdate( 'Y-m-d\TH:i:s\Z', $start ),
							'timeZone' => $tz->getName(),
						),
						'end'         => array(
							'dateTime' => gmdate( 'Y-m-d\TH:i:s\Z', $end ),
							'timeZone' => $tz->getName(),
						),
						'attendees'   => array(
							array(
								'email'       => $email,
								'displayName' => $name,
							),
						),
						'reminders'   => array( 'useDefault' => true ),
					),
					(bool) $s['create_meet']
				);
				if ( is_wp_error( $event ) ) {
					Bookings::set( $id, 'google_error', $event->get_error_message() );
				} else {
					$google_ok = true;
					$meet      = $event['hangoutLink'] ?? '';
					Bookings::set( $id, 'google_event_id', $event['id'] ?? '' );
					Bookings::set( $id, 'google_calendar', $s['calendar_id'] );
					Bookings::set( $id, 'meet_link', $meet );
				}
			}

			self::notify_admin( $id, $booking, $meet, $google_ok );
			if ( ! $google_ok ) {
				self::notify_client( $booking );
			}

			return rest_ensure_response(
				array(
					'ok'         => true,
					'service'    => $sv['id'],
					'booking_id' => $id,
					'start'      => gmdate( 'Y-m-d\TH:i:s\Z', $start ),
					'end'        => gmdate( 'Y-m-d\TH:i:s\Z', $end ),
					'meet_link'  => $meet,
					'invited'    => $google_ok,
				)
			);
		} finally {
			delete_option( $lock );
		}
	}

	/** {id} de cada campo propio, para usarlos sueltos en el título o la descripción del evento. */
	private static function field_vars( array $custom ) {
		$out = array();
		foreach ( $custom as $id => $v ) {
			$out[ '{' . $id . '}' ] = $v;
		}
		return $out;
	}

	private static function when( $ts ) {
		$tz = Availability::tz();
		return wp_date( 'l d/m/Y \a \l\a\s H:i', $ts, $tz ) . ' (' . $tz->getName() . ')';
	}

	private static function notify_admin( $id, array $b, $meet, $google_ok ) {
		$to = Settings::get()['notify_email'];
		if ( ! $to ) {
			return;
		}
		$lines = array(
			'Nueva reunión agendada.',
			'',
			'Servicio: ' . $b['service_name'],
			'Cuándo: ' . self::when( $b['start'] ),
			'Nombre: ' . $b['name'],
			'Correo: ' . $b['email'],
			'Teléfono: ' . ( $b['phone'] ?: '—' ),
			'Notas: ' . ( $b['notes'] ?: '—' ),
			'Página: ' . ( $b['source'] ?: '—' ),
		);
		foreach ( (array) ( $b['answers'] ?? array() ) as $q => $a ) {
			$lines[] = $q . ': ' . $a;
		}
		if ( $meet ) {
			$lines[] = 'Meet: ' . $meet;
		}
		if ( Google::is_connected() && ! $google_ok ) {
			$lines[] = '';
			$lines[] = '⚠️ No se pudo crear el evento en Google Calendar. Revisa la reserva y agéndala a mano.';
		}
		$lines[] = '';
		$lines[] = 'Ver reserva: ' . admin_url( 'post.php?post=' . $id . '&action=edit' );

		wp_mail( $to, 'Nueva reunión: ' . $b['service_name'] . ' · ' . $b['name'] . ' · ' . wp_date( 'd/m H:i', $b['start'], Availability::tz() ), implode( "\n", $lines ) );
	}

	/** Solo cuando Google no envió la invitación. */
	private static function notify_client( array $b ) {
		$s = Settings::get();
		wp_mail(
			$b['email'],
			'Reunión confirmada: ' . $b['service_name'],
			implode(
				"\n",
				array(
					'Hola ' . $b['name'] . ',',
					'',
					'Tu reunión (' . $b['service_name'] . ') quedó agendada para el ' . self::when( $b['start'] ) . '.',
					'Te escribiremos con el enlace de la reunión.',
					'',
					get_bloginfo( 'name' ),
				)
			)
		);
	}
}
