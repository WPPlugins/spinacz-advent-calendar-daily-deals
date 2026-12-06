<?php
/**
 * Plugin Name: Spinacz Advent Calendar & Daily Deals
 * Description: A calendar of daily deals for your WooCommerce store: every day shoppers open one window and get that day's coupon code or product of the day. For Advent, the 12 days of Christmas, Black Friday week or any run of days.
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 9.6
 * WC tested up to: 11.3
 * Author: Syntropic
 * Author URI: https://syntropicsignal.ai
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: spinacz-advent-calendar-daily-deals
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

// The Pro copy activated while the free one is active (or the other way round): Freemius
// deactivates the other copy instead of loading the plugin twice.
if ( function_exists( 'syntropic_advent_fs' ) && syntropic_advent_fs() ) {
	syntropic_advent_fs()->set_basename( false, __FILE__ );
	return;
}

define( 'SYNTROPIC_ADVENT_VERSION', '1.0.0' );
define( 'SYNTROPIC_ADVENT_FILE', __FILE__ );
define( 'SYNTROPIC_ADVENT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SYNTROPIC_ADVENT_URL', plugin_dir_url( __FILE__ ) );
define( 'SYNTROPIC_ADVENT_SLUG', 'spinacz-advent-calendar-daily-deals' );
// Pro's bundled translations; the WordPress.org version gets them from translate.wordpress.org.
define( 'SYNTROPIC_ADVENT_TRANSLATIONS', SYNTROPIC_ADVENT_DIR . 'languages__premium_only/' );

require_once SYNTROPIC_ADVENT_DIR . 'includes/freemius-config.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-theme.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-calendar.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-store.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-coupons.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-offer.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-rest.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-storefront.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-billing.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-admin.php';
require_once SYNTROPIC_ADVENT_DIR . 'includes/class-syntropic-advent-plugin.php';

register_activation_hook( __FILE__, array( 'Syntropic_Advent_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Syntropic_Advent_Plugin', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SYNTROPIC_ADVENT_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SYNTROPIC_ADVENT_FILE, true );
		}
	}
);

// Declared conditionally, so it exists only once this file has run (an unconditional function
// would exist from the start and the check at the top would always find it).
if ( ! function_exists( 'syntropic_advent_fs' ) ) {
	/** The Freemius instance, or null before its product keys and SDK are in place. */
	function syntropic_advent_fs() {
		return Syntropic_Advent_Billing::freemius();
	}
}

// Freemius starts with the plugin file, before plugins_loaded, as its SDK expects.
Syntropic_Advent_Billing::boot();

add_action(
	'plugins_loaded',
	static function () {
		Syntropic_Advent_Plugin::instance()->initialize();
	}
);

// The bundled translations when WordPress has none of its own for the locale.
add_filter(
	'load_textdomain_mofile',
	static function ( $mofile, $domain ) {
		if ( SYNTROPIC_ADVENT_SLUG !== $domain || is_readable( $mofile ) ) {
			return $mofile;
		}
		$bundled = SYNTROPIC_ADVENT_TRANSLATIONS . $domain . '-' . determine_locale() . '.mo';
		return is_readable( $bundled ) ? $bundled : $mofile;
	},
	10,
	2
);
