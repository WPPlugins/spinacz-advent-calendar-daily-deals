<?php

defined( 'ABSPATH' ) || exit;

/**
 * The widget's two public routes (docs/contract.md). Neither needs a login: the state says only
 * what any shopper may see, and a code comes only from opening today's window, or a past one the
 * same visitor opened on its day.
 */
final class Syntropic_Advent_Rest {
	const NAMESPACE_V1 = 'spinacz-advent-calendar-daily-deals/v1';
	const VISITOR      = '/^[a-z0-9]{20}$/';

	/** @var Syntropic_Advent_Store */
	private $store;

	/** @var callable(): int */
	private $clock;

	public function __construct( Syntropic_Advent_Store $store, $clock = 'time' ) {
		$this->store = $store;
		$this->clock = $clock;
	}

	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/state',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'state' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'visitor' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/open',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'open' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function state( WP_REST_Request $request ) {
		$now      = (int) call_user_func( $this->clock );
		$calendar = $this->store->calendar();
		$visitor  = (string) $request->get_param( 'visitor' );
		$today    = Syntropic_Advent_Calendar::today( $now );
		$opened   = Syntropic_Advent_Calendar::RUNNING === $calendar->phase( $today ) && preg_match( self::VISITOR, $visitor )
			? $this->store->opened_days( $visitor, $calendar->settings['starts_on'], $today )
			: array();
		return $this->answer( Syntropic_Advent_Offer::state( $calendar, $this->store->theme(), $now, $opened ) );
	}

	public function open( WP_REST_Request $request ) {
		$body    = $request->get_json_params();
		$visitor = is_array( $body ) && isset( $body['visitor'] ) ? (string) $body['visitor'] : '';
		$wanted  = is_array( $body ) && ! empty( $body['date'] ) ? (string) $body['date'] : '';
		if ( ! preg_match( self::VISITOR, $visitor ) || ( '' !== $wanted && ! Syntropic_Advent_Calendar::valid_date( $wanted ) ) ) {
			return $this->error( 400, 'invalid_request', __( 'The request is incomplete.', 'spinacz-advent-calendar-daily-deals' ) );
		}
		$now      = (int) call_user_func( $this->clock );
		$today    = Syntropic_Advent_Calendar::today( $now );
		$calendar = $this->store->calendar();
		$wanted   = '' === $wanted ? $today : $wanted;
		if ( Syntropic_Advent_Calendar::RUNNING !== $calendar->phase( $today ) || ! $calendar->holds( $wanted ) || $wanted > $today ) {
			return $this->error( 404, 'not_open', __( 'This window is not open.', 'spinacz-advent-calendar-daily-deals' ) );
		}
		// A past window only for the visitor who opened it on its day, to look at again.
		if ( $wanted < $today && ! in_array( $wanted, $this->store->opened_days( $visitor, $wanted, $wanted ), true ) ) {
			return $this->error( 404, 'not_open', __( 'This window is not open.', 'spinacz-advent-calendar-daily-deals' ) );
		}
		if ( $wanted === $today ) {
			$this->store->record_open( $today, $visitor, $now );
		}
		return $this->answer( Syntropic_Advent_Offer::offer( $calendar, $wanted, $wanted < $today ) );
	}

	private function answer( array $data ) {
		$response = new WP_REST_Response( $data, 200 );
		// The state depends on the visitor and the time; no page or proxy cache may keep it.
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		return $response;
	}

	private function error( $status, $code, $message ) {
		$response = new WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		return $response;
	}
}
