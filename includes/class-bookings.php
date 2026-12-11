<?php
namespace LucumaCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reservas guardadas en WordPress (CPT lc_booking).
 */
class Bookings {

	const CPT = 'lc_booking';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_trash' ) );
	}

	public static function register() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => 'Reservas',
					'singular_name' => 'Reserva',
					'all_items'     => 'Reservas',
					'edit_item'     => 'Reserva',
					'search_items'  => 'Buscar reservas',
					'not_found'     => 'Aún no hay reservas',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => Settings::SLUG,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			)
		);
	}

	public static function create( array $b ) {
		$tz = Availability::tz();
		$id = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'post_title'  => $b['name'] . ' · ' . ( $b['service_name'] ?? '' ) . ' · ' . wp_date( 'd/m/Y H:i', $b['start'], $tz ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		foreach ( array( 'service', 'service_name', 'answers', 'start', 'end', 'name', 'email', 'phone', 'notes', 'tz', 'source' ) as $k ) {
			update_post_meta( $id, '_lc_' . $k, $b[ $k ] ?? '' );
		}
		return $id;
	}

	public static function set( $id, $key, $value ) {
		update_post_meta( $id, '_lc_' . $key, $value );
	}

	public static function meta( $id, $key ) {
		return get_post_meta( $id, '_lc_' . $key, true );
	}

	/** Reservas publicadas que se cruzan con el rango. */
	public static function busy( $from_ts, $to_ts ) {
		$ids = get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'     => '_lc_end',
						'value'   => $from_ts,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => '_lc_start',
						'value'   => $to_ts,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array( (int) self::meta( $id, 'start' ), (int) self::meta( $id, 'end' ) );
		}
		return $out;
	}

	/** Al mandar una reserva a la papelera se cancela el evento en Google (avisa al invitado). */
	public static function on_trash( $post_id ) {
		if ( get_post_type( $post_id ) !== self::CPT ) {
			return;
		}
		$event = self::meta( $post_id, 'google_event_id' );
		$cal   = self::meta( $post_id, 'google_calendar' );
		if ( $event && Google::is_connected() ) {
			$r = Google::delete_event( $cal ?: Settings::get()['calendar_id'], $event );
			self::set( $post_id, 'google_cancel', is_wp_error( $r ) ? $r->get_error_message() : 'ok' );
		}
	}

	public static function columns( $cols ) {
		return array(
			'cb'       => $cols['cb'] ?? '',
			'title'    => 'Reserva',
			'lc_svc'   => 'Servicio',
			'lc_when'  => 'Fecha y hora',
			'lc_email' => 'Correo',
			'lc_phone' => 'Teléfono',
			'lc_meet'  => 'Meet',
			'lc_gcal'  => 'Google',
			'date'     => 'Agendada',
		);
	}

	public static function column( $col, $id ) {
		switch ( $col ) {
			case 'lc_svc':
				echo esc_html( self::meta( $id, 'service_name' ) ?: '—' );
				break;
			case 'lc_when':
				$st = (int) self::meta( $id, 'start' );
				echo esc_html( $st ? wp_date( 'D d/m/Y · H:i', $st, Availability::tz() ) : '' );
				break;
			case 'lc_email':
				$e = self::meta( $id, 'email' );
				echo $e ? '<a href="mailto:' . esc_attr( $e ) . '">' . esc_html( $e ) . '</a>' : '';
				break;
			case 'lc_phone':
				echo esc_html( self::meta( $id, 'phone' ) );
				break;
			case 'lc_meet':
				$m = self::meta( $id, 'meet_link' );
				echo $m ? '<a href="' . esc_url( $m ) . '" target="_blank" rel="noopener">Abrir</a>' : '—';
				break;
			case 'lc_gcal':
				$err = self::meta( $id, 'google_error' );
				if ( $err ) {
					echo '<span style="color:#b32d2e" title="' . esc_attr( $err ) . '">Error</span>';
				} else {
					echo self::meta( $id, 'google_event_id' ) ? '✅' : '—';
				}
				break;
		}
	}

	public static function meta_box() {
		add_meta_box(
			'lc_booking_details',
			'Detalle de la reserva',
			function ( $post ) {
				$tz   = Availability::tz();
				$st   = (int) self::meta( $post->ID, 'start' );
				$en   = (int) self::meta( $post->ID, 'end' );
				$rows = array(
					'Servicio'        => self::meta( $post->ID, 'service_name' ),
					'Inicio'          => $st ? wp_date( 'l d/m/Y H:i', $st, $tz ) . ' (' . $tz->getName() . ')' : '',
					'Fin'             => $en ? wp_date( 'H:i', $en, $tz ) : '',
					'Nombre'          => self::meta( $post->ID, 'name' ),
					'Correo'          => self::meta( $post->ID, 'email' ),
					'Teléfono'        => self::meta( $post->ID, 'phone' ),
					'Notas'           => self::meta( $post->ID, 'notes' ),
					'Zona del cliente' => self::meta( $post->ID, 'tz' ),
					'Página'          => self::meta( $post->ID, 'source' ),
					'Meet'            => self::meta( $post->ID, 'meet_link' ),
					'Evento Google'   => self::meta( $post->ID, 'google_event_id' ),
					'Error Google'    => self::meta( $post->ID, 'google_error' ),
				);
				foreach ( (array) self::meta( $post->ID, 'answers' ) as $q => $a ) {
					if ( is_string( $q ) && '' !== $q ) {
						$rows = array_slice( $rows, 0, 7, true ) + array( $q => $a ) + array_slice( $rows, 7, null, true );
					}
				}
				echo '<table class="widefat striped"><tbody>';
				foreach ( $rows as $k => $v ) {
					if ( '' === $v || null === $v ) {
						continue;
					}
					echo '<tr><th style="width:160px">' . esc_html( $k ) . '</th><td>' . nl2br( esc_html( $v ) ) . '</td></tr>';
				}
				echo '</tbody></table><p class="description">Para cancelar, manda la reserva a la papelera: se borra el evento de Google y el invitado recibe el aviso.</p>';
			},
			self::CPT,
			'normal',
			'high'
		);
	}
}
