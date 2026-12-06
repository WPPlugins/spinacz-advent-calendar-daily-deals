<?php

defined( 'ABSPATH' ) || exit;

/**
 * The day's codes as WooCommerce coupons. Each day with a discount has its own coupon, shared by
 * all shoppers, which the plugin creates and keeps in line with the calendar when the merchant
 * saves it. A coupon works only on its day in the store's time zone (checked when WooCommerce
 * validates it, and `date_expires` ends it at midnight) and only while the calendar is on. While
 * the plugin is inactive its coupons are drafts, which WooCommerce does not accept.
 */
final class Syntropic_Advent_Coupons {
	const DAY_META = '_syntropic_advent_day';

	/** @var Syntropic_Advent_Store */
	private $store;

	public function __construct( Syntropic_Advent_Store $store ) {
		$this->store = $store;
	}

	public function register() {
		add_filter( 'woocommerce_coupon_is_valid', array( $this, 'only_on_its_day' ), 10, 2 );
	}

	/**
	 * Refuses a calendar coupon outside its day, with a message the shopper understands.
	 *
	 * @param bool      $valid  Whether WooCommerce found the coupon valid so far.
	 * @param WC_Coupon $coupon The coupon.
	 * @throws Exception When the coupon belongs to another day or the calendar is off.
	 */
	public function only_on_its_day( $valid, $coupon ) {
		if ( ! $valid || ! $coupon instanceof WC_Coupon ) {
			return $valid;
		}
		$day = (string) $coupon->get_meta( self::DAY_META );
		if ( '' === $day ) {
			return $valid;
		}
		$calendar = $this->store->calendar();
		$saved    = $calendar->day( $day );
		$today    = Syntropic_Advent_Calendar::today();
		if ( Syntropic_Advent_Calendar::RUNNING !== $calendar->phase( $today ) || $day !== $today || ! $calendar->holds( $day )
			|| strtoupper( $saved['code'] ) !== strtoupper( $coupon->get_code() ) ) {
			throw new Exception(
				esc_html(
					sprintf(
						/* translators: %s: the coupon code. */
						__( 'The code %s works only on its day of the calendar.', 'spinacz-advent-calendar-daily-deals' ),
						$coupon->get_code()
					)
				),
				105
			);
		}
		return $valid;
	}

	/**
	 * Brings every coupon in line with the saved calendar: creates the missing ones, updates the
	 * ones the plugin owns, makes drafts of days without a discount or outside the dates.
	 *
	 * @return array<string, array> The days with their codes and coupon ids.
	 */
	public function sync( Syntropic_Advent_Calendar $calendar ) {
		$days    = $calendar->days;
		$in_dates = array_flip( $calendar->dates() );
		foreach ( $days as $date => $day ) {
			$wanted = isset( $in_dates[ $date ] ) && Syntropic_Advent_Calendar::has_discount( $day );
			$coupon = $day['coupon_id'] > 0 ? new WC_Coupon( $day['coupon_id'] ) : null;
			if ( $coupon && ( ! $coupon->get_id() || 'shop_coupon' !== get_post_type( $coupon->get_id() ) ) ) {
				$coupon = null;
			}
			if ( ! $wanted ) {
				if ( $coupon && 'draft' !== $coupon->get_status() ) {
					$coupon->set_status( 'draft' );
					$coupon->save();
				}
				$days[ $date ] = $day;
				continue;
			}
			if ( ! $coupon ) {
				$coupon        = new WC_Coupon();
				$day['code']   = $this->free_code( $calendar->settings['prefix'], $date, $day['code'] );
			}
			$this->fill( $coupon, $date, $day, $calendar->settings );
			$day['coupon_id'] = $coupon->save();
			$days[ $date ]    = $day;
		}
		return $days;
	}

	/** Makes drafts of all calendar coupons (deactivation) so none works without the plugin. */
	public static function park_all() {
		foreach ( self::coupon_ids() as $id ) {
			$coupon = new WC_Coupon( $id );
			if ( $coupon->get_id() && 'draft' !== $coupon->get_status() ) {
				$coupon->set_status( 'draft' );
				$coupon->save();
			}
		}
	}

	/** @return int[] */
	public static function coupon_ids() {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'shop_coupon',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only on activation, deactivation and uninstall.
					'meta_key'       => self::DAY_META,
				)
			)
		);
	}

	/** @return array<string, int> Uses of each day's coupon, by date. */
	public function usage( Syntropic_Advent_Calendar $calendar ) {
		$usage = array();
		foreach ( $calendar->days as $date => $day ) {
			if ( $day['coupon_id'] > 0 ) {
				$coupon         = new WC_Coupon( $day['coupon_id'] );
				$usage[ $date ] = $coupon->get_id() ? (int) $coupon->get_usage_count() : 0;
			}
		}
		return $usage;
	}

	private function fill( WC_Coupon $coupon, $date, array $day, array $settings ) {
		switch ( $day['kind'] ) {
			case 'percent':
				$coupon->set_discount_type( 'percent' );
				$coupon->set_amount( $day['value'] );
				$coupon->set_free_shipping( false );
				break;
			case 'amount':
				$coupon->set_discount_type( 'fixed_cart' );
				$coupon->set_amount( $day['value'] );
				$coupon->set_free_shipping( false );
				break;
			default: // Free shipping: a coupon without a value that turns on free shipping methods.
				$coupon->set_discount_type( 'fixed_cart' );
				$coupon->set_amount( 0 );
				$coupon->set_free_shipping( true );
		}
		$coupon->set_code( $day['code'] );
		$coupon->set_product_ids( array() );
		$coupon->set_minimum_amount( '' );
		$coupon->set_date_expires( Syntropic_Advent_Calendar::start_of( $date ) + DAY_IN_SECONDS );
		$coupon->set_description(
			sprintf(
				/* translators: %s: the date of the calendar day. */
				__( 'Advent calendar, code of %s. Edit it in WooCommerce > Advent Calendar.', 'spinacz-advent-calendar-daily-deals' ),
				wp_date( get_option( 'date_format' ), Syntropic_Advent_Calendar::start_of( $date ) )
			)
		);
		$coupon->set_status( 'publish' );
		$coupon->update_meta_data( self::DAY_META, $date );
		// Pro narrows the code to the product of the day and sets the minimum order.
		do_action( 'syntropic_advent_fill_coupon', $coupon, $date, $day, $settings );
	}

	/** The day's code, or a new one when it is empty or another coupon already has it. */
	private function free_code( $prefix, $date, $code ) {
		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			if ( '' !== $code && ! wc_get_coupon_id_by_code( $code ) ) {
				return $code;
			}
			$code = Syntropic_Advent_Calendar::new_code( $prefix, $date );
		}
		return $code;
	}
}
