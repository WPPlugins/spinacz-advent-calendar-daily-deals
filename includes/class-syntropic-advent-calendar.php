<?php

defined( 'ABSPATH' ) || exit;

/**
 * The store's calendar: its dates, what each day offers and which window a shopper may open.
 * Dates are calendar days in the store's time zone, and "today" always comes from the server.
 */
final class Syntropic_Advent_Calendar {
	const MAX_DAYS        = 31;
	const MAX_TEASER_DAYS = 14;
	const MESSAGE_LENGTH  = 160;
	const KINDS           = array( 'percent', 'amount', 'shipping' );
	// Letters and digits a shopper cannot confuse when typing the code (no 0/O, 1/I/L).
	const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

	const OFF     = 'off';
	const TEASER  = 'teaser';
	const RUNNING = 'running';
	const ENDED   = 'ended';

	/** @var array{enabled: bool, starts_on: string, ends_on: string, teaser_days: int, prefix: string, min_order: string} */
	public $settings;

	/** @var array<string, array{kind: string, value: string, message: string, product_id: int, code: string, coupon_id: int}> */
	public $days;

	public function __construct( array $settings, array $days ) {
		$this->settings = $settings;
		$this->days     = $days;
	}

	/** @return string[] Every date of the calendar, `Y-m-d`. */
	public function dates() {
		$dates = array();
		$day   = new DateTimeImmutable( $this->settings['starts_on'], new DateTimeZone( 'UTC' ) );
		$end   = $this->settings['ends_on'];
		while ( $day->format( 'Y-m-d' ) <= $end && count( $dates ) < self::MAX_DAYS ) {
			$dates[] = $day->format( 'Y-m-d' );
			$day     = $day->modify( '+1 day' );
		}
		return $dates;
	}

	public function phase( $today ) {
		if ( ! $this->settings['enabled'] ) {
			return self::OFF;
		}
		if ( $today > $this->settings['ends_on'] ) {
			return self::ENDED;
		}
		if ( $today >= $this->settings['starts_on'] ) {
			return self::RUNNING;
		}
		return self::days_between( $today, $this->settings['starts_on'] ) <= $this->settings['teaser_days'] ? self::TEASER : self::OFF;
	}

	public function visible( $today ) {
		return in_array( $this->phase( $today ), array( self::TEASER, self::RUNNING ), true );
	}

	public function number( $date ) {
		return self::days_between( $this->settings['starts_on'], $date ) + 1;
	}

	public function holds( $date ) {
		return $date >= $this->settings['starts_on'] && $date <= $this->settings['ends_on'];
	}

	/** The day as saved, or an empty day. */
	public function day( $date ) {
		return isset( $this->days[ $date ] ) ? $this->days[ $date ] : self::empty_day();
	}

	public static function empty_day() {
		return array(
			'kind'       => '',
			'value'      => '',
			'message'    => '',
			'product_id' => 0,
			'code'       => '',
			'coupon_id'  => 0,
		);
	}

	/** The day gives a code: a discount with its value, or free shipping. */
	public static function has_discount( array $day ) {
		return 'shipping' === $day['kind'] || ( in_array( $day['kind'], array( 'percent', 'amount' ), true ) && '' !== $day['value'] );
	}

	/**
	 * The day's percent or amount code takes only the product of the day off; free shipping and
	 * a day without a product stay with the whole order.
	 */
	public static function for_product( array $day ) {
		return $day['product_id'] > 0 && in_array( $day['kind'], array( 'percent', 'amount' ), true ) && self::has_discount( $day );
	}

	public static function window_state( $date, $today ) {
		if ( $date < $today ) {
			return 'past';
		}
		return $date === $today ? 'today' : 'future';
	}

	public static function days_between( $from, $to ) {
		$a = new DateTimeImmutable( $from, new DateTimeZone( 'UTC' ) );
		$b = new DateTimeImmutable( $to, new DateTimeZone( 'UTC' ) );
		return (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / DAY_IN_SECONDS );
	}

	/** Today in the store's time zone, `Y-m-d`. */
	public static function today( $now = null ) {
		return self::local( null === $now ? time() : $now )->format( 'Y-m-d' );
	}

	public static function local( $timestamp ) {
		return ( new DateTimeImmutable( '@' . (int) $timestamp ) )->setTimezone( wp_timezone() );
	}

	/** The Unix time of midnight starting `$date` in the store's time zone. */
	public static function start_of( $date ) {
		return ( new DateTimeImmutable( $date . ' 00:00:00', wp_timezone() ) )->getTimestamp();
	}

	/** 1–24 December of this year, or of the next once this year's has ended. */
	public static function default_dates( $today ) {
		$year = (int) substr( $today, 0, 4 );
		if ( $today > $year . '-12-24' ) {
			++$year;
		}
		return array( $year . '-12-01', $year . '-12-24' );
	}

	/** A code nobody can guess before its window opens: the prefix, the day of the month, five random characters. */
	public static function new_code( $prefix, $date ) {
		$suffix = '';
		$max    = strlen( self::CODE_ALPHABET ) - 1;
		for ( $i = 0; $i < 5; $i++ ) {
			$suffix .= self::CODE_ALPHABET[ random_int( 0, $max ) ];
		}
		return $prefix . substr( $date, 8, 2 ) . $suffix;
	}

	public static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return false;
		}
		list( $year, $month, $day ) = array_map( 'intval', explode( '-', $value ) );
		return checkdate( $month, $day, $year );
	}

	public static function valid_prefix( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[A-Z][A-Z0-9]{1,11}$/', $value );
	}
}
