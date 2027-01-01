<?php
/**
 * Garage61 API client.
 *
 * Authenticates with a Personal Access Token via:
 *   Authorization: Bearer <token>
 *
 * Responses are cached in WordPress transients. A longer-lived "last good"
 * copy is kept so the public page can still render if Garage61 is down.
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Racing Stats For IRacing API.
 */
class Racing_Stats_For_IRacing_API {

	const BASE_URL        = 'https://garage61.net/api/v1';
	const CACHE_VERSION   = 'v3';
	const LOOKUP_TTL      = DAY_IN_SECONDS;
	const STALE_TTL       = WEEK_IN_SECONDS;
	const REQUEST_TIMEOUT = 8;
	const LOCK_TTL        = 30;

	/**
	 * API key.
	 *
	 * @var string
	 */
	private string $api_key;
	/**
	 * Driver ID.
	 *
	 * @var string
	 */
	private string $driver_id;
	/**
	 * Cache TTL.
	 *
	 * @var int
	 */
	private int $cache_ttl;

	/**
	 * Construct.
	 *
	 * @param string $api_key Parameter.
	 * @param string $driver_id Parameter.
	 */
	public function __construct( string $api_key, string $driver_id ) {
		$this->api_key   = $api_key;
		$this->driver_id = $driver_id;
		$minutes         = Racing_Stats_For_IRacing_Options::get_cache_ttl();
		$this->cache_ttl = $minutes * MINUTE_IN_SECONDS;
	}

	/**
	 * Dashboard payload. Never throws; returns WP_Error only when nothing can be shown.
	 *
	 * @param bool $allow_fetch Whether a cache miss may call Garage61.
	 * @return array|WP_Error
	 */
	public function get_dashboard_data( bool $allow_fetch = true ): array|WP_Error {
		if ( Racing_Stats_For_IRacing_Fixtures::enabled() ) {
			return Racing_Stats_For_IRacing_Fixtures::dashboard();
		}

		$fresh = get_transient( $this->fresh_key() );
		if ( is_array( $fresh ) ) {
			$fresh['stale'] = false;
			return $fresh;
		}

		$stale = get_transient( $this->stale_key() );
		if ( ! $allow_fetch ) {
			if ( is_array( $stale ) ) {
				$stale['stale'] = true;
				return $stale;
			}
			return new WP_Error( 'racing_stats_for_iracing_cache_miss', 'No cached racing stats yet.' );
		}

		if ( get_transient( $this->lock_key() ) ) {
			if ( is_array( $stale ) ) {
				$stale['stale'] = true;
				return $stale;
			}
		}

		set_transient( $this->lock_key(), 1, self::LOCK_TTL );
		$built = $this->build_dashboard_data();
		delete_transient( $this->lock_key() );

		if ( is_wp_error( $built ) ) {
			if ( is_array( $stale ) ) {
				$stale['stale'] = true;
				$stale['error'] = $built->get_error_message();
				return $stale;
			}
			return $built;
		}

		$built['updated_at'] = time();
		$built['stale']      = false;
		set_transient( $this->fresh_key(), $built, $this->cache_ttl );
		set_transient( $this->stale_key(), $built, self::STALE_TTL );

		return $built;
	}

	/**
	 * Cached payload only. Used so the front end can skip remote calls.
	 *
	 * @return array|null
	 */
	public function get_cached_dashboard(): ?array {
		if ( Racing_Stats_For_IRacing_Fixtures::enabled() ) {
			return Racing_Stats_For_IRacing_Fixtures::dashboard();
		}
		$fresh = get_transient( $this->fresh_key() );
		if ( is_array( $fresh ) ) {
			$fresh['stale'] = false;
			return $fresh;
		}
		$stale = get_transient( $this->stale_key() );
		if ( is_array( $stale ) ) {
			$stale['stale'] = true;
			return $stale;
		}
		return null;
	}

	/**
	 * Get driver profile.
	 *
	 * @return array|WP_Error Result.
	 */
	public function get_driver_profile(): array|WP_Error {
		$accounts = $this->request( '/me/accounts', array( 'ratingHistory' => 'false' ) );
		if ( is_wp_error( $accounts ) ) {
			return $accounts;
		}
		return $this->normalize_profile( $accounts );
	}

	/**
	 * Get career stats.
	 *
	 * @return array|WP_Error Result.
	 */
	public function get_career_stats(): array|WP_Error {
		$stats = $this->request( '/me/statistics' );
		if ( is_wp_error( $stats ) ) {
			return $stats;
		}
		return $this->normalize_career( $stats );
	}

