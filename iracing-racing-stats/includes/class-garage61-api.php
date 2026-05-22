<?php
/**
 * Garage61 API client.
 *
 * Authenticates with a Personal Access Token via:
 *   Authorization: Bearer <token>
 *
 * The API is account-scoped: the token determines whose data is returned.
 * Correct endpoints: /me/accounts, /me/statistics, /laps
 *
 * All responses are cached using WordPress transients.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Garage61_API {

	const BASE_URL = 'https://garage61.net/api/v1';

	private string $api_key;
	private string $driver_id;
	private int    $cache_ttl;

	public function __construct( string $api_key, string $driver_id ) {
		$this->api_key   = $api_key;
		$this->driver_id = $driver_id;
		$this->cache_ttl = (int) get_option( 'iracing_cache_ttl', 60 ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Fetch all data needed for the dashboard in a single call.
	 * Returns a structured array or WP_Error.
	 */
	public function get_dashboard_data(): array|WP_Error {
		$cache_key = 'iracing_stats_dashboard_' . md5( $this->driver_id . $this->api_key );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		// Single call with ratingHistory=true covers both profile and iRating chart.
		$accounts = $this->request( '/me/accounts', array( 'ratingHistory' => 'true' ) );
		if ( is_wp_error( $accounts ) ) {
			return $accounts;
		}

		$statistics = $this->request( '/me/statistics' );
		if ( is_wp_error( $statistics ) ) {
			return $statistics;
		}

		// Laps endpoint for recent races — treat failures as empty.
		$laps_raw = $this->request( '/laps', array(
			'driver'      => 'me',
			'sessionType' => 6,
			'limit'       => 10,
		) );
		$laps_raw = is_wp_error( $laps_raw ) ? array() : $laps_raw;

		$data = array(
			'profile'         => $this->normalize_profile( $accounts ),
			'career'          => $this->normalize_career( $statistics ),
			'current_season'  => array(),
			'recent_races'    => $this->normalize_laps( $laps_raw ),
			'irating_history' => $this->normalize_irating_history( $accounts ),
		);

		set_transient( $cache_key, $data, $this->cache_ttl );

		return $data;
	}

	/**
	 * Driver profile: name, iRating, safety rating, license class.
	 */
	public function get_driver_profile(): array|WP_Error {
		$accounts = $this->request( '/me/accounts', array( 'ratingHistory' => 'false' ) );
		if ( is_wp_error( $accounts ) ) {
			return $accounts;
		}
		return $this->normalize_profile( $accounts );
	}

	/**
	 * Career stats: aggregated laps and event counts from /me/statistics.
	 */
	public function get_career_stats(): array|WP_Error {
		$stats = $this->request( '/me/statistics' );
		if ( is_wp_error( $stats ) ) {
			return $stats;
		}
		return $this->normalize_career( $stats );
	}

	/**
	 * Current active season — not available directly; returns empty array.
	 */
	public function get_current_season(): array|WP_Error {
		return array();
	}

	/**
	 * Recent race results via the /laps endpoint (sessionType=6 = race).
	 */
	public function get_recent_races( int $limit = 10 ): array|WP_Error {
		$laps = $this->request( '/laps', array(
			'driver'      => 'me',
			'sessionType' => 6,
			'limit'       => $limit,
		) );
		if ( is_wp_error( $laps ) ) {
			return $laps;
		}
		return $this->normalize_laps( $laps );
	}

	/**
	 * iRating history for chart.
	 */
	public function get_irating_history(): array|WP_Error {
		$accounts = $this->request( '/me/accounts', array( 'ratingHistory' => 'true' ) );
		if ( is_wp_error( $accounts ) ) {
			return $accounts;
		}
		return $this->normalize_irating_history( $accounts );
	}

	/**
	 * Clear all cached data for this driver.
	 */
	public function clear_cache(): void {
		delete_transient( 'iracing_stats_dashboard_' . md5( $this->driver_id . $this->api_key ) );
	}

	// ── Private normalization helpers ─────────────────────────────────────────

	/**
	 * Find the iRacing account entry in /me/accounts response.
	 * Falls back to first item if no iRacing-specific entry is found.
	 */
	private function find_iracing_account( array $accounts ): array {
		$items = $accounts['items'] ?? array();
		foreach ( $items as $item ) {
			if ( 'iracing' === strtolower( $item['platform'] ?? '' ) ) {
				return $item;
			}
		}
		return $items[0] ?? array();
	}

	/**
	 * Build a normalized profile array from /me/accounts response.
	 *
	 * Response shape (from garage61 TypeScript SDK types):
	 *   accounts.items[].name               — driver display name
	 *   accounts.items[].ratings[].type     — "irating", "safety_rating", etc.
	 *   accounts.items[].ratings[].rating   — numeric value
	 *   accounts.items[].ratings[].ratingDisplayAs — e.g. "A 3.45"
	 */
	private function normalize_profile( array $accounts ): array {
		$account = $this->find_iracing_account( $accounts );

		$irating       = null;
		$safety_rating = null;
		$license_class = null;

		foreach ( $account['ratings'] ?? array() as $rating ) {
			$type = strtolower( $rating['type'] ?? '' );

			if ( false !== strpos( $type, 'irating' ) || 'ir' === $type ) {
				$irating = $rating['rating'] ?? null;
			} elseif ( false !== strpos( $type, 'safety' ) || false !== strpos( $type, 'sr' ) ) {
				$display = $rating['ratingDisplayAs'] ?? '';
				// "ratingDisplayAs" format is typically "A 3.45"
				if ( preg_match( '/^([A-Z]+)\s*([\d.]+)/', $display, $m ) ) {
					$license_class = $m[1];
					$safety_rating = $m[2];
				} else {
					$safety_rating = $display;
					$license_class = $rating['category'] ?? null;
				}
			}
		}

		return array(
			'display_name'  => $account['name'] ?? '',
			'irating'       => $irating,
			'safety_rating' => $safety_rating,
			'license_class' => $license_class ?? 'R',
		);
	}

	/**
	 * Extract iRating history points from /me/accounts response.
	 *
	 * Looks for the rating entry whose type indicates iRating, then maps
	 * its history array to { date, irating } pairs for the chart.
	 */
	private function normalize_irating_history( array $accounts ): array {
		$account = $this->find_iracing_account( $accounts );

		foreach ( $account['ratings'] ?? array() as $rating ) {
			$type = strtolower( $rating['type'] ?? '' );
			if ( false === strpos( $type, 'irating' ) && 'ir' !== $type ) {
				continue;
			}

			$out = array();
			foreach ( $rating['history'] ?? array() as $point ) {
				$out[] = array(
					'date'    => $point['date'] ?? $point['timestamp'] ?? $point['when'] ?? '',
					'irating' => (int) ( $point['rating'] ?? $point['value'] ?? $point['irating'] ?? 0 ),
				);
			}
			return $out;
		}

		return array();
	}

	/**
	 * Aggregate career stats from /me/statistics response.
	 *
	 * Response shape: { drivingStatistics: [{ lapsDriven, events, timeOnTrack, ... }] }
	 * Win/top5 data is not exposed by this endpoint.
	 */
	private function normalize_career( array $stats ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$total_laps   = 0;
		$total_events = 0;

		foreach ( $rows as $row ) {
			$total_laps   += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
			$total_events += (int) ( $row['events'] ?? $row['races'] ?? 0 );
		}

		return array(
			'starts' => $total_events,
			'laps'   => $total_laps,
		);
	}

	/**
	 * Normalize /laps response items into the format the dashboard table expects.
	 *
	 * Fields mapped with multiple candidate key names to handle API variations.
	 */
	private function normalize_laps( array $laps ): array {
		$items = $laps['items'] ?? ( isset( $laps[0] ) ? $laps : array() );
		if ( ! is_array( $items ) ) {
			return array();
		}

		$out = array();
		foreach ( array_slice( $items, 0, 10 ) as $lap ) {
			$out[] = array(
				'date'            => $lap['date'] ?? $lap['day'] ?? $lap['timestamp'] ?? '',
				'series_name'     => $lap['series'] ?? $lap['series_name'] ?? $lap['sessionName'] ?? '',
				'track_name'      => $lap['track'] ?? $lap['track_name'] ?? $lap['trackName'] ?? '',
				'start_position'  => $lap['start_position'] ?? $lap['startPosition'] ?? '',
				'finish_position' => $lap['finish_position'] ?? $lap['finishPosition'] ?? '',
				'irating_change'  => (int) ( $lap['irating_change'] ?? $lap['ratingChange'] ?? $lap['rating_change'] ?? 0 ),
			);
		}

		return $out;
	}

	/**
	 * Make an authenticated GET request to the Garage61 API.
	 *
	 * Auth: Personal Access Token sent as Authorization: Bearer <token>
	 * Ref: https://garage61.net/developer/authentication
	 */
	private function request( string $endpoint, array $params = array() ): array|WP_Error {
		$url = self::BASE_URL . $endpoint;

		if ( ! empty( $params ) ) {
			$url = add_query_arg( $params, $url );
		}

		$response = wp_remote_get(
			$url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Accept'        => 'application/json',
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( 401 === $code ) {
			return new WP_Error( 'garage61_unauthorized', 'Invalid Garage61 API key. Check Settings → iRacing Stats.' );
		}

		if ( 404 === $code ) {
			return new WP_Error( 'garage61_not_found', 'Garage61 endpoint not found (HTTP 404). Please check the plugin is up to date.' );
		}

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'garage61_api_error', "Garage61 API returned HTTP {$code}." );
		}

		$data = json_decode( $body, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return new WP_Error( 'garage61_json_error', 'Could not parse Garage61 API response.' );
		}

		return $data;
	}
}
