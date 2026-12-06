<?php

defined( 'ABSPATH' ) || exit;

/**
 * The calendar on the store's pages: the widget script while the calendar is visible (teaser or
 * running) and on any page holding the `[spinacz_advent_calendar]` shortcode, deferred to the footer so
 * it never competes with the store's own resources. Checkout stays clean.
 */
final class Syntropic_Advent_Storefront {
	const HANDLE    = 'syntropic-advent-widget';
	const SHORTCODE = 'spinacz_advent_calendar';
	const ANCHOR    = 'advent-calendar';

	/** @var Syntropic_Advent_Store */
	private $store;

	/** @var bool */
	private $inline = false;

	public function __construct( Syntropic_Advent_Store $store ) {
		$this->store = $store;
	}

	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'configure' ), 1 );
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
	}

	public static function script_url() {
		return SYNTROPIC_ADVENT_URL . 'assets/js/widget.js';
	}

	public static function register_script() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}
		wp_register_script(
			self::HANDLE,
			self::script_url(),
			array( 'wp-i18n' ),
			SYNTROPIC_ADVENT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_set_script_translations( self::HANDLE, 'spinacz-advent-calendar-daily-deals', SYNTROPIC_ADVENT_TRANSLATIONS );
	}

	public function enqueue() {
		if ( $this->excluded_page() || ! $this->store->calendar()->visible( Syntropic_Advent_Calendar::today() ) ) {
			return;
		}
		self::register_script();
		wp_enqueue_script( self::HANDLE );
	}

	/** The element the widget draws the calendar into, on a page of the merchant's choice. */
	public function shortcode() {
		$this->inline = true;
		self::register_script();
		wp_enqueue_script( self::HANDLE );
		return '<div id="' . esc_attr( self::ANCHOR ) . '" class="advent-calendar"></div>';
	}

	/** The widget's config (docs/contract.md), set once the page knows whether it holds the shortcode. */
	public function configure() {
		if ( ! wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}
		$config = array(
			'api'      => untrailingslashit( rest_url( Syntropic_Advent_Rest::NAMESPACE_V1 ) ),
			'storeApi' => untrailingslashit( rest_url( 'wc/store/v1' ) ),
			'cartUrl'  => wc_get_cart_url(),
			'locale'   => str_replace( '_', '-', determine_locale() ),
			'inline'   => $this->inline,
		);
		wp_add_inline_script( self::HANDLE, 'window.__ADVENT_CALENDAR__=' . wp_json_encode( $config ) . ';', 'before' );
	}

	private function excluded_page() {
		return is_admin() || ( function_exists( 'is_checkout' ) && is_checkout() ) || is_feed() || is_embed();
	}
}
