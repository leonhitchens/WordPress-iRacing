<?php
/**
 * Garage61 API client.
 *
 * Authenticates with a Personal Access Token via:
 *   Authorization: Bearer <token>
 *
 * The API is account-scoped: the token determines whose data is returned.
 * Correct endpoints: /me/accounts, /me/statistics, /cars, /tracks, /laps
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
		$cache_key = 'iracing_stats_dashboard_v2_' . md5( $this->driver_id . $this->api_key );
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

		// Cars and tracks — treat failures as empty.
		$cars_raw  = $this->request( '/cars' );
		$car_map   = is_wp_error( $cars_raw ) ? array() : $this->build_id_name_map( $cars_raw );

		$tracks_raw = $this->request( '/tracks' );
		$track_map  = is_wp_error( $tracks_raw ) ? array() : $this->build_id_name_map( $tracks_raw );

		// Laps endpoint for recent races — treat failures as empty.
		$laps_raw = $this->request( '/laps', array(
			'driver'      => 'me',
			'sessionType' => 6,
			'limit'       => 10,
		) );
		$laps_raw = is_wp_error( $laps_raw ) ? array() : $laps_raw;

		$data = array(
			'profile'           => $this->normalize_profile( $accounts ),
			'career'            => $this->normalize_career( $statistics ),
			'top_tracks'        => $this->normalize_top_tracks( $statistics, $track_map, 5 ),
			'clean_tracks'      => $this->normalize_clean_tracks( $statistics, $track_map, 5 ),
			'recent_tracks'     => $this->normalize_recent_tracks( $statistics, $track_map, 6 ),
			'recent_cars'       => $this->normalize_recent_cars( $statistics, $car_map, 6 ),
			'fastest_by_track'  => $this->normalize_fastest_laps_by_track( $statistics, $track_map, $car_map, 5 ),
			'fastest_by_car'    => $this->normalize_fastest_laps_by_car( $statistics, $car_map, $track_map, 5 ),
			'current_season'    => array(),
			'recent_races'      => $this->normalize_laps( $laps_raw, $car_map, $track_map ),
			'irating_history'   => $this->subsample_history( $this->filter_history_months( $this->deduplicate_history_by_date( $this->normalize_irating_history( $accounts ) ), 3 ), 150 ),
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
	 * Build an [id => name] map from an API response containing an items[] array.
	 *
	 * @param array $response API response with items[].
	 * @return array Int-keyed map of id => name.
	 */
	private function build_id_name_map( array $response ): array {
		$items = $response['items'] ?? array();
		$map   = array();
		foreach ( $items as $item ) {
			$id   = isset( $item['id'] ) ? (int) $item['id'] : null;
			$name = $item['name'] ?? null;
			if ( null !== $id && null !== $name ) {
				$map[ $id ] = $name;
			}
		}
		return $map;
	}

	/**
	 * Aggregate top tracks by time on track.
	 *
	 * @param array $stats     /me/statistics response.
	 * @param array $track_map [id => name] map from /tracks.
	 * @param int   $limit     Number of tracks to return.
	 * @return array Array of { track_name, time_on_track, laps }.
	 */
	private function normalize_top_tracks( array $stats, array $track_map, int $limit ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$grouped = array();
		foreach ( $rows as $row ) {
			$track_id = isset( $row['track'] ) ? (int) $row['track'] : null;
			if ( null === $track_id ) {
				continue;
			}
			if ( ! isset( $grouped[ $track_id ] ) ) {
				$grouped[ $track_id ] = array( 'time' => 0.0, 'laps' => 0 );
			}
			$grouped[ $track_id ]['time'] += (float) ( $row['timeOnTrack'] ?? $row['time_on_track'] ?? 0 );
			$grouped[ $track_id ]['laps'] += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
		}

		uasort( $grouped, function ( $a, $b ) {
			return $b['time'] <=> $a['time'];
		} );

		$out = array();
		foreach ( array_slice( $grouped, 0, $limit, true ) as $track_id => $agg ) {
			$out[] = array(
				'track_name'    => $track_map[ $track_id ] ?? ( 'Track #' . $track_id ),
				'time_on_track' => $this->format_seconds( $agg['time'] ),
				'laps'          => $agg['laps'],
			);
		}

		return $out;
	}

	/**
	 * Aggregate cleanest tracks by clean lap percentage.
	 *
	 * @param array $stats     /me/statistics response.
	 * @param array $track_map [id => name] map from /tracks.
	 * @param int   $limit     Number of tracks to return.
	 * @return array Array of { track_name, clean_pct, laps }.
	 */
	private function normalize_clean_tracks( array $stats, array $track_map, int $limit ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$grouped = array();
		foreach ( $rows as $row ) {
			$track_id = isset( $row['track'] ) ? (int) $row['track'] : null;
			if ( null === $track_id ) {
				continue;
			}
			if ( ! isset( $grouped[ $track_id ] ) ) {
				$grouped[ $track_id ] = array( 'laps' => 0, 'clean' => 0 );
			}
			$grouped[ $track_id ]['laps']  += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
			$grouped[ $track_id ]['clean'] += (int) ( $row['cleanLapsDriven'] ?? $row['clean_laps_driven'] ?? 0 );
		}

		// Filter to tracks with at least 10 laps.
		$grouped = array_filter( $grouped, function ( $agg ) {
			return $agg['laps'] >= 10;
		} );

		uasort( $grouped, function ( $a, $b ) {
			$ratio_a = $a['laps'] > 0 ? $a['clean'] / $a['laps'] : 0;
			$ratio_b = $b['laps'] > 0 ? $b['clean'] / $b['laps'] : 0;
			return $ratio_b <=> $ratio_a;
		} );

		$out = array();
		foreach ( array_slice( $grouped, 0, $limit, true ) as $track_id => $agg ) {
			$pct   = $agg['laps'] > 0 ? ( $agg['clean'] / $agg['laps'] ) * 100 : 0;
			$out[] = array(
				'track_name' => $track_map[ $track_id ] ?? ( 'Track #' . $track_id ),
				'clean_pct'  => number_format( $pct, 1 ) . '%',
				'laps'       => $agg['laps'],
			);
		}

		return $out;
	}

	/**
	 * Aggregate most recently used cars.
	 *
	 * @param array $stats   /me/statistics response.
	 * @param array $car_map [id => name] map from /cars.
	 * @param int   $limit   Number of cars to return.
	 * @return array Array of { car_name, last_used, laps }.
	 */
	private function normalize_recent_cars( array $stats, array $car_map, int $limit ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$grouped = array();
		foreach ( $rows as $row ) {
			$car_id = isset( $row['car'] ) ? (int) $row['car'] : null;
			if ( null === $car_id ) {
				continue;
			}
			$day = $row['day'] ?? $row['date'] ?? '';
			if ( ! isset( $grouped[ $car_id ] ) ) {
				$grouped[ $car_id ] = array( 'last_used' => '', 'laps' => 0 );
			}
			// Track the latest date via string comparison (ISO dates sort lexicographically).
			if ( $day > $grouped[ $car_id ]['last_used'] ) {
				$grouped[ $car_id ]['last_used'] = $day;
			}
			$grouped[ $car_id ]['laps'] += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
		}

		uasort( $grouped, function ( $a, $b ) {
			return strcmp( $b['last_used'], $a['last_used'] );
		} );

		$out = array();
		foreach ( array_slice( $grouped, 0, $limit, true ) as $car_id => $agg ) {
			$out[] = array(
				'car_name'  => $car_map[ $car_id ] ?? ( 'Car #' . $car_id ),
				'last_used' => $agg['last_used'],
				'laps'      => $agg['laps'],
			);
		}

		return $out;
	}

	/**
	 * Aggregate career stats from /me/statistics response.
	 *
	 * Response shape: { drivingStatistics: [{ lapsDriven, events, timeOnTrack, ... }] }
	 */
	private function normalize_career( array $stats ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$total_laps      = 0;
		$total_events    = 0;
		$total_time      = 0.0;
		$total_incidents = 0;
		$total_wins      = 0;
		$total_top5      = 0;
		$has_incidents   = false;
		$has_wins        = false;
		$has_top5        = false;

		foreach ( $rows as $row ) {
			$total_laps   += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
			$total_events += (int) ( $row['events'] ?? $row['races'] ?? 0 );
			$total_time   += (float) ( $row['timeOnTrack'] ?? $row['time_on_track'] ?? 0 );

			$inc = $row['incidents'] ?? $row['incidentPoints'] ?? $row['incident_count'] ?? null;
			if ( null !== $inc ) {
				$has_incidents = true;
				$total_incidents += (int) $inc;
			}

			$wins = $row['wins'] ?? $row['victories'] ?? null;
			if ( null !== $wins ) {
				$has_wins = true;
				$total_wins += (int) $wins;
			}

			$top5 = $row['top5'] ?? $row['topFive'] ?? $row['top_5'] ?? null;
			if ( null !== $top5 ) {
				$has_top5 = true;
				$total_top5 += (int) $top5;
			}
		}

		$out = array(
			'starts'        => $total_events,
			'laps'          => $total_laps,
			'time_on_track' => $this->format_seconds( $total_time ),
		);

		if ( $has_wins ) {
			$out['wins']    = $total_wins;
			$out['win_pct'] = $total_events > 0
				? number_format( ( $total_wins / $total_events ) * 100, 1 ) . '%'
				: '0.0%';
		}

		if ( $has_top5 ) {
			$out['top5'] = $total_top5;
		}

		if ( $has_incidents ) {
			$out['incidents']     = $total_incidents;
			$out['inc_per_race']  = $total_events > 0
				? number_format( $total_incidents / $total_events, 2 )
				: '0.00';
		}

		return $out;
	}

	/**
	 * Most recently driven tracks.
	 *
	 * @param array $stats     /me/statistics response.
	 * @param array $track_map [id => name] map from /tracks.
	 * @param int   $limit     Number of tracks to return.
	 * @return array Array of { track_name, last_driven, laps }.
	 */
	private function normalize_recent_tracks( array $stats, array $track_map, int $limit ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$grouped = array();
		foreach ( $rows as $row ) {
			$track_id = isset( $row['track'] ) ? (int) $row['track'] : null;
			if ( null === $track_id ) {
				continue;
			}
			$day = $row['day'] ?? $row['date'] ?? '';
			if ( ! isset( $grouped[ $track_id ] ) ) {
				$grouped[ $track_id ] = array( 'last_driven' => '', 'laps' => 0 );
			}
			if ( $day > $grouped[ $track_id ]['last_driven'] ) {
				$grouped[ $track_id ]['last_driven'] = $day;
			}
			$grouped[ $track_id ]['laps'] += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
		}

		uasort( $grouped, function ( $a, $b ) {
			return strcmp( $b['last_driven'], $a['last_driven'] );
		} );

		$out = array();
		foreach ( array_slice( $grouped, 0, $limit, true ) as $track_id => $agg ) {
			$out[] = array(
				'track_name'  => $track_map[ $track_id ] ?? ( 'Track #' . $track_id ),
				'last_driven' => $agg['last_driven'],
				'laps'        => $agg['laps'],
			);
		}

		return $out;
	}

	/**
	 * Personal best lap times per track.
	 *
	 * Reads bestLapTime / fastestLap (and variants) from each drivingStatistics row.
	 * Only tracks that have a valid best lap time are included.
	 *
	 * @param array $stats     /me/statistics response.
	 * @param array $track_map [id => name] map from /tracks.
	 * @param array $car_map   [id => name] map from /cars.
	 * @param int   $limit     Number of tracks to return.
	 * @return array Array of { track_name, best_lap, car_name }.
	 */
	private function normalize_fastest_laps_by_track( array $stats, array $track_map, array $car_map, int $limit ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$grouped = array();
		foreach ( $rows as $row ) {
			$track_id = isset( $row['track'] ) ? (int) $row['track'] : null;
			if ( null === $track_id ) {
				continue;
			}
			$best = $row['bestLapTime'] ?? $row['fastestLap'] ?? $row['fastest_lap'] ?? $row['bestLap'] ?? $row['best_lap_time'] ?? null;
			if ( null === $best || (float) $best <= 0 ) {
				continue;
			}
			$best   = (float) $best;
			$car_id = isset( $row['car'] ) ? (int) $row['car'] : null;

			if ( ! isset( $grouped[ $track_id ] ) || $best < $grouped[ $track_id ]['best_time'] ) {
				$grouped[ $track_id ] = array( 'best_time' => $best, 'car_id' => $car_id );
			}
		}

		if ( empty( $grouped ) ) {
			return array();
		}

		uasort( $grouped, function ( $a, $b ) {
			return $a['best_time'] <=> $b['best_time'];
		} );

		$out = array();
		foreach ( array_slice( $grouped, 0, $limit, true ) as $track_id => $agg ) {
			$out[] = array(
				'track_name' => $track_map[ $track_id ] ?? ( 'Track #' . $track_id ),
				'best_lap'   => $this->format_lap_time( $agg['best_time'] ),
				'car_name'   => $agg['car_id'] ? ( $car_map[ $agg['car_id'] ] ?? ( 'Car #' . $agg['car_id'] ) ) : '—',
			);
		}

		return $out;
	}

	/**
	 * Personal best lap times per car (the driver's fastest lap in that car across all tracks).
	 *
	 * @param array $stats    /me/statistics response.
	 * @param array $car_map  [id => name] map from /cars.
	 * @param array $track_map [id => name] map from /tracks.
	 * @param int   $limit    Number of cars to return.
	 * @return array Array of { car_name, best_lap, track_name }.
	 */
	private function normalize_fastest_laps_by_car( array $stats, array $car_map, array $track_map, int $limit ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$grouped = array();
		foreach ( $rows as $row ) {
			$car_id = isset( $row['car'] ) ? (int) $row['car'] : null;
			if ( null === $car_id ) {
				continue;
			}
			$best = $row['bestLapTime'] ?? $row['fastestLap'] ?? $row['fastest_lap'] ?? $row['bestLap'] ?? $row['best_lap_time'] ?? null;
			if ( null === $best || (float) $best <= 0 ) {
				continue;
			}
			$best     = (float) $best;
			$track_id = isset( $row['track'] ) ? (int) $row['track'] : null;

			if ( ! isset( $grouped[ $car_id ] ) || $best < $grouped[ $car_id ]['best_time'] ) {
				$grouped[ $car_id ] = array( 'best_time' => $best, 'track_id' => $track_id );
			}
		}

		if ( empty( $grouped ) ) {
			return array();
		}

		uasort( $grouped, function ( $a, $b ) {
			return $a['best_time'] <=> $b['best_time'];
		} );

		$out = array();
		foreach ( array_slice( $grouped, 0, $limit, true ) as $car_id => $agg ) {
			$out[] = array(
				'car_name'   => $car_map[ $car_id ] ?? ( 'Car #' . $car_id ),
				'best_lap'   => $this->format_lap_time( $agg['best_time'] ),
				'track_name' => $agg['track_id'] ? ( $track_map[ $agg['track_id'] ] ?? ( 'Track #' . $agg['track_id'] ) ) : '—',
			);
		}

		return $out;
	}

	/**
	 * Format a lap time in seconds to M:SS.mmm display format.
	 *
	 * @param float $seconds Raw seconds value (e.g. 82.456).
	 * @return string E.g. "1:22.456".
	 */
	private function format_lap_time( float $seconds ): string {
		if ( $seconds <= 0 ) {
			return '—';
		}
		$minutes = (int) floor( $seconds / 60 );
		$secs    = $seconds - ( $minutes * 60 );
		return sprintf( '%d:%06.3f', $minutes, $secs );
	}

	/**
	 * Format a duration in seconds to a human-readable string.
	 *
	 * @param float $seconds Duration in seconds.
	 * @return string E.g. "0m", "42m", "3h 12m", "5d 14h".
	 */
	private function format_seconds( float $seconds ): string {
		$seconds = (int) round( $seconds );

		if ( $seconds <= 0 ) {
			return '0m';
		}

		if ( $seconds < 3600 ) {
			return ( (int) floor( $seconds / 60 ) ) . 'm';
		}

		if ( $seconds < 86400 ) {
			$h = (int) floor( $seconds / 3600 );
			$m = (int) floor( ( $seconds % 3600 ) / 60 );
			return $h . 'h ' . $m . 'm';
		}

		$d = (int) floor( $seconds / 86400 );
		$h = (int) floor( ( $seconds % 86400 ) / 3600 );
		return $d . 'd ' . $h . 'h';
	}

	/**
	 * Subsample a history array to at most $max evenly spaced points.
	 * Always includes the first and last points.
	 *
	 * @param array $history Array of data points.
	 * @param int   $max     Maximum number of points to return.
	 * @return array Subsampled array.
	 */
	/**
	 * Filter a history array to only include points within the last $months months.
	 * Always includes the earliest retained point so the chart has a clean start.
	 *
	 * @param array $history Array of { date, irating } points (ISO date strings).
	 * @param int   $months  Number of months to look back from today.
	 * @return array Filtered array.
	 */
	private function filter_history_months( array $history, int $months ): array {
		if ( empty( $history ) ) {
			return $history;
		}
		$cutoff = gmdate( 'Y-m-d', strtotime( "-{$months} months" ) );
		return array_values( array_filter( $history, function ( $point ) use ( $cutoff ) {
			$date = $point['date'] ?? '';
			return $date >= $cutoff;
		} ) );
	}

	/**
	 * Deduplicate history points so each calendar date appears at most once.
	 * When multiple points share a date, the last (most recent) value wins.
	 *
	 * @param array $history Array of { date, irating } points.
	 * @return array Deduplicated array, sorted ascending by date.
	 */
	private function deduplicate_history_by_date( array $history ): array {
		$by_date = array();
		foreach ( $history as $point ) {
			$date = substr( (string) ( $point['date'] ?? '' ), 0, 10 );
			if ( '' === $date ) {
				continue;
			}
			$by_date[ $date ] = $point;
		}
		ksort( $by_date );
		return array_values( $by_date );
	}

	private function subsample_history( array $history, int $max ): array {
		$count = count( $history );
		if ( $count <= $max ) {
			return $history;
		}

		$out = array();
		for ( $i = 0; $i < $max; $i++ ) {
			$idx   = (int) round( $i * ( $count - 1 ) / ( $max - 1 ) );
			$out[] = $history[ $idx ];
		}

		return $out;
	}

	/**
	 * Extract iRating history points from /me/accounts response.
	 *
	 * Looks for the rating entry whose type indicates iRating, then maps
	 * its history array to { date, irating } pairs for the chart.
	 *
	 * Tries multiple key names for date and irating values to handle API variations.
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
				$raw = $point['date'] ?? $point['timestamp'] ?? $point['when'] ?? '';
				$ts  = false;

				if ( '' !== (string) $raw ) {
					if ( is_numeric( $raw ) ) {
						$int_val = (int) $raw;
						// Millisecond Unix timestamps are ~1.7×10¹²; second timestamps are ~1.7×10⁹.
						// Anything over 10¹⁰ (year 2286 in seconds) must be milliseconds.
						if ( $int_val > 10000000000 ) {
							$int_val = (int) round( $int_val / 1000 );
						}
						$ts = $int_val > 0 ? $int_val : false;
					} else {
						$str = (string) $raw;
						// Handle compact YYYYMMDD format that strtotime() misreads.
						if ( preg_match( '/^\d{8}$/', $str ) ) {
							$str = substr( $str, 0, 4 ) . '-' . substr( $str, 4, 2 ) . '-' . substr( $str, 6, 2 );
						}
						$ts = strtotime( $str );
					}
				}

				$out[] = array(
					'date'    => $ts ? gmdate( 'Y-m-d', $ts ) : (string) $raw,
					'irating' => (int) ( $point['rating'] ?? $point['value'] ?? $point['irating'] ?? 0 ),
				);
			}
			return $out;
		}

		return array();
	}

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

	private const LICENSE_NAME_MAP = array(
		'ROOKIE'             => 'R',
		'PRO'                => 'P',
		'WORLDCHAMPIONSHIP'  => 'WC',
		'WORLD_CHAMPIONSHIP' => 'WC',
	);

	/**
	 * Maps Garage61 API category keys to the display label shown in the badge.
	 * Only these 5 iRacing license tracks are surfaced; all others are skipped.
	 */
	private const IRACING_CATEGORY_LABELS = array(
		'oval'             => 'Oval',
		'road'             => 'Sports Car',
		'sportscar'        => 'Sports Car',
		'sports_car'       => 'Sports Car',
		'sportscarracing'  => 'Sports Car',
		'formula'          => 'Formula',
		'formulacar'       => 'Formula',
		'formula_car'      => 'Formula',
		'formulacarracing' => 'Formula',
		'dirtoval'         => 'Dirt Oval',
		'dirt_oval'        => 'Dirt Oval',
		'dirtroad'         => 'Dirt Road',
		'dirt_road'        => 'Dirt Road',
	);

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

		$irating         = null;
		$safety_rating   = null;
		$license_class   = null;
		$safety_ratings  = array();

		foreach ( $account['ratings'] ?? array() as $rating ) {
			$type = strtolower( $rating['type'] ?? '' );

			if ( false !== strpos( $type, 'irating' ) || 'ir' === $type ) {
				$irating = $rating['rating'] ?? null;
			} elseif (
				false !== strpos( $type, 'safety' ) ||
				false !== strpos( $type, 'sr' ) ||
				false !== strpos( $type, 'license' )
			) {
				$display      = $rating['ratingDisplayAs'] ?? $rating['ratingDisplay'] ?? $rating['displayAs'] ?? '';
				$category_raw = $rating['category'] ?? $rating['licenseCategory'] ?? $rating['licenseClass'] ?? null;

				// Resolve the iRacing category label (Oval, Sports Car, Formula, Dirt Oval, Dirt Road).
				// Normalise to a lowercase slug, then look up in the map.
				// Fall back to scanning the type field (e.g. "oval_safety_rating" → "oval").
				$cat_key = strtolower( str_replace( [ ' ', '-' ], '_', (string) ( $category_raw ?? '' ) ) );
				$cat_key = str_replace( '_', '', $cat_key ); // strip underscores for looser matching
				if ( '' === $cat_key ) {
					foreach ( array_keys( self::IRACING_CATEGORY_LABELS ) as $k ) {
						if ( false !== strpos( $type, $k ) ) {
							$cat_key = $k;
							break;
						}
					}
				}
				$category_label = self::IRACING_CATEGORY_LABELS[ $cat_key ] ?? null;

				// Skip ratings for unrecognised categories (e.g. iRacing internal test tracks).
				if ( null === $category_label ) {
					continue;
				}

				// Parse display strings like "A 3.45", "Rookie 4.2", "WC 4.99".
				if ( preg_match( '/^([A-Za-z]+)\s*([\d.]+)/', $display, $m ) ) {
					$raw = strtoupper( $m[1] );
					$cat = self::LICENSE_NAME_MAP[ $raw ] ?? ( strlen( $raw ) <= 2 ? $raw : substr( $raw, 0, 1 ) );
					$sr  = $m[2];
				} elseif ( null !== $category_raw && '' !== (string) $category_raw ) {
					$raw = strtoupper( (string) $category_raw );
					$cat = self::LICENSE_NAME_MAP[ $raw ] ?? ( strlen( $raw ) <= 2 ? $raw : substr( $raw, 0, 1 ) );
					$sr  = $display;
				} else {
					$cat = null;
					$sr  = $display;
				}

				// Skip duplicate category labels — only keep the first entry per category.
				$already_seen = false;
				foreach ( $safety_ratings as $existing ) {
					if ( $existing['category'] === $category_label ) {
						$already_seen = true;
						break;
					}
				}
				if ( $already_seen ) {
					continue;
				}

				$safety_ratings[] = array(
					'class'    => $cat ?? 'R',
					'rating'   => $sr,
					'category' => $category_label,
				);

				// First safety rating found becomes the primary (backward compat).
				if ( null === $safety_rating ) {
					$license_class = $cat;
					$safety_rating = $sr;
				}
			}
		}

		return array(
			'display_name'   => $account['name'] ?? '',
			'irating'        => $irating,
			'safety_rating'  => $safety_rating,
			'license_class'  => $license_class ?? 'R',
			'safety_ratings' => $safety_ratings,
		);
	}

	/**
	 * Normalize /laps response items into the format the dashboard table expects.
	 *
	 * Fields mapped with multiple candidate key names to handle API variations.
	 *
	 * @param array $laps     Raw API response.
	 * @param array $car_map  [id => name] for resolving car IDs.
	 * @param array $track_map [id => name] for resolving track IDs (if track is an ID).
	 * @return array
	 */
	private function normalize_laps( array $laps, array $car_map = array(), array $track_map = array() ): array {
		$items = $laps['items'] ?? ( isset( $laps[0] ) ? $laps : array() );
		if ( ! is_array( $items ) ) {
			return array();
		}

		$out = array();
		foreach ( array_slice( $items, 0, 10 ) as $lap ) {
			// Track may come as a name string or a numeric ID.
			$track_raw  = $lap['track'] ?? $lap['track_name'] ?? $lap['trackName'] ?? '';
			$track_name = is_numeric( $track_raw ) && isset( $track_map[ (int) $track_raw ] )
				? $track_map[ (int) $track_raw ]
				: (string) $track_raw;

			// Car may come as a name string or numeric ID.
			$car_raw  = $lap['car'] ?? $lap['car_id'] ?? $lap['carId'] ?? null;
			$car_name = null;
			if ( null !== $car_raw ) {
				$car_name = is_numeric( $car_raw ) && isset( $car_map[ (int) $car_raw ] )
					? $car_map[ (int) $car_raw ]
					: ( $lap['car_name'] ?? $lap['carName'] ?? ( is_numeric( $car_raw ) ? ( 'Car #' . $car_raw ) : (string) $car_raw ) );
			}

			// Incidents.
			$inc_raw   = $lap['incidents'] ?? $lap['incidentPoints'] ?? $lap['incident_count'] ?? null;
			$incidents = null !== $inc_raw ? (int) $inc_raw : null;

			$entry = array(
				'date'            => $lap['date'] ?? $lap['day'] ?? $lap['timestamp'] ?? '',
				'series_name'     => $lap['series'] ?? $lap['series_name'] ?? $lap['sessionName'] ?? '',
				'track_name'      => $track_name,
				'start_position'  => $lap['start_position'] ?? $lap['startPosition'] ?? '',
				'finish_position' => $lap['finish_position'] ?? $lap['finishPosition'] ?? '',
				'irating_change'  => (int) ( $lap['irating_change'] ?? $lap['ratingChange'] ?? $lap['rating_change'] ?? 0 ),
			);

			if ( null !== $car_name ) {
				$entry['car_name'] = $car_name;
			}
			if ( null !== $incidents ) {
				$entry['incidents'] = $incidents;
			}

			$out[] = $entry;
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