	/**
	 * Get current season.
	 *
	 * @return array|WP_Error Result.
	 */
	public function get_current_season(): array|WP_Error {
		return array();
	}

	/**
	 * Get recent races.
	 *
	 * @param int $limit Parameter.
	 * @return array|WP_Error Result.
	 */
	public function get_recent_races( int $limit = 10 ): array|WP_Error {
		$events = $this->request(
			'/events',
			array(
				'platform' => 'iracing',
				'limit'    => max( $limit, 20 ),
			)
		);
		if ( is_wp_error( $events ) ) {
			return $events;
		}
		return $this->normalize_events( $events, $limit );
	}

	/**
	 * Get irating history.
	 *
	 * @return array|WP_Error Result.
	 */
	public function get_irating_history(): array|WP_Error {
		$accounts = $this->request( '/me/accounts', array( 'ratingHistory' => 'true' ) );
		if ( is_wp_error( $accounts ) ) {
			return $accounts;
		}
		return $this->normalize_rating_history( $accounts, 'irating' );
	}

	/**
	 * Clear cache.
	 */
	public function clear_cache(): void {
		delete_transient( $this->fresh_key() );
		delete_transient( $this->stale_key() );
		delete_transient( $this->lock_key() );
		delete_transient( 'racing_stats_for_iracing_dashboard_' . md5( $this->driver_id . $this->api_key ) );
		delete_transient( 'racing_stats_for_iracing_dashboard_v2_' . md5( $this->driver_id . $this->api_key ) );
	}

	/**
	 * Build dashboard data.
	 *
	 * @return array|WP_Error Result.
	 */
	private function build_dashboard_data(): array|WP_Error {
		$accounts = $this->request( '/me/accounts', array( 'ratingHistory' => 'true' ) );
		if ( is_wp_error( $accounts ) ) {
			return $accounts;
		}

		$statistics = $this->request( '/me/statistics' );
		if ( is_wp_error( $statistics ) ) {
			return $statistics;
		}

		$car_map   = $this->cached_lookup( 'cars' );
		$track_map = $this->cached_lookup( 'tracks' );

		$events_raw = $this->request(
			'/events',
			array(
				'platform' => 'iracing',
				'limit'    => 40,
			)
		);
		$events_raw = is_wp_error( $events_raw ) ? array() : $events_raw;

		$laps_raw = $this->request(
			'/laps',
			array(
				'drivers'      => 'me',
				'group'        => 'none',
				'limit'        => 250,
				'unclean'      => 'true',
				'sessionTypes' => 3,
			)
		);
		$laps_raw = is_wp_error( $laps_raw ) ? array() : $laps_raw;

		$irating_history = $this->subsample_history(
			$this->deduplicate_history_by_date( $this->normalize_rating_history( $accounts, 'irating' ) ),
			120
		);
		$sr_history      = $this->subsample_history(
			$this->deduplicate_history_by_date( $this->normalize_rating_history( $accounts, 'safety' ) ),
			120
		);

		$recent_races = $this->normalize_events( $events_raw, 10 );
		if ( empty( $recent_races ) ) {
			$recent_races = $this->normalize_laps_as_races( $laps_raw, $car_map, $track_map );
		}

		return array(
			'profile'          => $this->normalize_profile( $accounts ),
			'career'           => $this->normalize_career( $statistics ),
			'top_tracks'       => $this->normalize_top_tracks( $statistics, $track_map, 6 ),
			'clean_tracks'     => $this->normalize_clean_tracks( $statistics, $track_map, 6 ),
			'recent_tracks'    => $this->normalize_recent_tracks( $statistics, $track_map, 6 ),
			'recent_cars'      => $this->normalize_recent_cars( $statistics, $car_map, 6 ),
			'fastest_by_track' => $this->normalize_fastest_from_laps( $laps_raw, $track_map, $car_map, 'track', 6 ),
			'fastest_by_car'   => $this->normalize_fastest_from_laps( $laps_raw, $car_map, $track_map, 'car', 6 ),
			'track_breakdown'  => $this->normalize_breakdown( $statistics, $track_map, 'track', 6 ),
			'car_breakdown'    => $this->normalize_breakdown( $statistics, $car_map, 'car', 6 ),
			'series_breakdown' => $this->normalize_series_breakdown( $events_raw, 6 ),
			'activity_days'    => $this->normalize_activity_days( $statistics, 30 ),
			'current_season'   => array(),
			'recent_races'     => $recent_races,
			'irating_history'  => $irating_history,
			'sr_history'       => $sr_history,
		);
	}

