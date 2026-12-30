<?php
/**
 * Clearly fake sample data for local previews and screenshots.
 *
 * Never used unless a developer explicitly enables fixtures.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IRacing_Stats_Fixtures {

	/**
	 * Whether fixture mode is on.
	 */
	public static function enabled(): bool {
		if ( defined( 'IRACING_STATS_FIXTURES' ) && IRACING_STATS_FIXTURES ) {
			return true;
		}

		/**
		 * Filter whether the dashboard should render fake sample data.
		 *
		 * @param bool $enabled Default false.
		 */
		return (bool) apply_filters( 'iracing_stats_use_fixtures', false );
	}

	/**
	 * Fake dashboard payload. Names, ratings, and results are invented.
	 *
	 * @return array
	 */
	public static function dashboard(): array {
		$today = new DateTimeImmutable( 'now', wp_timezone() );
		$history = array();
		$sr_history = array();
		$ir = 1420;
		$sr = 2.10;
		for ( $i = 89; $i >= 0; $i-- ) {
			$day = $today->modify( "-{$i} days" )->format( 'Y-m-d' );
			$ir += ( ( $i * 5 ) % 9 ) - 3;
			$sr += 0.012 + ( ( $i % 6 ) - 2 ) / 200;
			$sr  = max( 1.4, min( 3.8, $sr ) );
			$history[] = array(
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
			$seconds = ( 0 === $i % 5 ) ? 0 : ( 1800 + ( ( $i * 417 ) % 5400 ) );
			$activity[] = array(
				'date'    => $today->modify( "-{$i} days" )->format( 'Y-m-d' ),
				'seconds' => $seconds,
				'laps'    => $seconds ? (int) round( $seconds / 95 ) : 0,
			);
		}

		return array(
			'profile'          => array(
				'display_name'   => 'Sample Driver',
				'irating'        => 1684,
				'safety_rating'  => '3.12',
				'license_class'  => 'C',
				'safety_ratings' => array(
					array( 'class' => 'C', 'rating' => '3.12', 'category' => 'Sports Car' ),
					array( 'class' => 'D', 'rating' => '2.48', 'category' => 'Formula' ),
					array( 'class' => 'D', 'rating' => '2.71', 'category' => 'Oval' ),
					array( 'class' => 'R', 'rating' => '2.90', 'category' => 'Dirt Oval' ),
					array( 'class' => 'R', 'rating' => '2.55', 'category' => 'Dirt Road' ),
				),
			),
			'career'           => array(
				'starts'         => 46,
				'laps'           => 1288,
				'time_on_track'  => '38h 14m',
				'clean_pct'      => '81.4%',
				'practice_time'  => '21h 6m',
				'race_time'      => '14h 22m',
				'qual_time'      => '2h 46m',
				'active_days'    => 27,
			),
			'top_tracks'       => array(
				array( 'track_name' => 'Example Speedway', 'time_on_track' => '9h 12m', 'laps' => 310, 'share' => 24 ),
				array( 'track_name' => 'Sample Circuit', 'time_on_track' => '7h 40m', 'laps' => 244, 'share' => 20 ),
				array( 'track_name' => 'Demo Park GP', 'time_on_track' => '5h 18m', 'laps' => 166, 'share' => 14 ),
				array( 'track_name' => 'Placeholder Raceway', 'time_on_track' => '4h 2m', 'laps' => 128, 'share' => 11 ),
				array( 'track_name' => 'Fixture International', 'time_on_track' => '3h 11m', 'laps' => 97, 'share' => 8 ),
			),
			'clean_tracks'     => array(
				array( 'track_name' => 'Demo Park GP', 'clean_pct' => '91.0%', 'laps' => 166 ),
				array( 'track_name' => 'Sample Circuit', 'clean_pct' => '86.5%', 'laps' => 244 ),
				array( 'track_name' => 'Example Speedway', 'clean_pct' => '79.4%', 'laps' => 310 ),
			),
			'recent_tracks'    => array(
				array( 'track_name' => 'Sample Circuit', 'last_driven' => $today->modify( '-1 day' )->format( 'Y-m-d' ), 'laps' => 42 ),
				array( 'track_name' => 'Demo Park GP', 'last_driven' => $today->modify( '-3 days' )->format( 'Y-m-d' ), 'laps' => 28 ),
				array( 'track_name' => 'Example Speedway', 'last_driven' => $today->modify( '-4 days' )->format( 'Y-m-d' ), 'laps' => 36 ),
				array( 'track_name' => 'Placeholder Raceway', 'last_driven' => $today->modify( '-8 days' )->format( 'Y-m-d' ), 'laps' => 19 ),
			),
			'recent_cars'      => array(
				array( 'car_name' => 'Sample GT3 Coupe', 'last_used' => $today->modify( '-1 day' )->format( 'Y-m-d' ), 'laps' => 188 ),
				array( 'car_name' => 'Demo Formula 4', 'last_used' => $today->modify( '-3 days' )->format( 'Y-m-d' ), 'laps' => 96 ),
				array( 'car_name' => 'Fixture Touring Car', 'last_used' => $today->modify( '-6 days' )->format( 'Y-m-d' ), 'laps' => 74 ),
			),
			'fastest_by_track' => array(
				array( 'track_name' => 'Sample Circuit', 'best_lap' => '1:32.418', 'car_name' => 'Sample GT3 Coupe' ),
				array( 'track_name' => 'Demo Park GP', 'best_lap' => '1:41.002', 'car_name' => 'Sample GT3 Coupe' ),
				array( 'track_name' => 'Example Speedway', 'best_lap' => '0:48.771', 'car_name' => 'Fixture Oval Car' ),
			),
			'fastest_by_car'   => array(
				array( 'car_name' => 'Fixture Oval Car', 'best_lap' => '0:48.771', 'track_name' => 'Example Speedway' ),
				array( 'car_name' => 'Demo Formula 4', 'best_lap' => '1:28.110', 'track_name' => 'Sample Circuit' ),
				array( 'car_name' => 'Sample GT3 Coupe', 'best_lap' => '1:32.418', 'track_name' => 'Sample Circuit' ),
			),
			'track_breakdown'  => array(
				array( 'name' => 'Example Speedway', 'time_on_track' => '9h 12m', 'laps' => 310, 'share' => 24 ),
				array( 'name' => 'Sample Circuit', 'time_on_track' => '7h 40m', 'laps' => 244, 'share' => 20 ),
				array( 'name' => 'Demo Park GP', 'time_on_track' => '5h 18m', 'laps' => 166, 'share' => 14 ),
				array( 'name' => 'Placeholder Raceway', 'time_on_track' => '4h 2m', 'laps' => 128, 'share' => 11 ),
			),
			'car_breakdown'    => array(
				array( 'name' => 'Sample GT3 Coupe', 'time_on_track' => '16h 8m', 'laps' => 540, 'share' => 42 ),
				array( 'name' => 'Demo Formula 4', 'time_on_track' => '8h 44m', 'laps' => 290, 'share' => 23 ),
				array( 'name' => 'Fixture Touring Car', 'time_on_track' => '6h 10m', 'laps' => 210, 'share' => 16 ),
			),
			'series_breakdown' => array(
				array( 'name' => 'Sample GT Sprint', 'starts' => 14, 'share' => 30 ),
				array( 'name' => 'Demo Production Cup', 'starts' => 11, 'share' => 24 ),
				array( 'name' => 'Fixture Formula Series', 'starts' => 8, 'share' => 17 ),
			),
			'activity_days'    => $activity,
			'recent_races'     => array(
				array(
					'date'            => $today->modify( '-1 day' )->format( 'Y-m-d' ),
					'series_name'     => 'Sample GT Sprint',
					'track_name'      => 'Sample Circuit',
					'car_name'        => 'Sample GT3 Coupe',
					'start_position'  => 8,
					'finish_position' => 4,
					'incidents'       => 2,
					'irating_change'  => 28,
					'laps'            => 18,
				),
				array(
					'date'            => $today->modify( '-3 days' )->format( 'Y-m-d' ),
					'series_name'     => 'Demo Production Cup',
					'track_name'      => 'Demo Park GP',
					'car_name'        => 'Fixture Touring Car',
					'start_position'  => 12,
					'finish_position' => 11,
					'incidents'       => 6,
					'irating_change'  => -14,
					'laps'            => 14,
				),
				array(
					'date'            => $today->modify( '-5 days' )->format( 'Y-m-d' ),
					'series_name'     => 'Fixture Formula Series',
					'track_name'      => 'Placeholder Raceway',
					'car_name'        => 'Demo Formula 4',
					'start_position'  => 5,
					'finish_position' => 2,
					'incidents'       => 1,
					'irating_change'  => 41,
					'laps'            => 16,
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
