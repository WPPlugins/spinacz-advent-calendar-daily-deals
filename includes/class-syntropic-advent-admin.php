<?php

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce > Advent Calendar: how the calendar is doing, its dates and days with their codes,
 * its look with a live preview drawn by the widget itself, and where it shows in the store.
 */
final class Syntropic_Advent_Admin {
	const SAVE_ACTION = 'syntropic_advent_save';
	const LOOK_ACTION = 'syntropic_advent_look';
	const CAPABILITY  = 'manage_woocommerce';
	const MAX_AMOUNT  = 1000000;

	/** @var Syntropic_Advent_Store */
	private $store;

	/** @var Syntropic_Advent_Coupons */
	private $coupons;

	/** @var bool */
	private $pro;

	public function __construct( Syntropic_Advent_Store $store, Syntropic_Advent_Coupons $coupons, $pro ) {
		$this->store   = $store;
		$this->coupons = $coupons;
		$this->pro     = (bool) $pro;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'save' ) );
		add_action( 'admin_post_' . self::LOOK_ACTION, array( $this, 'save_look' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SYNTROPIC_ADVENT_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Advent Calendar', 'spinacz-advent-calendar-daily-deals' ),
			__( 'Advent Calendar', 'spinacz-advent-calendar-daily-deals' ),
			self::CAPABILITY,
			SYNTROPIC_ADVENT_SLUG,
			array( $this, 'render' )
		);
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'spinacz-advent-calendar-daily-deals' ) . '</a>' );
		return $links;
	}

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => SYNTROPIC_ADVENT_SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, SYNTROPIC_ADVENT_SLUG ) ) {
			return;
		}
		Syntropic_Advent_Storefront::register_script();
		wp_enqueue_style( 'syntropic-advent-admin', SYNTROPIC_ADVENT_URL . 'assets/css/admin.css', array(), SYNTROPIC_ADVENT_VERSION );
		wp_enqueue_script( 'syntropic-advent-admin', SYNTROPIC_ADVENT_URL . 'assets/js/admin.js', array( Syntropic_Advent_Storefront::HANDLE ), SYNTROPIC_ADVENT_VERSION, true );
		wp_set_script_translations( 'syntropic-advent-admin', 'spinacz-advent-calendar-daily-deals', SYNTROPIC_ADVENT_TRANSLATIONS );
	}

	// ── saving ──────────────────────────────────────────────────────────────────

	public function save() {
		$this->guard( self::SAVE_ACTION );
		$current  = $this->store->settings();
		$settings = $current;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$settings['enabled']     = ! empty( $_POST['enabled'] );
		$starts                  = isset( $_POST['starts_on'] ) ? sanitize_text_field( wp_unslash( $_POST['starts_on'] ) ) : '';
		$ends                    = isset( $_POST['ends_on'] ) ? sanitize_text_field( wp_unslash( $_POST['ends_on'] ) ) : '';
		$settings['teaser_days'] = isset( $_POST['teaser_days'] ) ? max( 0, min( Syntropic_Advent_Calendar::MAX_TEASER_DAYS, absint( $_POST['teaser_days'] ) ) ) : $current['teaser_days'];
		$prefix                  = isset( $_POST['prefix'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['prefix'] ) ) ) : $current['prefix'];
		$posted_days             = isset( $_POST['days'] ) && is_array( $_POST['days'] ) ? map_deep( wp_unslash( $_POST['days'] ), 'sanitize_text_field' ) : array();
		$fill                    = ! empty( $_POST['fill'] );
		$fill_kind               = isset( $_POST['fill_kind'] ) ? sanitize_key( wp_unslash( $_POST['fill_kind'] ) ) : '';
		$fill_value              = isset( $_POST['fill_value'] ) ? sanitize_text_field( wp_unslash( $_POST['fill_value'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$notice = 'saved';
		if ( ! Syntropic_Advent_Calendar::valid_date( $starts ) || ! Syntropic_Advent_Calendar::valid_date( $ends ) || $ends < $starts
			|| Syntropic_Advent_Calendar::days_between( $starts, $ends ) >= Syntropic_Advent_Calendar::MAX_DAYS ) {
			$notice = 'dates';
		} else {
			$settings['starts_on'] = $starts;
			$settings['ends_on']   = $ends;
		}
		if ( Syntropic_Advent_Calendar::valid_prefix( $prefix ) ) {
			$settings['prefix'] = $prefix;
		} elseif ( 'saved' === $notice ) {
			$notice = 'prefix';
		}
		$settings = apply_filters( 'syntropic_advent_save_settings', $settings, $current );

		$days     = $this->store->days();
		$calendar = new Syntropic_Advent_Calendar( $settings, $days );
		foreach ( $calendar->dates() as $date ) {
			$day = $calendar->day( $date );
			if ( $fill ) {
				$discount = self::discount( $fill_kind, $fill_value );
				if ( null === $discount ) {
					$notice = 'value';
					break;
				}
				list( $day['kind'], $day['value'] ) = $discount;
			} elseif ( isset( $posted_days[ $date ] ) && is_array( $posted_days[ $date ] ) ) {
				$posted   = $posted_days[ $date ];
				$discount = self::discount( isset( $posted['kind'] ) ? (string) $posted['kind'] : '', isset( $posted['value'] ) ? (string) $posted['value'] : '' );
				if ( null === $discount ) {
					$notice = 'value';
				} else {
					list( $day['kind'], $day['value'] ) = $discount;
				}
				$day['message'] = self::cut( isset( $posted['message'] ) ? (string) $posted['message'] : '', Syntropic_Advent_Calendar::MESSAGE_LENGTH );
				$day            = apply_filters( 'syntropic_advent_save_day', $day, $posted, $date );
			}
			$days[ $date ] = $day;
		}
		$calendar = new Syntropic_Advent_Calendar( $settings, $days );
		$this->store->save_settings( $settings );
		$this->store->save_days( $this->coupons->sync( $calendar ) );
		$this->back( $fill && 'saved' === $notice ? 'filled' : $notice );
	}

	public function save_look() {
		$this->guard( self::LOOK_ACTION );
		$theme = $this->store->theme();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$skin = isset( $_POST['skin'] ) ? sanitize_key( wp_unslash( $_POST['skin'] ) ) : '';
		if ( '' !== $skin && 'custom' !== $skin ) {
			$skinned = Syntropic_Advent_Theme::with_skin( $skin, $theme );
			if ( null !== $skinned ) {
				$theme = $skinned;
			}
		}
		if ( isset( $_POST['title'] ) ) {
			$theme['texts']['title'] = sanitize_text_field( wp_unslash( $_POST['title'] ) );
		}
		if ( isset( $_POST['nudge'] ) ) {
			$theme['texts']['nudge'] = sanitize_text_field( wp_unslash( $_POST['nudge'] ) );
		}
		if ( isset( $_POST['label'] ) ) {
			$theme['button']['label'] = sanitize_text_field( wp_unslash( $_POST['label'] ) );
		}
		if ( isset( $_POST['position'] ) ) {
			$theme['button']['position'] = sanitize_key( wp_unslash( $_POST['position'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$theme = apply_filters( 'syntropic_advent_save_theme', $theme );
		$valid = Syntropic_Advent_Theme::validate( $theme );
		if ( is_wp_error( $valid ) ) {
			$this->back( 'look-invalid' );
		}
		$this->store->save_theme( $valid[0] );
		$this->back( $valid[1] ? 'look-fixed' : 'look' );
	}

	/**
	 * A day's discount from a form: array( '', '' ) for none, array( 'shipping', '' ) for free
	 * shipping, null when the value is not a positive amount (a percent at most 100).
	 */
	public static function discount( $kind, $value ) {
		if ( 'shipping' === $kind ) {
			return array( 'shipping', '' );
		}
		$value = str_replace( array( ',', ' ' ), array( '.', '' ), trim( $value ) );
		if ( '' === $kind || '' === $value ) {
			return array( '', '' );
		}
		if ( ! in_array( $kind, array( 'percent', 'amount' ), true ) || ! is_numeric( $value ) ) {
			return null;
		}
		$amount = round( (float) $value, 2 );
		if ( $amount <= 0 || ( 'percent' === $kind && $amount > 100 ) || $amount > self::MAX_AMOUNT ) {
			return null;
		}
		return array( $kind, rtrim( rtrim( number_format( $amount, 2, '.', '' ), '0' ), '.' ) );
	}

	private static function cut( $text, $length ) {
		$text = trim( $text );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	private function guard( $action ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change the calendar.', 'spinacz-advent-calendar-daily-deals' ), 403 );
		}
		check_admin_referer( $action );
	}

	private function back( $notice ) {
		wp_safe_redirect( self::url( array( 'notice' => $notice ) ) );
		exit;
	}

	// ── screen ──────────────────────────────────────────────────────────────────

	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$calendar = $this->store->calendar();
		$theme    = $this->store->theme();
		$today    = Syntropic_Advent_Calendar::today();
		$opens    = $this->store->opens_by_day( $calendar->settings['starts_on'], $calendar->settings['ends_on'] );
		$usage    = $this->coupons->usage( $calendar );
		?>
		<div class="wrap syntropic-advent">
			<h1><?php esc_html_e( 'Advent Calendar', 'spinacz-advent-calendar-daily-deals' ); ?></h1>
			<?php
			$this->render_notice();
			$this->render_status( $calendar, $today, $opens, $usage );
			$this->render_calendar( $calendar, $today, $usage );
			$this->render_look( $theme );
			$this->render_placement();
			do_action( 'syntropic_advent_admin_sections', $calendar, $opens, $usage );
			if ( ! $this->pro ) {
				$this->render_pro();
			}
			?>
		</div>
		<?php
	}

	private function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice key after our own redirect.
		$notice  = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		$notices = array(
			'saved'        => array( 'success', __( 'Calendar saved. The day codes are up to date in WooCommerce > Coupons.', 'spinacz-advent-calendar-daily-deals' ) ),
			'filled'       => array( 'success', __( 'Every day now has the same deal.', 'spinacz-advent-calendar-daily-deals' ) ),
			'dates'        => array( 'warning', __( 'The last day cannot come before the first, and a calendar has at most 31 days. The other changes are saved.', 'spinacz-advent-calendar-daily-deals' ) ),
			'prefix'       => array( 'warning', __( 'The code prefix takes 2 to 12 capital letters and digits, starting with a letter. The other changes are saved.', 'spinacz-advent-calendar-daily-deals' ) ),
			'value'        => array( 'warning', __( 'A discount must be a number above zero, and a percentage at most 100. Days with another value kept their deal.', 'spinacz-advent-calendar-daily-deals' ) ),
			'look'         => array( 'success', __( 'Look saved. The store shows it on the next page load.', 'spinacz-advent-calendar-daily-deals' ) ),
			'look-fixed'   => array( 'success', __( 'Look saved. Some text colors were adjusted so the text stays readable.', 'spinacz-advent-calendar-daily-deals' ) ),
			'look-invalid' => array( 'error', __( 'The look could not be saved. Choose a look and try again.', 'spinacz-advent-calendar-daily-deals' ) ),
		);
		if ( isset( $notices[ $notice ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notices[ $notice ][0] ), esc_html( $notices[ $notice ][1] ) );
		}
	}

	private function render_status( Syntropic_Advent_Calendar $calendar, $today, array $opens, array $usage ) {
		$phase = $calendar->phase( $today );
		switch ( $phase ) {
			case Syntropic_Advent_Calendar::RUNNING:
				$day  = $calendar->day( $today );
				$line = sprintf(
					/* translators: 1: today's window number, 2: the number of windows. */
					__( 'On: today shoppers open window %1$d of %2$d.', 'spinacz-advent-calendar-daily-deals' ),
					$calendar->number( $today ),
					count( $calendar->dates() )
				);
				if ( Syntropic_Advent_Calendar::has_discount( $day ) && '' !== $day['code'] ) {
					/* translators: %s: today's coupon code. */
					$line .= ' ' . sprintf( __( "Today's code: %s.", 'spinacz-advent-calendar-daily-deals' ), $day['code'] );
				}
				break;
			case Syntropic_Advent_Calendar::TEASER:
				$line = sprintf(
					/* translators: %s: the date of the first day. */
					__( 'Teaser: the store counts down to the first window on %s.', 'spinacz-advent-calendar-daily-deals' ),
					self::date_label( $calendar->settings['starts_on'] )
				);
				break;
			case Syntropic_Advent_Calendar::ENDED:
				$line = __( 'Ended: the last window has passed. Set new dates for the next calendar.', 'spinacz-advent-calendar-daily-deals' );
				break;
			default:
				$line = $calendar->settings['enabled']
					? sprintf(
						/* translators: 1: number of teaser days, 2: date of the first day. */
						_n(
							'Scheduled: the button appears %1$d day before the first window on %2$s.',
							'Scheduled: the button appears %1$d days before the first window on %2$s.',
							$calendar->settings['teaser_days'],
							'spinacz-advent-calendar-daily-deals'
						),
						$calendar->settings['teaser_days'],
						self::date_label( $calendar->settings['starts_on'] )
					)
					: __( 'Off: shoppers do not see the calendar. Turn it on below.', 'spinacz-advent-calendar-daily-deals' );
		}
		?>
		<div class="syntropic-advent-card syntropic-advent-status">
			<p class="syntropic-advent-phase syntropic-advent-phase-<?php echo esc_attr( $phase ); ?>"><?php echo esc_html( $line ); ?></p>
			<div class="syntropic-advent-numbers">
				<div><strong><?php echo esc_html( number_format_i18n( isset( $opens[ $today ] ) ? $opens[ $today ] : 0 ) ); ?></strong><span><?php esc_html_e( 'opened today', 'spinacz-advent-calendar-daily-deals' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( array_sum( $opens ) ) ); ?></strong><span><?php esc_html_e( 'windows opened', 'spinacz-advent-calendar-daily-deals' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( array_sum( $usage ) ) ); ?></strong><span><?php esc_html_e( 'orders with a code', 'spinacz-advent-calendar-daily-deals' ); ?></span></div>
			</div>
		</div>
		<?php
	}

	private function render_calendar( Syntropic_Advent_Calendar $calendar, $today, array $usage ) {
		$settings = $calendar->settings;
		$kinds    = array(
			''         => __( 'No code', 'spinacz-advent-calendar-daily-deals' ),
			'percent'  => __( 'Percent off', 'spinacz-advent-calendar-daily-deals' ),
			'amount'   => __( 'Amount off', 'spinacz-advent-calendar-daily-deals' ),
			'shipping' => __( 'Free shipping', 'spinacz-advent-calendar-daily-deals' ),
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="syntropic-advent-card">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
			<?php wp_nonce_field( self::SAVE_ACTION ); ?>
			<h2><?php esc_html_e( 'Calendar', 'spinacz-advent-calendar-daily-deals' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'In the store', 'spinacz-advent-calendar-daily-deals' ); ?></th>
					<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?>> <?php esc_html_e( 'Show the calendar to shoppers', 'spinacz-advent-calendar-daily-deals' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="syntropic-advent-starts"><?php esc_html_e( 'First day', 'spinacz-advent-calendar-daily-deals' ); ?></label></th>
					<td><input type="date" id="syntropic-advent-starts" name="starts_on" value="<?php echo esc_attr( $settings['starts_on'] ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="syntropic-advent-ends"><?php esc_html_e( 'Last day', 'spinacz-advent-calendar-daily-deals' ); ?></label></th>
					<td><input type="date" id="syntropic-advent-ends" name="ends_on" value="<?php echo esc_attr( $settings['ends_on'] ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="syntropic-advent-teaser"><?php esc_html_e( 'Teaser days', 'spinacz-advent-calendar-daily-deals' ); ?></label></th>
					<td><input type="number" id="syntropic-advent-teaser" name="teaser_days" min="0" max="<?php echo esc_attr( (string) Syntropic_Advent_Calendar::MAX_TEASER_DAYS ); ?>" value="<?php echo esc_attr( (string) $settings['teaser_days'] ); ?>" class="small-text"></td>
				</tr>
				<tr>
					<th scope="row"><label for="syntropic-advent-prefix"><?php esc_html_e( 'Code prefix', 'spinacz-advent-calendar-daily-deals' ); ?></label></th>
					<td><input type="text" id="syntropic-advent-prefix" name="prefix" value="<?php echo esc_attr( $settings['prefix'] ); ?>" pattern="[A-Za-z][A-Za-z0-9]{1,11}" maxlength="12" class="regular-text code"></td>
				</tr>
				<?php do_action( 'syntropic_advent_admin_settings_rows', $settings ); ?>
			</table>

			<h2><?php esc_html_e( 'Days', 'spinacz-advent-calendar-daily-deals' ); ?></h2>
			<div class="syntropic-advent-fill">
				<label for="syntropic-advent-fill-kind"><?php esc_html_e( 'Same deal every day', 'spinacz-advent-calendar-daily-deals' ); ?></label>
				<select id="syntropic-advent-fill-kind" name="fill_kind">
					<?php foreach ( array_slice( $kinds, 1, null, true ) as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="text" name="fill_value" inputmode="decimal" class="small-text" aria-label="<?php esc_attr_e( 'Value', 'spinacz-advent-calendar-daily-deals' ); ?>">
				<button type="submit" name="fill" value="1" class="button"><?php esc_html_e( 'Set for all days', 'spinacz-advent-calendar-daily-deals' ); ?></button>
			</div>
			<div class="syntropic-advent-days-wrap">
			<table class="widefat striped syntropic-advent-days">
				<thead>
					<tr>
						<th scope="col">#</th>
						<th scope="col"><?php esc_html_e( 'Day', 'spinacz-advent-calendar-daily-deals' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Deal', 'spinacz-advent-calendar-daily-deals' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Value', 'spinacz-advent-calendar-daily-deals' ); ?></th>
						<?php do_action( 'syntropic_advent_admin_day_headers' ); ?>
						<th scope="col"><?php esc_html_e( 'Message', 'spinacz-advent-calendar-daily-deals' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Code', 'spinacz-advent-calendar-daily-deals' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $calendar->dates() as $index => $date ) : ?>
						<?php
						$day   = $calendar->day( $date );
						$field = 'days[' . $date . ']';
						$class = 'syntropic-advent-day-' . Syntropic_Advent_Calendar::window_state( $date, $today );
						?>
						<tr class="<?php echo esc_attr( $class ); ?>">
							<td><?php echo esc_html( (string) ( $index + 1 ) ); ?></td>
							<td><?php echo esc_html( self::date_label( $date, true ) ); ?></td>
							<td>
								<select name="<?php echo esc_attr( $field . '[kind]' ); ?>" aria-label="<?php esc_attr_e( 'Deal', 'spinacz-advent-calendar-daily-deals' ); ?>">
									<?php foreach ( $kinds as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $day['kind'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td><input type="text" inputmode="decimal" class="small-text" name="<?php echo esc_attr( $field . '[value]' ); ?>" value="<?php echo esc_attr( $day['value'] ); ?>" aria-label="<?php esc_attr_e( 'Value', 'spinacz-advent-calendar-daily-deals' ); ?>"></td>
							<?php do_action( 'syntropic_advent_admin_day_cells', $date, $day, $field ); ?>
							<td><input type="text" class="regular-text" maxlength="<?php echo esc_attr( (string) Syntropic_Advent_Calendar::MESSAGE_LENGTH ); ?>" name="<?php echo esc_attr( $field . '[message]' ); ?>" value="<?php echo esc_attr( $day['message'] ); ?>" aria-label="<?php esc_attr_e( 'Message', 'spinacz-advent-calendar-daily-deals' ); ?>"></td>
							<td class="syntropic-advent-code">
								<?php if ( Syntropic_Advent_Calendar::has_discount( $day ) && '' !== $day['code'] ) : ?>
									<code><?php echo esc_html( $day['code'] ); ?></code>
									<?php if ( ! empty( $usage[ $date ] ) ) : ?>
										<span class="syntropic-advent-uses">
											<?php
											/* translators: %d: number of orders that used the code. */
											echo esc_html( sprintf( _n( '%d order', '%d orders', $usage[ $date ], 'spinacz-advent-calendar-daily-deals' ), $usage[ $date ] ) );
											?>
										</span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save calendar', 'spinacz-advent-calendar-daily-deals' ); ?></button></p>
		</form>
		<?php
	}

	private function render_look( array $theme ) {
		$skins   = Syntropic_Advent_Theme::skins();
		$current = Syntropic_Advent_Theme::skin_of( $theme );
		$themes  = array();
		foreach ( $skins as $id => $skin ) {
			$themes[ $id ] = $skin['theme'];
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="syntropic-advent-card syntropic-advent-look"
			data-theme="<?php echo esc_attr( (string) wp_json_encode( $theme ) ); ?>"
			data-skins="<?php echo esc_attr( (string) wp_json_encode( $themes ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::LOOK_ACTION ); ?>">
			<?php wp_nonce_field( self::LOOK_ACTION ); ?>
			<h2><?php esc_html_e( 'Look', 'spinacz-advent-calendar-daily-deals' ); ?></h2>
			<div class="syntropic-advent-look-grid">
				<div>
					<fieldset class="syntropic-advent-skins">
						<legend class="screen-reader-text"><?php esc_html_e( 'Look', 'spinacz-advent-calendar-daily-deals' ); ?></legend>
						<?php foreach ( $skins as $id => $skin ) : ?>
							<label class="syntropic-advent-skin" style="--skin-surface:<?php echo esc_attr( $skin['theme']['colors']['surface'] ); ?>;--skin-accent:<?php echo esc_attr( $skin['theme']['colors']['accent'] ); ?>;--skin-gold:<?php echo esc_attr( $skin['theme']['colors']['gold'] ); ?>">
								<input type="radio" name="skin" value="<?php echo esc_attr( $id ); ?>" <?php checked( $current, $id ); ?>>
								<span class="syntropic-advent-swatch" aria-hidden="true"></span>
								<span><?php echo esc_html( $skin['name'] ); ?></span>
							</label>
						<?php endforeach; ?>
						<?php if ( null === $current ) : ?>
							<label class="syntropic-advent-skin"><input type="radio" name="skin" value="custom" checked> <span><?php esc_html_e( 'Your own', 'spinacz-advent-calendar-daily-deals' ); ?></span></label>
						<?php endif; ?>
					</fieldset>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="syntropic-advent-title"><?php esc_html_e( 'Title', 'spinacz-advent-calendar-daily-deals' ); ?></label></th>
							<td><input type="text" id="syntropic-advent-title" name="title" maxlength="40" class="regular-text" data-theme-path="texts.title" value="<?php echo esc_attr( $theme['texts']['title'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="syntropic-advent-nudge"><?php esc_html_e( 'Reminder', 'spinacz-advent-calendar-daily-deals' ); ?></label></th>
							<td><input type="text" id="syntropic-advent-nudge" name="nudge" maxlength="48" class="regular-text" data-theme-path="texts.nudge" value="<?php echo esc_attr( $theme['texts']['nudge'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="syntropic-advent-label"><?php esc_html_e( 'Button', 'spinacz-advent-calendar-daily-deals' ); ?></label></th>
							<td><input type="text" id="syntropic-advent-label" name="label" maxlength="24" class="regular-text" data-theme-path="button.label" value="<?php echo esc_attr( $theme['button']['label'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="syntropic-advent-position"><?php esc_html_e( 'Button place', 'spinacz-advent-calendar-daily-deals' ); ?></label></th>
							<td>
								<select id="syntropic-advent-position" name="position" data-theme-path="button.position">
									<option value="bottom-left" <?php selected( $theme['button']['position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom left', 'spinacz-advent-calendar-daily-deals' ); ?></option>
									<option value="bottom-right" <?php selected( $theme['button']['position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom right', 'spinacz-advent-calendar-daily-deals' ); ?></option>
									<option value="none" <?php selected( $theme['button']['position'], 'none' ); ?>><?php esc_html_e( 'No button (calendar only on its page)', 'spinacz-advent-calendar-daily-deals' ); ?></option>
								</select>
							</td>
						</tr>
					</table>
					<?php do_action( 'syntropic_advent_admin_look_editor', $theme ); ?>
					<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save look', 'spinacz-advent-calendar-daily-deals' ); ?></button></p>
				</div>
				<div class="syntropic-advent-preview" aria-label="<?php esc_attr_e( 'Preview', 'spinacz-advent-calendar-daily-deals' ); ?>">
					<div class="syntropic-advent-preview-sheet" data-preview="sheet"></div>
					<div class="syntropic-advent-preview-page" data-preview="launch"></div>
				</div>
			</div>
		</form>
		<?php
	}

	private function render_placement() {
		$shortcode = '[' . Syntropic_Advent_Storefront::SHORTCODE . ']';
		$link      = home_url( '/#' . Syntropic_Advent_Storefront::ANCHOR );
		?>
		<div class="syntropic-advent-card">
			<h2><?php esc_html_e( 'On a page of your store', 'spinacz-advent-calendar-daily-deals' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Shortcode', 'spinacz-advent-calendar-daily-deals' ); ?></th>
					<td><input type="text" readonly class="regular-text code" value="<?php echo esc_attr( $shortcode ); ?>"> <button type="button" class="button syntropic-advent-copy" data-copy="<?php echo esc_attr( $shortcode ); ?>"><?php esc_html_e( 'Copy', 'spinacz-advent-calendar-daily-deals' ); ?></button></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Link that opens it', 'spinacz-advent-calendar-daily-deals' ); ?></th>
					<td><input type="text" readonly class="regular-text code" value="<?php echo esc_attr( $link ); ?>"> <button type="button" class="button syntropic-advent-copy" data-copy="<?php echo esc_attr( $link ); ?>"><?php esc_html_e( 'Copy', 'spinacz-advent-calendar-daily-deals' ); ?></button></td>
				</tr>
			</table>
		</div>
		<?php
	}

	private function render_pro() {
		$url = Syntropic_Advent_Billing::upgrade_url();
		if ( null === $url ) {
			return;
		}
		?>
		<div class="syntropic-advent-card syntropic-advent-pro">
			<h2><?php esc_html_e( 'Pro', 'spinacz-advent-calendar-daily-deals' ); ?></h2>
			<ul>
				<li><?php esc_html_e( 'A product of the day with Add to cart, and its code taking only that product off', 'spinacz-advent-calendar-daily-deals' ); ?></li>
				<li><?php esc_html_e( 'Your own look: colors, fonts, lights and snow, windows, button', 'spinacz-advent-calendar-daily-deals' ); ?></li>
				<li><?php esc_html_e( 'A minimum order for the codes', 'spinacz-advent-calendar-daily-deals' ); ?></li>
				<li><?php esc_html_e( 'Opens and orders for every day', 'spinacz-advent-calendar-daily-deals' ); ?></li>
			</ul>
			<p><a class="button button-primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Get Pro', 'spinacz-advent-calendar-daily-deals' ); ?></a></p>
		</div>
		<?php
	}

	/** "Mon, December 1" (with the weekday) or "December 1, 2026", in the site's language. */
	public static function date_label( $date, $short = false ) {
		$timestamp = Syntropic_Advent_Calendar::start_of( $date );
		/* translators: date format of a calendar day in the days table, see https://www.php.net/manual/datetime.format.php */
		$format = $short ? __( 'D, F j', 'spinacz-advent-calendar-daily-deals' ) : get_option( 'date_format' );
		return wp_date( $format, $timestamp );
	}
}
