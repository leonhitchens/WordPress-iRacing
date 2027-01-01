<?php
/**
 * Clearly fake sample data for local previews and screenshots.
 *
 * Never used unless a developer explicitly enables fixtures.
 * Shaped like a typical 5-license driver page, with invented names.
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Racing Stats For IRacing Fixtures.
 */
class Racing_Stats_For_IRacing_Fixtures {

	/**
	 * Enabled.
	 *
	 * @return bool Result.
	 */
	public static function enabled(): bool {
		if ( defined( 'RACING_STATS_FOR_IRACING_FIXTURES' ) && RACING_STATS_FOR_IRACING_FIXTURES ) {
			return true;
		}
		if ( defined( 'IRACING_STATS_FIXTURES' ) && IRACING_STATS_FIXTURES ) {
			return true;
		}

		return (bool) apply_filters( 'racing_stats_for_iracing_use_fixtures', false );
	}

	/**
	 * Dashboard.
	 *
	 * @return array Result.
	 */
	public static function dashboard(): array {
		$today      = new DateTimeImmutable( 'now', wp_timezone() );
		$history    = array();
		$sr_history = array();
		$ir         = 820;
		$sr         = 1.40;
		for ( $i = 89; $i >= 0; $i-- ) {
			$day          = $today->modify( "-{$i} days" )->format( 'Y-m-d' );
			$ir          += ( ( $i * 5 ) % 9 ) - 3;
			$sr          += 0.012 + ( ( $i % 6 ) - 2 ) / 200;
			$sr           = max( 1.2, min( 3.4, $sr ) );
			$history[]    = array(
				'date'    => $day,
				'irating' => $ir,
			);
			$sr_history[] = array(
				'date'   => $day,
				'rating' => round( $sr, 2 ),
			);
		}

		$activity = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$seconds    = ( 0 === $i % 5 ) ? 0 : ( 1800 + ( ( $i * 417 ) % 5400 ) );
			$activity[] = array(
				'date'    => $today->modify( "-{$i} days" )->format( 'Y-m-d' ),
				'seconds' => $seconds,
				'laps'    => $seconds ? (int) round( $seconds / 95 ) : 0,
			);
		}