	/**
	 * Cached lookup.
	 *
	 * @param string $kind Parameter.
	 * @return array Result.
	 */
	private function cached_lookup( string $kind ): array {
		$key    = 'racing_stats_for_iracing_lookup_' . $kind;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$raw = $this->request( '/' . $kind );
		$map = is_wp_error( $raw ) ? array() : $this->build_id_name_map( $raw );
		if ( ! empty( $map ) ) {
			set_transient( $key, $map, self::LOOKUP_TTL );
		}
		return $map;
	}

	/**
	 * Fresh key.
	 *
	 * @return string Result.
	 */
	private function fresh_key(): string {
		return 'racing_stats_for_iracing_dash_' . self::CACHE_VERSION . '_' . md5( $this->driver_id . '|' . $this->api_key );
	}

	/**
	 * Stale key.
	 *
	 * @return string Result.
	 */
	private function stale_key(): string {
		return 'racing_stats_for_iracing_stale_' . self::CACHE_VERSION . '_' . md5( $this->driver_id . '|' . $this->api_key );
	}

	/**
	 * Lock key.
	 *
	 * @return string Result.
	 */
	private function lock_key(): string {
		return 'racing_stats_for_iracing_lock_' . self::CACHE_VERSION . '_' . md5( $this->driver_id . '|' . $this->api_key );
	}

