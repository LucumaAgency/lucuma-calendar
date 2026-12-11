<?php
namespace LucumaCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [lucuma_calendar]  ·  atributos opcionales: title, description, accent, service (id de un servicio: abre directo en él)
 */
class Shortcode {

	public static function init() {
		add_shortcode( 'lucuma_calendar', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	public static function register_assets() {
		wp_register_style( 'lucuma-calendar', LUCUMA_CAL_URL . 'assets/calendar.css', array(), LUCUMA_CAL_VERSION );
		wp_register_script( 'lucuma-calendar', LUCUMA_CAL_URL . 'assets/calendar.js', array(), LUCUMA_CAL_VERSION, true );
	}

	public static function render( $atts ) {
		$s    = Settings::get();
		$atts = shortcode_atts(
			array(
				'title'       => $s['meeting_title'],
				'description' => $s['meeting_desc'],
				'accent'      => $s['accent'],
				'service'     => '',
			),
			$atts,
			'lucuma_calendar'
		);

		if ( ! wp_script_is( 'lucuma-calendar', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'lucuma-calendar' );
		wp_enqueue_script( 'lucuma-calendar' );

		static $localized = false;
		if ( ! $localized ) {
			$localized = true;
			wp_localize_script(
				'lucuma-calendar',
				'LucumaCalendar',
				array(
					'rest'          => esc_url_raw( rest_url( Rest::NS . '/' ) ),
					'duration'      => (int) $s['duration'],
					'services'      => array_map(
						function ( $sv ) {
							return array(
								'id'       => $sv['id'],
								'name'     => $sv['name'],
								'desc'     => $sv['desc'],
								'duration' => (int) $sv['duration'],
								'price'    => $sv['price'],
							);
						},
						Settings::services()
					),
					'servicesTitle' => $s['services_title'],
					'fields'        => array_map(
						function ( $f ) {
							return array(
								'id'          => $f['id'],
								'type'        => $f['type'],
								'label'       => $f['label'],
								'placeholder' => $f['placeholder'],
								'options'     => array_values( (array) $f['options'] ),
								'required'    => (bool) $f['required'],
							);
						},
						Settings::fields()
					),
					'maxDays'       => (int) $s['max_days'],
					'meet'          => (bool) ( $s['create_meet'] && Google::is_connected() ),
					'phoneRequired' => (bool) $s['phone_required'],
					'successMsg'    => $s['success_msg'],
					'redirect'      => $s['redirect_url'],
					'gtmUserData'   => (bool) $s['gtm_user_data'],
				)
			);
		}

		$accent = sanitize_hex_color( $atts['accent'] ) ?: '#174FCA';

		return sprintf(
			'<div class="lucuma-cal" style="--lc-accent:%s" data-title="%s" data-description="%s" data-service="%s"><noscript>Activa JavaScript para agendar una reunión.</noscript></div>',
			esc_attr( $accent ),
			esc_attr( $atts['title'] ),
			esc_attr( $atts['description'] ),
			esc_attr( sanitize_key( $atts['service'] ) )
		);
	}
}
