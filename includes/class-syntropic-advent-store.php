<?php

defined( 'ABSPATH' ) || exit;

/**
 * What the plugin keeps: the calendar's settings, its days and its look in options, and the
 * windows shoppers opened in its own table (one row per day and visitor).
 */
final class Syntropic_Advent_Store {
	const SETTINGS_OPTION = 'syntropic_advent_settings';
	const DAYS_OPTION     = 'syntropic_advent_days';
	const THEME_OPTION    = 'syntropic_advent_theme';
	const DB_VERSION      = '1';
	const DB_OPTION       = 'syntropic_advent_db_version';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'syntropic_advent_opens';
	}

	/** Creates or updates the opens table; runs on activation and when the schema version moves. */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				visitor char(20) NOT NULL,
				opened_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY day_visitor (day,visitor)
			) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install();
		}
	}

	public function calendar() {
		return new Syntropic_Advent_Calendar( $this->settings(), $this->days() );
	}

	public function settings() {
		$saved = get_option( self::SETTINGS_OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		list( $starts, $ends ) = Syntropic_Advent_Calendar::default_dates( Syntropic_Advent_Calendar::today() );
		$settings = array(
			'enabled'     => ! empty( $saved['enabled'] ),
			'starts_on'   => isset( $saved['starts_on'] ) && Syntropic_Advent_Calendar::valid_date( $saved['starts_on'] ) ? $saved['starts_on'] : $starts,
			'ends_on'     => isset( $saved['ends_on'] ) && Syntropic_Advent_Calendar::valid_date( $saved['ends_on'] ) ? $saved['ends_on'] : $ends,
			'teaser_days' => isset( $saved['teaser_days'] ) ? max( 0, min( Syntropic_Advent_Calendar::MAX_TEASER_DAYS, (int) $saved['teaser_days'] ) ) : 7,
			'prefix'      => isset( $saved['prefix'] ) && Syntropic_Advent_Calendar::valid_prefix( $saved['prefix'] ) ? $saved['prefix'] : 'ADVENT',
			'min_order'   => isset( $saved['min_order'] ) ? (string) $saved['min_order'] : '',
		);
		if ( $settings['ends_on'] < $settings['starts_on'] ) {
			$settings['ends_on'] = $settings['starts_on'];
		}
		return $settings;
	}

	public function save_settings( array $settings ) {
		update_option( self::SETTINGS_OPTION, $settings, true );
	}

	/** @return array<string, array> Saved days by date. */
	public function days() {
		$saved = get_option( self::DAYS_OPTION, array() );
		$days  = array();
		foreach ( is_array( $saved ) ? $saved : array() as $date => $day ) {
			if ( ! Syntropic_Advent_Calendar::valid_date( (string) $date ) || ! is_array( $day ) ) {
				continue;
			}
			$days[ (string) $date ] = array_merge( Syntropic_Advent_Calendar::empty_day(), array_intersect_key( $day, Syntropic_Advent_Calendar::empty_day() ) );
			$days[ (string) $date ]['product_id'] = (int) $days[ (string) $date ]['product_id'];
			$days[ (string) $date ]['coupon_id']  = (int) $days[ (string) $date ]['coupon_id'];
		}
		ksort( $days );
		return $days;
	}

	public function save_days( array $days ) {
		ksort( $days );
		update_option( self::DAYS_OPTION, $days, true );
	}

	public function theme() {
		return Syntropic_Advent_Theme::stored( get_option( self::THEME_OPTION, null ) );
	}

	public function save_theme( array $theme ) {
		update_option( self::THEME_OPTION, $theme, true );
	}

	/** Records today's window for a visitor; a second open of the same window counts once. */
	public function record_open( $date, $visitor, $now ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, written once per window and visitor.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (day, visitor, opened_at) VALUES (%s, %s, %s)',
				self::table(),
				$date,
				$visitor,
				gmdate( 'Y-m-d H:i:s', $now )
			)
		);
	}

	/** @return string[] The days this visitor opened, within the calendar. */
	public function opened_days( $visitor, $from, $to ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- per visitor, read once per page.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT day FROM %i WHERE visitor = %s AND day BETWEEN %s AND %s ORDER BY day',
				self::table(),
				$visitor,
				$from,
				$to
			)
		);
		return array_map( 'strval', (array) $rows );
	}

	/** @return array<string, int> Opens by day, within the calendar. */
	public function opens_by_day( $from, $to ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin screen only.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT day, COUNT(*) AS opens FROM %i WHERE day BETWEEN %s AND %s GROUP BY day',
				self::table(),
				$from,
				$to
			),
			ARRAY_A
		);
		$opens = array();
		foreach ( (array) $rows as $row ) {
			$opens[ (string) $row['day'] ] = (int) $row['opens'];
		}
		return $opens;
	}

	public static function uninstall() {
		global $wpdb;
		foreach ( array( self::SETTINGS_OPTION, self::DAYS_OPTION, self::THEME_OPTION, self::DB_OPTION ) as $option ) {
			delete_option( $option );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) );
	}
}
