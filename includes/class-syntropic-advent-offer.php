<?php

defined( 'ABSPATH' ) || exit;

/**
 * What the widget gets (docs/contract.md): the grid as a shopper may see it now, and an opened
 * window's deal with money and discounts formatted in the store's currency and language.
 */
final class Syntropic_Advent_Offer {
	/**
	 * @param string[] $opened The days this visitor opened.
	 */
	public static function state( Syntropic_Advent_Calendar $calendar, array $theme, $now, array $opened ) {
		$today = Syntropic_Advent_Calendar::today( $now );
		$phase = $calendar->phase( $today );
		if ( ! in_array( $phase, array( Syntropic_Advent_Calendar::TEASER, Syntropic_Advent_Calendar::RUNNING ), true ) ) {
			return array( 'visible' => false );
		}
		$tomorrow = ( new DateTimeImmutable( $today, new DateTimeZone( 'UTC' ) ) )->modify( '+1 day' )->format( 'Y-m-d' );
		$days     = array();
		foreach ( $calendar->dates() as $index => $date ) {
			$days[] = array(
				'n'     => $index + 1,
				'date'  => $date,
				'state' => Syntropic_Advent_Calendar::window_state( $date, $today ),
			);
		}
		$last  = min( $today, $calendar->settings['ends_on'] );
		$state = array(
			'visible'           => true,
			'phase'             => $phase,
			'storeName'         => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'today'             => $today,
			'startsOn'          => $calendar->settings['starts_on'],
			'endsOn'            => $calendar->settings['ends_on'],
			'secondsToMidnight' => max( 0, Syntropic_Advent_Calendar::start_of( $tomorrow ) - $now ),
			'days'              => $days,
			'opened'            => array_values(
				array_filter(
					$opened,
					static function ( $date ) use ( $calendar, $last ) {
						return $date >= $calendar->settings['starts_on'] && $date <= $last;
					}
				)
			),
			'theme'             => $theme,
		);
		if ( Syntropic_Advent_Calendar::TEASER === $phase ) {
			$state['secondsToStart'] = max( 0, Syntropic_Advent_Calendar::start_of( $calendar->settings['starts_on'] ) - $now );
		}
		return $state;
	}

	public static function offer( Syntropic_Advent_Calendar $calendar, $date, $expired ) {
		$day          = $calendar->day( $date );
		$has_discount = Syntropic_Advent_Calendar::has_discount( $day );
		$offer        = array(
			'date'       => $date,
			'n'          => $calendar->number( $date ),
			'expired'    => (bool) $expired,
			'discount'   => $has_discount ? self::discount_label( $day ) : null,
			'kind'       => $has_discount ? $day['kind'] : null,
			'code'       => $has_discount && '' !== $day['code'] ? $day['code'] : null,
			'forProduct' => false,
			'minOrder'   => null,
			'message'    => $day['message'],
			'product'    => null,
		);
		// The product of the day and a minimum order are Pro; the free plugin leaves them out.
		return apply_filters( 'syntropic_advent_offer', $offer, $day, $calendar );
	}

	public static function discount_label( array $day ) {
		switch ( $day['kind'] ) {
			case 'percent':
				return '-' . self::number( $day['value'] ) . '%';
			case 'amount':
				return '-' . self::money( $day['value'] );
			default:
				return __( 'Free shipping', 'spinacz-advent-calendar-daily-deals' );
		}
	}

	/** "15" for 15.00, "12.5" in the store's decimal separator for 12.50. */
	public static function number( $value ) {
		$formatted = rtrim( rtrim( number_format( (float) $value, 2, '.', '' ), '0' ), '.' );
		return str_replace( '.', wc_get_price_decimal_separator(), $formatted );
	}

	/** An amount as the store prints prices, as plain text. */
	public static function money( $value ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( (float) $value ) ), ENT_QUOTES, 'UTF-8' );
	}
}
