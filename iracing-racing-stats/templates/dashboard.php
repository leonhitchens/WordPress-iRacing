<?php
/**
 * Dashboard template.
 *
 * Available variables (from $data array):
 *   $data['profile']          — driver profile (name, irating, safety_rating, license_class)
 *   $data['career']           — career stats (starts, laps, time_on_track, wins?, top5?, incidents?, inc_per_race?, win_pct?)
 *   $data['top_tracks']       — array of { track_name, time_on_track, laps }
 *   $data['clean_tracks']     — array of { track_name, clean_pct, laps }
 *   $data['recent_tracks']    — array of { track_name, last_driven, laps }
 *   $data['recent_cars']      — array of { car_name, last_used, laps }
 *   $data['fastest_by_track'] — array of { track_name, best_lap, car_name }
 *   $data['fastest_by_car']   — array of { car_name, best_lap, track_name }
 *   $data['current_season']   — current season (series_name, division, starts, wins, points)
 *   $data['recent_races']     — array of race results (may include car_name, incidents)
 *   $data['irating_history']  — array of { date, irating }
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$profile          = $data['profile']          ?? array();
$career           = $data['career']           ?? array();
$top_tracks       = $data['top_tracks']       ?? array();
$clean_tracks     = $data['clean_tracks']     ?? array();
$recent_tracks    = $data['recent_tracks']    ?? array();
$recent_cars      = $data['recent_cars']      ?? array();
$fastest_by_track = $data['fastest_by_track'] ?? array();
$fastest_by_car   = $data['fastest_by_car']   ?? array();
$current_season   = $data['current_season']   ?? array();
$recent_races     = $data['recent_races']     ?? array();
$irating_history  = $data['irating_history']  ?? array();

// Helper: safely get a value from the API data.
if ( ! function_exists( 'iracing_get' ) ) {
	function iracing_get( array $arr, string $key, string $default = '—' ): string {
		return isset( $arr[ $key ] ) ? esc_html( (string) $arr[ $key ] ) : esc_html( $default );
	}
}

$license_class = iracing_get( $profile, 'license_class', 'R' );
$license_color_map = array(
	'R'  => '#c00',
	'D'  => '#f90',
	'C'  => '#fc0',
	'B'  => '#0a0',
	'A'  => '#07c',
	'P'  => '#639',
	'WC' => '#c8a000',
);
$license_color   = $license_color_map[ $license_class ] ?? '#666';
$safety_ratings  = $profile['safety_ratings'] ?? array();

// Pass iRating history to JS via wp_localize_script (already called in main plugin file).
// We output the data inline here so the chart JS can pick it up.
$chart_data = array();
if ( ! empty( $irating_history ) ) {
	foreach ( $irating_history as $point ) {
		$chart_data[] = array(
			'x' => isset( $point['date'] ) ? esc_js( $point['date'] ) : '',
			'y' => isset( $point['irating'] ) ? (int) $point['irating'] : 0,
		);
	}
}
$chart_json = wp_json_encode( $chart_data );
$chart_id   = 'iracing-chart-' . wp_rand( 1000, 9999 );
?>

<div class="iracing-dashboard" data-chart-id="<?php echo esc_attr( $chart_id ); ?>">

	<!-- ── Driver Header ── -->
	<div class="iracing-header">
		<div class="iracing-header__name">
			<?php echo iracing_get( $profile, 'display_name', 'Driver' ); ?>
		</div>
		<div class="iracing-header__badges">
			<?php if ( ! empty( $safety_ratings ) ) : ?>
				<?php foreach ( $safety_ratings as $sr ) :
					$sr_class    = esc_html( strtoupper( $sr['class'] ?? 'R' ) );
					$sr_rating   = esc_html( $sr['rating'] ?? '' );
					$sr_category = esc_html( $sr['category'] ?? '' );
					$sr_color    = $license_color_map[ $sr_class ] ?? '#666';
				?>
				<span class="iracing-badge iracing-badge--license" style="--license-color: <?php echo esc_attr( $sr_color ); ?>">
					<?php if ( $sr_category ) : ?><?php echo $sr_category; ?> <?php endif; ?><?php echo $sr_class; ?> <?php echo $sr_rating; ?>
				</span>
				<?php endforeach; ?>
			<?php else : ?>
			<span class="iracing-badge iracing-badge--license" style="--license-color: <?php echo esc_attr( $license_color ); ?>">
				<?php echo esc_html( $license_class ); ?>
				<?php echo iracing_get( $profile, 'safety_rating', '' ); ?>
			</span>
			<?php endif; ?>
			<span class="iracing-badge iracing-badge--irating">
				<?php echo iracing_get( $profile, 'irating', '0' ); ?> iR
			</span>
		</div>
		<?php if ( ! empty( $profile['member_since'] ) ) : ?>
			<div class="iracing-header__since">
				Member since <?php echo iracing_get( $profile, 'member_since' ); ?>
			</div>
		<?php endif; ?>
	</div>

	<!-- ── Career Stat Cards ── -->
	<div class="iracing-stats-grid">
		<?php if ( isset( $career['starts'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'starts', '0' ); ?></div>
			<div class="iracing-stat-card__label">Starts</div>
		</div>
		<?php endif; ?>
		<?php if ( isset( $career['wins'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'wins', '0' ); ?></div>
			<div class="iracing-stat-card__label">Wins</div>
		</div>
		<?php endif; ?>
		<?php if ( isset( $career['top5'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'top5', '0' ); ?></div>
			<div class="iracing-stat-card__label">Top 5s</div>
		</div>
		<?php endif; ?>
		<?php if ( isset( $career['laps'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'laps', '0' ); ?></div>
			<div class="iracing-stat-card__label">Laps</div>
		</div>
		<?php endif; ?>
		<?php if ( isset( $career['win_pct'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'win_pct', '0%' ); ?></div>
			<div class="iracing-stat-card__label">Win %</div>
		</div>
		<?php endif; ?>
		<?php if ( isset( $career['avg_finish'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'avg_finish', '—' ); ?></div>
			<div class="iracing-stat-card__label">Avg Finish</div>
		</div>
		<?php endif; ?>
		<?php if ( isset( $career['time_on_track'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'time_on_track', '0m' ); ?></div>
			<div class="iracing-stat-card__label">Time on Track</div>
		</div>
		<?php endif; ?>
		<?php if ( isset( $career['incidents'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'incidents', '0' ); ?></div>
			<div class="iracing-stat-card__label">Incidents</div>
		</div>
		<?php endif; ?>
		<?php if ( isset( $career['inc_per_race'] ) ) : ?>
		<div class="iracing-stat-card">
			<div class="iracing-stat-card__value"><?php echo iracing_get( $career, 'inc_per_race', '0.00' ); ?></div>
			<div class="iracing-stat-card__label">Inc / Race</div>
		</div>
		<?php endif; ?>
	</div>

	<!-- ── iRating History Chart ── -->
	<?php if ( ! empty( $chart_data ) ) : ?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">iRating History</h3>
		<div class="iracing-chart-wrap">
			<canvas id="<?php echo esc_attr( $chart_id ); ?>" aria-label="iRating history chart"></canvas>
		</div>
		<script>
			( function () {
				var data = <?php echo $chart_json; // phpcs:ignore WordPress.Security.EscapeOutput -- json_encode produces safe JSON ?>;
				window.iRacingCharts = window.iRacingCharts || [];
				window.iRacingCharts.push( { id: <?php echo wp_json_encode( $chart_id ); ?>, data: data } );
			} )();
		</script>
	</div>
	<?php endif; ?>

	<!-- ── Top Tracks ── -->
	<?php if ( ! empty( $top_tracks ) ) : ?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">Top Tracks</h3>
		<div class="iracing-table-wrap">
			<table class="iracing-table">
				<thead>
					<tr>
						<th>Track</th>
						<th>Time on Track</th>
						<th>Laps</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $top_tracks as $track ) : ?>
					<tr>
						<td><?php echo iracing_get( $track, 'track_name' ); ?></td>
						<td><?php echo iracing_get( $track, 'time_on_track' ); ?></td>
						<td><?php echo iracing_get( $track, 'laps' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php endif; ?>

	<!-- ── Cleanest Laps ── -->
	<?php if ( ! empty( $clean_tracks ) ) : ?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">Cleanest Laps</h3>
		<div class="iracing-table-wrap">
			<table class="iracing-table">
				<thead>
					<tr>
						<th>Track</th>
						<th>Clean %</th>
						<th>Laps</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $clean_tracks as $track ) : ?>
					<tr>
						<td><?php echo iracing_get( $track, 'track_name' ); ?></td>
						<td><?php echo iracing_get( $track, 'clean_pct' ); ?></td>
						<td><?php echo iracing_get( $track, 'laps' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php endif; ?>

	<!-- ── Recent Tracks ── -->
	<?php if ( ! empty( $recent_tracks ) ) : ?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">Recent Tracks</h3>
		<div class="iracing-table-wrap">
			<table class="iracing-table">
				<thead>
					<tr>
						<th>Track</th>
						<th>Last Driven</th>
						<th>Laps</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $recent_tracks as $track ) : ?>
					<tr>
						<td><?php echo iracing_get( $track, 'track_name' ); ?></td>
						<td><?php echo iracing_get( $track, 'last_driven' ); ?></td>
						<td><?php echo iracing_get( $track, 'laps' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php endif; ?>

	<!-- ── Fastest Laps by Track ── -->
	<?php if ( ! empty( $fastest_by_track ) ) : ?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">Fastest Laps by Track</h3>
		<div class="iracing-table-wrap">
			<table class="iracing-table">
				<thead>
					<tr>
						<th>Track</th>
						<th>Best Lap</th>
						<th>Car</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $fastest_by_track as $entry ) : ?>
					<tr>
						<td><?php echo iracing_get( $entry, 'track_name' ); ?></td>
						<td class="iracing-laptime"><?php echo iracing_get( $entry, 'best_lap' ); ?></td>
						<td><?php echo iracing_get( $entry, 'car_name' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php endif; ?>

	<!-- ── Fastest Laps by Car ── -->
	<?php if ( ! empty( $fastest_by_car ) ) : ?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">Fastest Laps by Car</h3>
		<div class="iracing-table-wrap">
			<table class="iracing-table">
				<thead>
					<tr>
						<th>Car</th>
						<th>Best Lap</th>
						<th>Track</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $fastest_by_car as $entry ) : ?>
					<tr>
						<td><?php echo iracing_get( $entry, 'car_name' ); ?></td>
						<td class="iracing-laptime"><?php echo iracing_get( $entry, 'best_lap' ); ?></td>
						<td><?php echo iracing_get( $entry, 'track_name' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php endif; ?>

	<!-- ── Recent Cars ── -->
	<?php if ( ! empty( $recent_cars ) ) : ?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">Recent Cars</h3>
		<div class="iracing-table-wrap">
			<table class="iracing-table">
				<thead>
					<tr>
						<th>Car</th>
						<th>Last Used</th>
						<th>Laps</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $recent_cars as $car ) : ?>
					<tr>
						<td><?php echo iracing_get( $car, 'car_name' ); ?></td>
						<td><?php echo iracing_get( $car, 'last_used' ); ?></td>
						<td><?php echo iracing_get( $car, 'laps' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php endif; ?>

	<!-- ── Current Season ── -->
	<?php if ( ! empty( $current_season ) ) : ?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">Current Season</h3>
		<div class="iracing-season">
			<div class="iracing-season__series"><?php echo iracing_get( $current_season, 'series_name' ); ?></div>
			<div class="iracing-season__stats">
				<span><strong><?php echo iracing_get( $current_season, 'starts', '0' ); ?></strong> starts</span>
				<span><strong><?php echo iracing_get( $current_season, 'wins', '0' ); ?></strong> wins</span>
				<span><strong><?php echo iracing_get( $current_season, 'points', '0' ); ?></strong> pts</span>
				<?php if ( ! empty( $current_season['division'] ) ) : ?>
					<span>Division <?php echo iracing_get( $current_season, 'division' ); ?></span>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php endif; ?>

	<!-- ── Recent Races ── -->
	<?php if ( ! empty( $recent_races ) ) :
		$races_have_car       = ! empty( array_filter( $recent_races, fn( $r ) => isset( $r['car_name'] ) ) );
		$races_have_incidents = ! empty( array_filter( $recent_races, fn( $r ) => isset( $r['incidents'] ) ) );
	?>
	<div class="iracing-section">
		<h3 class="iracing-section__title">Recent Races</h3>
		<div class="iracing-table-wrap">
			<table class="iracing-table">
				<thead>
					<tr>
						<th>Date</th>
						<th>Series</th>
						<th>Track</th>
						<?php if ( $races_have_car ) : ?><th>Car</th><?php endif; ?>
						<th>Start</th>
						<th>Finish</th>
						<?php if ( $races_have_incidents ) : ?><th>Inc</th><?php endif; ?>
						<th>iRating</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $recent_races as $race ) :
					$irating_change = isset( $race['irating_change'] ) ? (int) $race['irating_change'] : 0;
					$change_class   = $irating_change > 0 ? 'iracing-irating--up' : ( $irating_change < 0 ? 'iracing-irating--down' : '' );
					$change_prefix  = $irating_change > 0 ? '+' : '';
				?>
					<tr>
						<td><?php echo iracing_get( $race, 'date' ); ?></td>
						<td><?php echo iracing_get( $race, 'series_name' ); ?></td>
						<td><?php echo iracing_get( $race, 'track_name' ); ?></td>
						<?php if ( $races_have_car ) : ?>
						<td><?php echo iracing_get( $race, 'car_name' ); ?></td>
						<?php endif; ?>
						<td><?php echo iracing_get( $race, 'start_position' ); ?></td>
						<td><?php echo iracing_get( $race, 'finish_position' ); ?></td>
						<?php if ( $races_have_incidents ) : ?>
						<td><?php echo isset( $race['incidents'] ) ? esc_html( (string) $race['incidents'] ) : '—'; ?></td>
						<?php endif; ?>
						<td>
							<span class="iracing-irating-change <?php echo esc_attr( $change_class ); ?>">
								<?php echo esc_html( $change_prefix . $irating_change ); ?>
							</span>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php endif; ?>

</div><!-- .iracing-dashboard -->
