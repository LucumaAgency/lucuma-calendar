<?php
/**
 * Plugin Name:       Lucuma Calendar
 * Plugin URI:        https://github.com/LucumaAgency/lucuma-calendar
 * Description:       Agenda de reuniones conectada a Google Calendar (con Google Meet) y con eventos para Google Tag Manager. Shortcode: [lucuma_calendar]
 * Version:           0.4.0
 * Author:            Lucuma Agency
 * Author URI:        https://lucumaagency.com
 * Text Domain:       lucuma-calendar
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LUCUMA_CAL_VERSION', '0.4.0' );
define( 'LUCUMA_CAL_FILE', __FILE__ );
define( 'LUCUMA_CAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'LUCUMA_CAL_URL', plugin_dir_url( __FILE__ ) );

require_once LUCUMA_CAL_DIR . 'includes/class-settings.php';
require_once LUCUMA_CAL_DIR . 'includes/class-google.php';
require_once LUCUMA_CAL_DIR . 'includes/class-broker.php';
require_once LUCUMA_CAL_DIR . 'includes/class-availability.php';
require_once LUCUMA_CAL_DIR . 'includes/class-bookings.php';
require_once LUCUMA_CAL_DIR . 'includes/class-rest.php';
require_once LUCUMA_CAL_DIR . 'includes/class-shortcode.php';

add_action(
	'plugins_loaded',
	function () {
		\LucumaCalendar\Settings::init();
		\LucumaCalendar\Bookings::init();
		\LucumaCalendar\Rest::init();
		\LucumaCalendar\Broker::init();
		\LucumaCalendar\Shortcode::init();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=lucuma-calendar' ) ) . '">Ajustes</a>' );
		return $links;
	}
);