		return array(
			'profile'          => array(
				'display_name'   => 'Sample Driver',
				'irating'        => 870,
				'safety_rating'  => '1.31',
				'license_class'  => 'C',
				'safety_ratings' => array(
					array(
						'class'    => 'D',
						'rating'   => '1.47',
						'category' => 'Formula',
					),
					array(
						'class'    => 'D',
						'rating'   => '2.54',
						'category' => 'Oval',
					),
					array(
						'class'    => 'C',
						'rating'   => '1.31',
						'category' => 'Sports Car',
					),
					array(
						'class'    => 'R',
						'rating'   => '2.50',
						'category' => 'Dirt Oval',
					),
					array(
						'class'    => 'R',
						'rating'   => '2.57',
						'category' => 'Dirt Road',
					),
				),
			),
			'career'           => array(
				'starts'        => 19,
				'laps'          => 122,
				'time_on_track' => '23h 8m',
				'clean_pct'     => '54.1%',
				'practice_time' => '14h 2m',
				'race_time'     => '7h 40m',
				'active_days'   => 11,
			),
			'top_tracks'       => array(
				array(
					'track_name'    => 'Canadian Tire Motorsports Park',
					'time_on_track' => '17h 58m',
					'laps'          => 38,
					'share'         => 62,
				),
				array(
					'track_name'    => 'Road Atlanta',
					'time_on_track' => '2h 5m',
					'laps'          => 29,
					'share'         => 9,
				),
				array(
					'track_name'    => 'Sebring International Raceway',
					'time_on_track' => '1h 29m',
					'laps'          => 7,
					'share'         => 6,
				),
			),
			'clean_tracks'     => array(
				array(
					'track_name' => 'Thruxton Circuit',
					'clean_pct'  => '77.5%',
					'laps'       => 40,
				),
				array(
					'track_name' => 'Canadian Tire Motorsports Park',
					'clean_pct'  => '57.9%',
					'laps'       => 38,
				),
				array(
					'track_name' => 'Road Atlanta',
					'clean_pct'  => '34.5%',
					'laps'       => 29,
				),
			),
			'recent_tracks'    => array(
				array(
					'track_name'  => 'Thruxton Circuit',
					'last_driven' => '2026-06-01',
					'laps'        => 40,
				),
				array(
					'track_name'  => 'Sebring International Raceway',
					'last_driven' => '2026-05-27',
					'laps'        => 7,
				),
				array(
					'track_name'  => 'Snetterton Circuit',
					'last_driven' => '2026-05-24',
					'laps'        => 8,
				),
				array(
					'track_name'  => 'Road Atlanta',
					'last_driven' => '2026-05-13',
					'laps'        => 29,
				),
				array(
					'track_name'  => 'Canadian Tire Motorsports Park',
					'last_driven' => '2026-05-10',
					'laps'        => 38,
				),
			),
			'recent_cars'      => array(
				array(
					'car_name'  => 'Mercedes-AMG GT3 2020',
					'last_used' => '2026-06-01',
					'laps'      => 40,
				),
				array(
					'car_name'  => 'Ligier JS P320',
					'last_used' => '2026-05-27',
					'laps'      => 74,
				),
				array(
					'car_name'  => 'Mercedes-AMG GT4',
					'last_used' => '2026-05-24',
					'laps'      => 8,
				),
			),
			'fastest_by_track' => array(),
			'fastest_by_car'   => array(),
			'track_breakdown'  => array(
				array(
					'name'          => 'Canadian Tire Motorsports Park',
					'time_on_track' => '17h 58m',
					'laps'          => 38,
					'share'         => 62,
				),
				array(
					'name'          => 'Road Atlanta',
					'time_on_track' => '2h 5m',
					'laps'          => 29,
					'share'         => 9,
				),
				array(
					'name'          => 'Sebring International Raceway',
					'time_on_track' => '1h 29m',
					'laps'          => 7,
					'share'         => 6,
				),
			),
			'car_breakdown'    => array(
				array(
					'name'          => 'Ligier JS P320',
					'time_on_track' => '8h 10m',
					'laps'          => 74,
					'share'         => 35,
				),
				array(
					'name'          => 'Mercedes-AMG GT3 2020',
					'time_on_track' => '6h 4m',
					'laps'          => 40,
					'share'         => 26,
				),
				array(
					'name'          => 'Mercedes-AMG GT4',
					'time_on_track' => '1h 12m',
					'laps'          => 8,
					'share'         => 5,
				),
			),
			'series_breakdown' => array(
				array(
					'name'   => 'iRacing GT3 Regional Tour - Europe',
					'starts' => 2,
					'share'  => 33,
				),
				array(
					'name'   => 'GT4 Challenge by Falken Tyre',
					'starts' => 1,
					'share'  => 17,
				),
			),
			'activity_days'    => $activity,
			'recent_races'     => array(
				array(
					'date'        => '2026-06-01',
					'series_name' => 'iRacing GT3 Regional Tour - Europe',
					'event_type'  => 1,
					'track_name'  => 'Thruxton Circuit',
					'car_name'    => 'Mercedes-AMG GT3 2020',
					'laps'        => 21,
				),
				array(
					'date'        => '2026-05-27',
					'series_name' => '',
					'event_type'  => 1,
					'track_name'  => 'Sebring International Raceway',
					'car_name'    => 'Ligier JS P320',
					'laps'        => 7,
				),
				array(
					'date'        => '2026-05-26',
					'series_name' => 'iRacing GT3 Regional Tour - Europe',
					'event_type'  => 1,
					'track_name'  => 'Thruxton Circuit',
					'car_name'    => 'Mercedes-AMG GT3 2020',
					'laps'        => 19,
				),
				array(
					'date'        => '2026-05-24',
					'series_name' => 'GT4 Challenge by Falken Tyre',
					'event_type'  => 1,
					'track_name'  => 'Snetterton Circuit',
					'car_name'    => 'Mercedes-AMG GT4',
					'laps'        => 8,
				),
				array(
					'date'        => '2026-05-13',
					'series_name' => '',
					'event_type'  => 2,
					'track_name'  => 'Road Atlanta',
					'car_name'    => 'Ligier JS P320',
					'laps'        => 29,
				),
				array(
					'date'        => '2026-05-10',
					'series_name' => '',
					'event_type'  => 1,
					'track_name'  => 'Canadian Tire Motorsports Park',
					'car_name'    => 'Ligier JS P320',
					'laps'        => 29,
				),
			),
			'irating_history'  => $history,
			'sr_history'       => $sr_history,
			'current_season'   => array(),
			'updated_at'       => time(),
			'stale'            => false,
			'fixture'          => true,
		);
	}
}