	/**
	 * Build id name map.
	 *
	 * @param array $response Parameter.
	 * @return array Result.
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
	 * Stats rows.
	 *
	 * @param array $stats Parameter.
	 * @return array Result.
	 */
	private function stats_rows( array $stats ): array {
		$rows = $stats['drivingStatistics'] ?? $stats['items'] ?? array();
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Normalize top tracks.
	 *
	 * @param array $stats Parameter.
	 * @param array $track_map Parameter.
	 * @param int   $limit Parameter.
	 * @return array Result.
	 */
	private function normalize_top_tracks( array $stats, array $track_map, int $limit ): array {
		$grouped = array();
		$total   = 0.0;
		foreach ( $this->stats_rows( $stats ) as $row ) {
			$track_id = isset( $row['track'] ) ? (int) $row['track'] : null;
			if ( null === $track_id ) {
				continue;
			}
			if ( ! isset( $grouped[ $track_id ] ) ) {
				$grouped[ $track_id ] = array(
					'time' => 0.0,
					'laps' => 0,
				);
			}
			$time                          = (float) ( $row['timeOnTrack'] ?? $row['time_on_track'] ?? 0 );
			$grouped[ $track_id ]['time'] += $time;
			$grouped[ $track_id ]['laps'] += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
			$total                        += $time;
		}

		uasort(
			$grouped,
			static function ( $a, $b ) {
				return $b['time'] <=> $a['time'];
			}
		);

		$out = array();
		foreach ( array_slice( $grouped, 0, $limit, true ) as $track_id => $agg ) {
			$out[] = array(
				'track_name'    => $track_map[ $track_id ] ?? ( 'Track #' . $track_id ),
				'time_on_track' => $this->format_seconds( $agg['time'] ),
				'laps'          => $agg['laps'],
				'share'         => $total > 0 ? (int) round( ( $agg['time'] / $total ) * 100 ) : 0,
			);
		}
		return $out;
	}

	/**
	 * Normalize clean tracks.
	 *
	 * @param array $stats Parameter.
	 * @param array $track_map Parameter.
	 * @param int   $limit Parameter.
	 * @return array Result.
	 */
	private function normalize_clean_tracks( array $stats, array $track_map, int $limit ): array {
		$grouped = array();
		foreach ( $this->stats_rows( $stats ) as $row ) {
			$track_id = isset( $row['track'] ) ? (int) $row['track'] : null;
			if ( null === $track_id ) {
				continue;
			}
			if ( ! isset( $grouped[ $track_id ] ) ) {
				$grouped[ $track_id ] = array(
					'laps'  => 0,
					'clean' => 0,
				);
			}
			$grouped[ $track_id ]['laps']  += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
			$grouped[ $track_id ]['clean'] += (int) ( $row['cleanLapsDriven'] ?? $row['clean_laps_driven'] ?? 0 );
		}

		$grouped = array_filter(
			$grouped,
			static function ( $agg ) {
				return $agg['laps'] >= 10;
			}
		);

		uasort(
			$grouped,
			static function ( $a, $b ) {
				$ratio_a = $a['laps'] > 0 ? $a['clean'] / $a['laps'] : 0;
				$ratio_b = $b['laps'] > 0 ? $b['clean'] / $b['laps'] : 0;
				return $ratio_b <=> $ratio_a;
			}
		);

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
	 * Normalize recent cars.
	 *
	 * @param array $stats Parameter.
	 * @param array $car_map Parameter.
	 * @param int   $limit Parameter.
	 * @return array Result.
	 */
	private function normalize_recent_cars( array $stats, array $car_map, int $limit ): array {
		$grouped = array();
		foreach ( $this->stats_rows( $stats ) as $row ) {
			$car_id = isset( $row['car'] ) ? (int) $row['car'] : null;
			if ( null === $car_id ) {
				continue;
			}
			$day = (string) ( $row['day'] ?? $row['date'] ?? '' );
			if ( ! isset( $grouped[ $car_id ] ) ) {
				$grouped[ $car_id ] = array(
					'last_used' => '',
					'laps'      => 0,
				);
			}
			if ( $day > $grouped[ $car_id ]['last_used'] ) {
				$grouped[ $car_id ]['last_used'] = $day;
			}
			$grouped[ $car_id ]['laps'] += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
		}

		uasort(
			$grouped,
			static function ( $a, $b ) {
				return strcmp( $b['last_used'], $a['last_used'] );
			}
		);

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
	 * Normalize career.
	 *
	 * @param array $stats Parameter.
	 * @return array Result.
	 */
	private function normalize_career( array $stats ): array {
		$total_laps    = 0;
		$total_events  = 0;
		$total_time    = 0.0;
		$clean_laps    = 0;
		$practice_time = 0.0;
		$qual_time     = 0.0;
		$race_time     = 0.0;
		$days          = array();

		foreach ( $this->stats_rows( $stats ) as $row ) {
			$total_laps   += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
			$total_events += (int) ( $row['events'] ?? $row['races'] ?? 0 );
			$time          = (float) ( $row['timeOnTrack'] ?? $row['time_on_track'] ?? 0 );
			$total_time   += $time;
			$clean_laps   += (int) ( $row['cleanLapsDriven'] ?? $row['clean_laps_driven'] ?? 0 );
			$session       = (int) ( $row['sessionType'] ?? 0 );
			if ( 1 === $session ) {
				$practice_time += $time;
			} elseif ( 2 === $session ) {
				$qual_time += $time;
			} elseif ( 3 === $session ) {
				$race_time += $time;
			}
			$day = (string) ( $row['day'] ?? '' );
			if ( '' !== $day ) {
				$days[ $day ] = true;
			}
		}

		$out = array(
			'starts'        => $total_events,
			'laps'          => $total_laps,
			'time_on_track' => $this->format_seconds( $total_time ),
			'active_days'   => count( $days ),
		);

		if ( $total_laps > 0 ) {
			$out['clean_pct'] = number_format( ( $clean_laps / $total_laps ) * 100, 1 ) . '%';
		}
		if ( $practice_time > 0 ) {
			$out['practice_time'] = $this->format_seconds( $practice_time );
		}
		if ( $qual_time > 0 ) {
			$out['qual_time'] = $this->format_seconds( $qual_time );
		}
		if ( $race_time > 0 ) {
			$out['race_time'] = $this->format_seconds( $race_time );
		}

		return $out;
	}

	/**
	 * Normalize recent tracks.
	 *
	 * @param array $stats Parameter.
	 * @param array $track_map Parameter.
	 * @param int   $limit Parameter.
	 * @return array Result.
	 */
	private function normalize_recent_tracks( array $stats, array $track_map, int $limit ): array {
		$grouped = array();
		foreach ( $this->stats_rows( $stats ) as $row ) {
			$track_id = isset( $row['track'] ) ? (int) $row['track'] : null;
			if ( null === $track_id ) {
				continue;
			}
			$day = (string) ( $row['day'] ?? $row['date'] ?? '' );
			if ( ! isset( $grouped[ $track_id ] ) ) {
				$grouped[ $track_id ] = array(
					'last_driven' => '',
					'laps'        => 0,
				);
			}
			if ( $day > $grouped[ $track_id ]['last_driven'] ) {
				$grouped[ $track_id ]['last_driven'] = $day;
			}
			$grouped[ $track_id ]['laps'] += (int) ( $row['lapsDriven'] ?? $row['laps_driven'] ?? 0 );
		}

		uasort(
			$grouped,
			static function ( $a, $b ) {
				return strcmp( $b['last_driven'], $a['last_driven'] );
			}
		);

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
	 * Normalize breakdown.
	 *
	 * @param array  $stats Parameter.
	 * @param array  $map Parameter.
	 * @param string $field Parameter.
	 * @param int    $limit Parameter.
	 * @return array Result.
	 */
	private function normalize_breakdown( array $stats, array $map, string $field, int $limit ): array {
		$grouped = array();
		$total   = 0.0;
		foreach ( $this->stats_rows( $stats ) as $row ) {
			$id = isset( $row[ $field ] ) ? (int) $row[ $field ] : null;
			if ( null === $id ) {
				continue;
			}
			if ( ! isset( $grouped[ $id ] ) ) {
				$grouped[ $id ] = array(
					'time' => 0.0,
					'laps' => 0,
				);
			}
			$time                    = (float) ( $row['timeOnTrack'] ?? 0 );
			$grouped[ $id ]['time'] += $time;
			$grouped[ $id ]['laps'] += (int) ( $row['lapsDriven'] ?? 0 );
			$total                  += $time;
		}
		uasort(
			$grouped,
			static function ( $a, $b ) {
				return $b['time'] <=> $a['time'];
			}
		);
		$out = array();
		foreach ( array_slice( $grouped, 0, $limit, true ) as $id => $agg ) {
			$out[] = array(
				'name'          => $map[ $id ] ?? ( ucfirst( $field ) . ' #' . $id ),
				'time_on_track' => $this->format_seconds( $agg['time'] ),
				'laps'          => $agg['laps'],
				'share'         => $total > 0 ? (int) round( ( $agg['time'] / $total ) * 100 ) : 0,
			);
		}
		return $out;
	}

	/**
	 * Normalize activity days.
	 *
	 * @param array $stats Parameter.
	 * @param int   $days Parameter.
	 * @return array Result.
	 */
	private function normalize_activity_days( array $stats, int $days ): array {
		$by_day = array();
		foreach ( $this->stats_rows( $stats ) as $row ) {
			$day = substr( (string) ( $row['day'] ?? '' ), 0, 10 );
			if ( '' === $day ) {
				continue;
			}
			if ( ! isset( $by_day[ $day ] ) ) {
				$by_day[ $day ] = array(
					'seconds' => 0.0,
					'laps'    => 0,
				);
			}
			$by_day[ $day ]['seconds'] += (float) ( $row['timeOnTrack'] ?? 0 );
			$by_day[ $day ]['laps']    += (int) ( $row['lapsDriven'] ?? 0 );
		}

		$out   = array();
		$today = new DateTimeImmutable( 'now', wp_timezone() );
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date  = $today->modify( "-{$i} days" )->format( 'Y-m-d' );
			$out[] = array(
				'date'    => $date,
				'seconds' => isset( $by_day[ $date ] ) ? (int) round( $by_day[ $date ]['seconds'] ) : 0,
				'laps'    => isset( $by_day[ $date ] ) ? (int) $by_day[ $date ]['laps'] : 0,
			);
		}
		return $out;
	}

	/**
	 * Normalize series breakdown.
	 *
	 * @param array $events Parameter.
	 * @param int   $limit Parameter.
	 * @return array Result.
	 */
	private function normalize_series_breakdown( array $events, int $limit ): array {
		$items = $events['items'] ?? array();
		if ( ! is_array( $items ) ) {
			return array();
		}
		$counts = array();
		$total  = 0;
		foreach ( $items as $event ) {
			if ( 1 !== (int) ( $event['eventType'] ?? 0 ) ) {
				continue;
			}
			$name = (string) ( $event['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + 1;
			++$total;
		}
		arsort( $counts );
		$out = array();
		foreach ( array_slice( $counts, 0, $limit, true ) as $name => $starts ) {
			$out[] = array(
				'name'   => $name,
				'starts' => $starts,
				'share'  => $total > 0 ? (int) round( ( $starts / $total ) * 100 ) : 0,
			);
		}
		return $out;
	}

	/**
	 * Name from mixed.
	 *
	 * @param mixed  $value Parameter.
	 * @param array  $map Parameter.
	 * @param string $fallback_prefix Parameter.
	 * @return string Result.
	 */
	private function name_from_mixed( $value, array $map, string $fallback_prefix ): string {
		if ( is_array( $value ) ) {
			if ( ! empty( $value['name'] ) ) {
				return (string) $value['name'];
			}
			if ( isset( $value['id'] ) && isset( $map[ (int) $value['id'] ] ) ) {
				return $map[ (int) $value['id'] ];
			}
		}
		if ( is_numeric( $value ) && isset( $map[ (int) $value ] ) ) {
			return $map[ (int) $value ];
		}
		if ( is_string( $value ) && '' !== $value && ! is_numeric( $value ) ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return $fallback_prefix . ' #' . $value;
		}
		return '';
	}

	/**
	 * Normalize fastest from laps.
	 *
	 * @param array  $laps Parameter.
	 * @param array  $primary_map Parameter.
	 * @param array  $secondary_map Parameter.
	 * @param string $group Parameter.
	 * @param int    $limit Parameter.
	 * @return array Result.
	 */
	private function normalize_fastest_from_laps( array $laps, array $primary_map, array $secondary_map, string $group, int $limit ): array {
		$items = $laps['items'] ?? array();
		if ( ! is_array( $items ) ) {
			return array();
		}
		$best = array();
		foreach ( $items as $lap ) {
			$time = isset( $lap['lapTime'] ) ? (float) $lap['lapTime'] : 0;
			if ( $time <= 0 ) {
				continue;
			}
			if ( isset( $lap['clean'] ) && false === $lap['clean'] ) {
				continue;
			}
			$track_name = $this->name_from_mixed( $lap['track'] ?? '', 'track' === $group ? $primary_map : $secondary_map, 'Track' );
			$car_name   = $this->name_from_mixed( $lap['car'] ?? '', 'car' === $group ? $primary_map : $secondary_map, 'Car' );
			$key        = 'track' === $group ? $track_name : $car_name;
			if ( '' === $key ) {
				continue;
			}
			if ( ! isset( $best[ $key ] ) || $time < $best[ $key ]['time'] ) {
				$best[ $key ] = array(
					'time'       => $time,
					'track_name' => $track_name,
					'car_name'   => $car_name,
				);
			}
		}
		uasort(
			$best,
			static function ( $a, $b ) {
				return $a['time'] <=> $b['time'];
			}
		);
		$out = array();
		foreach ( array_slice( $best, 0, $limit, true ) as $row ) {
			$out[] = array(
				'track_name' => $row['track_name'],
				'car_name'   => $row['car_name'],
				'best_lap'   => $this->format_lap_time( $row['time'] ),
			);
		}
		return $out;
	}

	/**
	 * Format lap time.
	 *
	 * @param float $seconds Parameter.
	 * @return string Result.
	 */
	private function format_lap_time( float $seconds ): string {
		if ( $seconds <= 0 ) {
			return '';
		}
		$minutes = (int) floor( $seconds / 60 );
		$secs    = $seconds - ( $minutes * 60 );
		return sprintf( '%d:%06.3f', $minutes, $secs );
	}

	/**
	 * Format seconds.
	 *
	 * @param float $seconds Parameter.
	 * @return string Result.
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
	 * Filter history months.
	 *
	 * @param array $history Parameter.
	 * @param int   $months Parameter.
	 * @return array Result.
	 */
	private function filter_history_months( array $history, int $months ): array {
		if ( empty( $history ) ) {
			return $history;
		}
		$cutoff = gmdate( 'Y-m-d', strtotime( "-{$months} months" ) );
		return array_values(
			array_filter(
				$history,
				static function ( $point ) use ( $cutoff ) {
					$date = $point['date'] ?? '';
					return $date >= $cutoff;
				}
			)
		);
	}

	/**
	 * Deduplicate history by date.
	 *
	 * @param array $history Rating history rows.
	 * @return array Result.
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

	/**
	 * Subsample history.
	 *
	 * @param array $history Parameter.
	 * @param int   $max Parameter.
	 * @return array Result.
	 */
	private function subsample_history( array $history, int $max ): array {
		$count = count( $history );
		if ( $count <= $max || $max < 2 ) {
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
	 * Parse history date.
	 *
	 * @param mixed $raw Parameter.
	 */
	private function parse_history_date( $raw ) {
		if ( '' === (string) $raw && 0 !== $raw && '0' !== $raw ) {
			return false;
		}
		if ( is_numeric( $raw ) ) {
			$int_val = (int) $raw;
			if ( $int_val > 10000000000 ) {
				$int_val = (int) round( $int_val / 1000 );
			}
			return $int_val > 0 ? $int_val : false;
		}
		$str = (string) $raw;
		if ( preg_match( '/^\d{8}$/', $str ) ) {
			$str = substr( $str, 0, 4 ) . '-' . substr( $str, 4, 2 ) . '-' . substr( $str, 6, 2 );
		}
		$ts = strtotime( $str );
		return $ts ? $ts : false;
	}

	/**
	 * Normalize rating history.
	 *
	 * @param array  $accounts Parameter.
	 * @param string $kind Parameter.
	 * @return array Result.
	 */
	private function normalize_rating_history( array $accounts, string $kind ): array {
		$account = $this->find_iracing_account( $accounts );
		$out     = array();

		foreach ( $account['ratings'] ?? array() as $rating ) {
			$type  = strtolower( (string) ( $rating['type'] ?? '' ) );
			$is_ir = ( false !== strpos( $type, 'irating' ) || 'ir' === $type );
			$is_sr = ( false !== strpos( $type, 'safety' ) || false !== strpos( $type, 'sr' ) );
			if ( 'irating' === $kind && ! $is_ir ) {
				continue;
			}
			if ( 'safety' === $kind && ! $is_sr ) {
				continue;
			}
			if ( 'safety' === $kind ) {
				$category = strtolower( (string) ( $rating['category'] ?? '' ) );
				if ( $category && false === strpos( $category, 'road' ) && false === strpos( $category, 'sport' ) ) {
					// Prefer Sports Car / Road SR for the trend line; keep looking if this isn't it.
					if ( ! empty( $out ) ) {
						continue;
					}
				}
			}

			foreach ( $rating['history'] ?? array() as $point ) {
				$raw = $point['at'] ?? $point['date'] ?? $point['timestamp'] ?? $point['when'] ?? '';
				$ts  = $this->parse_history_date( $raw );
				$row = array(
					'date' => $ts ? gmdate( 'Y-m-d', $ts ) : substr( (string) $raw, 0, 10 ),
				);
				if ( 'irating' === $kind ) {
					$row['irating'] = (int) ( $point['rating'] ?? $point['value'] ?? $point['irating'] ?? 0 );
				} else {
					$row['rating'] = (float) ( $point['rating'] ?? $point['value'] ?? 0 );
				}
				$out[] = $row;
			}

			if ( 'irating' === $kind ) {
				return $out;
			}
			if ( ! empty( $out ) && 'safety' === $kind ) {
				$category = strtolower( (string) ( $rating['category'] ?? '' ) );
				if ( false !== strpos( $category, 'road' ) || false !== strpos( $category, 'sport' ) || '' === $category ) {
					return $out;
				}
			}
		}

		return $out;
	}

	/**
	 * Find iracing account.
	 *
	 * @param array $accounts Parameter.
	 * @return array Result.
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
	 * Normalize profile.
	 *
	 * @param array $accounts Parameter.
	 * @return array Result.
	 */
	private function normalize_profile( array $accounts ): array {
		$account = $this->find_iracing_account( $accounts );

		$irating        = null;
		$safety_rating  = null;
		$license_class  = null;
		$safety_ratings = array();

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

				$cat_key = strtolower( str_replace( array( ' ', '-' ), '_', (string) ( $category_raw ?? '' ) ) );
				$cat_key = str_replace( '_', '', $cat_key );
				if ( '' === $cat_key ) {
					foreach ( array_keys( self::IRACING_CATEGORY_LABELS ) as $k ) {
						if ( false !== strpos( $type, $k ) ) {
							$cat_key = $k;
							break;
						}
					}
				}
				$category_label = self::IRACING_CATEGORY_LABELS[ $cat_key ] ?? null;
				if ( null === $category_label ) {
					continue;
				}

				if ( preg_match( '/^([A-Za-z]+)\s*([\d.]+)/', (string) $display, $m ) ) {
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
			'driver_id'      => $account['id'] ?? $this->driver_id,
		);
	}

	/**
	 * Normalize events.
	 *
	 * @param array $events Parameter.
	 * @param int   $limit Parameter.
	 * @return array Result.
	 */
	private function normalize_events( array $events, int $limit ): array {
		$items = $events['items'] ?? array();
		if ( ! is_array( $items ) ) {
			return array();
		}
		$out = array();
		foreach ( $items as $event ) {
			if ( 1 !== (int) ( $event['eventType'] ?? 0 ) ) {
				continue;
			}
			$started = (string) ( $event['startedAt'] ?? '' );
			$ts      = $started ? strtotime( $started ) : false;
			$out[]   = array(
				'date'        => $ts ? wp_date( 'Y-m-d', $ts ) : substr( $started, 0, 10 ),
				'series_name' => (string) ( $event['name'] ?? '' ),
				'event_type'  => (int) ( $event['eventType'] ?? 0 ),
				'track_name'  => $this->name_from_mixed( $event['track'] ?? '', array(), 'Track' ),
				'car_name'    => $this->name_from_mixed( $event['car'] ?? '', array(), 'Car' ),
				'laps'        => isset( $event['lapCount'] ) ? (int) $event['lapCount'] : null,
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Normalize laps as races.
	 *
	 * @param array $laps Parameter.
	 * @param array $car_map Parameter.
	 * @param array $track_map Parameter.
	 * @return array Result.
	 */
	private function normalize_laps_as_races( array $laps, array $car_map, array $track_map ): array {
		$items = $laps['items'] ?? array();
		if ( ! is_array( $items ) ) {
			return array();
		}
		$by_event = array();
		foreach ( $items as $lap ) {
			$event_id = (string) ( $lap['event'] ?? '' );
			if ( '' === $event_id ) {
				continue;
			}
			if ( ! isset( $by_event[ $event_id ] ) ) {
				$start                 = (string) ( $lap['startTime'] ?? '' );
				$ts                    = $start ? strtotime( $start ) : false;
				$by_event[ $event_id ] = array(
					'date'        => $ts ? wp_date( 'Y-m-d', $ts ) : substr( $start, 0, 10 ),
					'series_name' => (string) ( $lap['season']['name'] ?? $lap['season'] ?? '' ),
					'event_type'  => (int) ( $lap['eventType'] ?? 0 ),
					'track_name'  => $this->name_from_mixed( $lap['track'] ?? '', $track_map, 'Track' ),
					'car_name'    => $this->name_from_mixed( $lap['car'] ?? '', $car_map, 'Car' ),
					'laps'        => 0,
				);
			}
			++$by_event[ $event_id ]['laps'];
		}
		return array_slice( array_values( $by_event ), 0, 10 );
	}

	/**
	 * Normalize laps.
	 *
	 * @param array $laps Parameter.
	 * @param array $car_map Parameter.
	 * @param array $track_map Parameter.
	 * @return array Result.
	 */
	private function normalize_laps( array $laps, array $car_map = array(), array $track_map = array() ): array {
		return $this->normalize_laps_as_races( $laps, $car_map, $track_map );
	}

	/**
	 * Request.
	 *
	 * @param string $endpoint Parameter.
	 * @param array  $params Parameter.
	 * @return array|WP_Error Result.
	 */
	private function request( string $endpoint, array $params = array() ): array|WP_Error {
		if ( '' === $this->api_key ) {
			return new WP_Error( 'garage61_unconfigured', __( 'Garage61 is not configured yet.', 'racing-stats-for-iracing' ) );
		}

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
					'User-Agent'    => 'Racing-Stats-For-iRacing/' . RACING_STATS_FOR_IRACING_VERSION . '; ' . home_url( '/' ),
				),
				'timeout' => self::REQUEST_TIMEOUT,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'garage61_http', __( 'Could not reach Garage61. Showing the last saved stats if available.', 'racing-stats-for-iracing' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'garage61_unauthorized', __( 'Garage61 rejected the API token. Check Settings → Racing Stats.', 'racing-stats-for-iracing' ) );
		}
		if ( 404 === $code ) {
			return new WP_Error( 'garage61_not_found', __( 'Garage61 endpoint not found (HTTP 404).', 'racing-stats-for-iracing' ) );
		}
		if ( 429 === $code ) {
			return new WP_Error( 'garage61_rate_limited', __( 'Garage61 rate limit reached. Try again shortly.', 'racing-stats-for-iracing' ) );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'garage61_api_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Garage61 API returned HTTP %d.', 'racing-stats-for-iracing' ),
					$code
				)
			);
		}

		$data = json_decode( $body, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $data ) ) {
			return new WP_Error( 'garage61_json_error', __( 'Could not parse Garage61 API response.', 'racing-stats-for-iracing' ) );
		}

		return $data;
	}
}
