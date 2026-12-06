<?php

defined( 'ABSPATH' ) || exit;

/** Wires the plugin's parts together once WooCommerce is loaded. */
final class Syntropic_Advent_Plugin {
	/** @var Syntropic_Advent_Plugin|null */
	private static $instance = null;

	/** @var Syntropic_Advent_Store */
	public $store;

	/** @var object|null The Pro module, when this copy runs Pro. */
	public $pro = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function initialize() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		Syntropic_Advent_Store::maybe_install();
		$this->store = new Syntropic_Advent_Store();
		$coupons     = new Syntropic_Advent_Coupons( $this->store );
		$coupons->register();
		( new Syntropic_Advent_Rest( $this->store ) )->register();
		( new Syntropic_Advent_Storefront( $this->store ) )->register();
		$this->pro = Syntropic_Advent_Billing::pro( $this->store );
		if ( is_admin() ) {
			( new Syntropic_Advent_Admin( $this->store, $coupons, null !== $this->pro ) )->register();
		}
	}

	/** The calendar's coupons are drafts while the plugin is off, so none works out of its day. */
	public static function deactivate() {
		if ( class_exists( 'WC_Coupon' ) ) {
			Syntropic_Advent_Coupons::park_all();
		}
	}

	/**
	 * Removes what the plugin keeps: its settings, days, look and opens table, and the calendar's
	 * coupons that have not been used. Used coupons stay as drafts, so past orders keep their code.
	 * Freemius runs it after its own uninstall event (after_uninstall).
	 */
	public static function uninstall() {
		if ( class_exists( 'WC_Coupon' ) ) {
			foreach ( Syntropic_Advent_Coupons::coupon_ids() as $id ) {
				$coupon = new WC_Coupon( $id );
				if ( $coupon->get_usage_count() > 0 ) {
					$coupon->set_status( 'draft' );
					$coupon->save();
				} else {
					$coupon->delete( true );
				}
			}
		}
		Syntropic_Advent_Store::uninstall();
	}

	/** Back on: the saved calendar puts its coupons back. */
	public static function activate() {
		Syntropic_Advent_Store::install();
		if ( ! Syntropic_Advent_Billing::freemius() ) {
			register_uninstall_hook( SYNTROPIC_ADVENT_FILE, array( __CLASS__, 'uninstall' ) );
		}
		$restore = static function () {
			$store   = new Syntropic_Advent_Store();
			$coupons = new Syntropic_Advent_Coupons( $store );
			$store->save_days( $coupons->sync( $store->calendar() ) );
		};
		if ( did_action( 'woocommerce_init' ) ) {
			$restore();
		} else {
			add_action( 'woocommerce_init', $restore );
		}
	}
}
