<?php
/**
 * Dashboard template.
 *
 * Expects $data from Garage61_API or fixtures.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$profile          = $data['profile'] ?? array();
$career           = $data['career'] ?? array();
$top_tracks       = $data['top_tracks'] ?? array();
$clean_tracks     = $data['clean_tracks'] ?? array();
$recent_tracks    = $data['recent_tracks'] ?? array();
$recent_cars      = $data['recent_cars'] ?? array();
$fastest_by_track = $data['fastest_by_track'] ?? array();
$fastest_by_car   = $data['fastest_by_car'] ?? array();
$track_breakdown  = $data['track_breakdown'] ?? $top_tracks;
$car_breakdown    = $data['car_breakdown'] ?? array();
$series_breakdown = $data['series_breakdown'] ?? array();
$activity_days    = $data['activity_days'] ?? array();
$current_season   = $data['current_season'] ?? array();
$recent_races     = $data['recent_races'] ?? array();
$irating_history  = $data['irating_history'] ?? array();
$sr_history       = $data['sr_history'] ?? array();
$safety_ratings   = $profile['safety_ratings'] ?? array();
$is_stale         = ! empty( $data['stale'] );
$is_fixture       = ! empty( $data['fixture'] );

$license_color_map = array(
	'R'  => '#C24100',
	'D'  => '#C05621',
	'C'  => '#B7791F',
	'B'  => '#2F855A',
	'A'  => '#2B6CB0',
	'P'  => '#6B46C1',
	'WC' => '#975A16',
);

$ir_values = array();
foreach ( $irating_history as $point ) {
	$ir_values[] = isset( $point['irating'] ) ? (float) $point['irating'] : 0;
}
$sr_values = array();
foreach ( $sr_history as $point ) {
	$sr_values[] = isset( $point['rating'] ) ? (float) $point['rating'] : 0;
}

$races_have_car       = ! empty( array_filter( $recent_races, static fn( $r ) => ! empty( $r['car_name'] ) ) );
$races_have_incidents = ! empty( array_filter( $recent_races, static fn( $r ) => isset( $r['incidents'] ) ) );
$races_have_pos       = ! empty( array_filter( $recent_races, static fn( $r ) => isset( $r['finish_position'] ) && '' !== (string) $r['finish_position'] ) );
$races_have_delta     = ! empty( array_filter( $recent_races, static fn( $r ) => isset( $r['irating_change'] ) ) );
$races_have_laps      = ! empty( array_filter( $recent_races, static fn( $r ) => isset( $r['laps'] ) ) );
$license_count        = count( $safety_ratings );
$pair_clean_best      = ! empty( $clean_tracks ) && ! empty( $fastest_by_track );
$pair_recent          = ! empty( $recent_tracks ) && ! empty( $recent_cars );

$stat_cards = array();
foreach ( array(
	'starts'        => __( 'Starts', 'iracing-racing-stats' ),
	'laps'          => __( 'Laps', 'iracing-racing-stats' ),
	'time_on_track' => __( 'Time on track', 'iracing-racing-stats' ),
	'clean_pct'     => __( 'Clean laps', 'iracing-racing-stats' ),
	'practice_time' => __( 'Practice', 'iracing-racing-stats' ),
	'race_time'     => __( 'Racing', 'iracing-racing-stats' ),
	'wins'          => __( 'Wins', 'iracing-racing-stats' ),
	'win_pct'       => __( 'Win %', 'iracing-racing-stats' ),
	'top5'          => __( 'Top 5s', 'iracing-racing-stats' ),
	'incidents'     => __( 'Incidents', 'iracing-racing-stats' ),
	'inc_per_race'  => __( 'Inc / race', 'iracing-racing-stats' ),
	'active_days'   => __( 'Active days', 'iracing-racing-stats' ),
) as $key => $label ) {
	if ( isset( $career[ $key ] ) && '' !== (string) $career[ $key ] ) {
		$stat_cards[] = array(
			'value' => (string) $career[ $key ],
			'label' => $label,
		);
	}
}
?>
<section class="iracing-dashboard" aria-label="<?php esc_attr_e( 'iRacing statistics', 'iracing-racing-stats' ); ?>">
	<?php if ( $is_fixture ) : ?>
		<p class="iracing-fixture-banner"><?php esc_html_e( 'Sample data for preview. These numbers are fictional.', 'iracing-racing-stats' ); ?></p>
	<?php endif; ?>

	<header class="iracing-hero">
		<div class="iracing-hero__copy">
			<p class="iracing-kicker"><?php esc_html_e( 'Driver', 'iracing-racing-stats' ); ?></p>
			<h2 class="iracing-hero__name"><?php echo esc_html( $profile['display_name'] ?? __( 'Driver', 'iracing-racing-stats' ) ); ?></h2>
			<?php if ( $is_stale ) : ?>
				<p class="iracing-stale"><?php esc_html_e( 'Showing the last saved stats while a refresh runs.', 'iracing-racing-stats' ); ?></p>
			<?php endif; ?>
		</div>
		<div class="iracing-hero__rating">
			<p class="iracing-kicker"><?php esc_html_e( 'iRating', 'iracing-racing-stats' ); ?></p>
			<p class="iracing-hero__ir"><?php echo esc_html( isset( $profile['irating'] ) ? number_format_i18n( (int) $profile['irating'] ) : IRacing_Stats_Renderer::missing_label() ); ?></p>
		</div>
	</header>

	<?php if ( ! empty( $safety_ratings ) ) : ?>
		<ul class="iracing-licenses" data-count="<?php echo esc_attr( (string) $license_count ); ?>">
			<?php foreach ( $safety_ratings as $sr ) : ?>
				<?php
				$sr_class = strtoupper( (string) ( $sr['class'] ?? 'R' ) );
				$sr_color = $license_color_map[ $sr_class ] ?? '#14171F';
				?>
				<li class="iracing-license" style="--license-color: <?php echo esc_attr( $sr_color ); ?>">
					<span class="iracing-license__class"><?php echo esc_html( $sr_class ); ?></span>
					<span class="iracing-license__meta">
						<span class="iracing-license__cat"><?php echo esc_html( $sr['category'] ?? '' ); ?></span>
						<span class="iracing-license__sr"><?php echo esc_html( (string) ( $sr['rating'] ?? '' ) ); ?> SR</span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( ! empty( $stat_cards ) ) : ?>
		<div class="iracing-stats-grid">
			<?php foreach ( $stat_cards as $card ) : ?>
				<div class="iracing-stat-card">
					<div class="iracing-stat-card__value"><?php echo esc_html( $card['value'] ); ?></div>
					<div class="iracing-stat-card__label"><?php echo esc_html( $card['label'] ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( count( $ir_values ) > 1 || count( $sr_values ) > 1 ) : ?>
		<div class="iracing-charts iracing-lazy">
			<?php if ( count( $ir_values ) > 1 ) : ?>
				<figure class="iracing-panel">
					<figcaption class="iracing-section__title"><?php esc_html_e( 'iRating over time', 'iracing-racing-stats' ); ?></figcaption>
					<?php echo IRacing_Stats_Renderer::svg_line( $ir_values, __( 'iRating history', 'iracing-racing-stats' ), '#FF5A0A' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<details class="iracing-chart-table">
						<summary><?php esc_html_e( 'View iRating data', 'iracing-racing-stats' ); ?></summary>
						<table>
							<thead><tr><th><?php esc_html_e( 'Date', 'iracing-racing-stats' ); ?></th><th><?php esc_html_e( 'iRating', 'iracing-racing-stats' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $irating_history as $point ) : ?>
								<tr>
									<td class="iracing-date"><?php echo esc_html( IRacing_Stats_Renderer::format_date( $point['date'] ?? '' ) ); ?></td>
									<td><?php echo esc_html( isset( $point['irating'] ) ? (string) $point['irating'] : '' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</details>
				</figure>
			<?php endif; ?>
			<?php if ( count( $sr_values ) > 1 ) : ?>
				<figure class="iracing-panel">
					<figcaption class="iracing-section__title"><?php esc_html_e( 'Safety rating over time', 'iracing-racing-stats' ); ?></figcaption>
					<?php echo IRacing_Stats_Renderer::svg_line( $sr_values, __( 'Safety rating history', 'iracing-racing-stats' ), '#2B6CB0' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<details class="iracing-chart-table">
						<summary><?php esc_html_e( 'View safety rating data', 'iracing-racing-stats' ); ?></summary>
						<table>
							<thead><tr><th><?php esc_html_e( 'Date', 'iracing-racing-stats' ); ?></th><th><?php esc_html_e( 'SR', 'iracing-racing-stats' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $sr_history as $point ) : ?>
								<tr>
									<td class="iracing-date"><?php echo esc_html( IRacing_Stats_Renderer::format_date( $point['date'] ?? '' ) ); ?></td>
									<td><?php echo esc_html( isset( $point['rating'] ) ? (string) $point['rating'] : '' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</details>
				</figure>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $activity_days ) ) : ?>
		<figure class="iracing-panel iracing-lazy">
			<figcaption class="iracing-section__title"><?php esc_html_e( 'Last 30 days on track', 'iracing-racing-stats' ); ?></figcaption>
			<?php echo IRacing_Stats_Renderer::svg_bars( $activity_days ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</figure>
	<?php endif; ?>

	<div class="iracing-split">
		<?php if ( ! empty( $track_breakdown ) ) : ?>
			<div class="iracing-panel">
				<h3 class="iracing-section__title"><?php esc_html_e( 'Tracks', 'iracing-racing-stats' ); ?></h3>
				<ul class="iracing-share-list">
					<?php foreach ( $track_breakdown as $row ) : ?>
						<li>
							<div class="iracing-share-list__top">
								<span><?php echo esc_html( $row['name'] ?? $row['track_name'] ?? '' ); ?></span>
								<span><?php echo esc_html( $row['time_on_track'] ?? '' ); ?></span>
							</div>
							<div class="iracing-share-bar" aria-hidden="true"><span style="width: <?php echo esc_attr( (string) (int) ( $row['share'] ?? 0 ) ); ?>%"></span></div>
							<p class="iracing-share-list__meta"><?php echo esc_html( (string) ( $row['laps'] ?? 0 ) ); ?> <?php esc_html_e( 'laps', 'iracing-racing-stats' ); ?><?php echo isset( $row['share'] ) ? ' · ' . esc_html( (string) $row['share'] ) . '%' : ''; ?></p>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $car_breakdown ) ) : ?>
			<div class="iracing-panel">
				<h3 class="iracing-section__title"><?php esc_html_e( 'Cars', 'iracing-racing-stats' ); ?></h3>
				<ul class="iracing-share-list">
					<?php foreach ( $car_breakdown as $row ) : ?>
						<li>
							<div class="iracing-share-list__top">
								<span><?php echo esc_html( $row['name'] ?? '' ); ?></span>
								<span><?php echo esc_html( $row['time_on_track'] ?? '' ); ?></span>
							</div>
							<div class="iracing-share-bar" aria-hidden="true"><span style="width: <?php echo esc_attr( (string) (int) ( $row['share'] ?? 0 ) ); ?>%"></span></div>
							<p class="iracing-share-list__meta"><?php echo esc_html( (string) ( $row['laps'] ?? 0 ) ); ?> <?php esc_html_e( 'laps', 'iracing-racing-stats' ); ?><?php echo isset( $row['share'] ) ? ' · ' . esc_html( (string) $row['share'] ) . '%' : ''; ?></p>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $series_breakdown ) ) : ?>
		<div class="iracing-panel">
			<h3 class="iracing-section__title"><?php esc_html_e( 'Series', 'iracing-racing-stats' ); ?></h3>
			<ul class="iracing-share-list iracing-share-list--compact">
				<?php foreach ( $series_breakdown as $row ) : ?>
					<li>
						<div class="iracing-share-list__top">
							<span><?php echo esc_html( $row['name'] ?? '' ); ?></span>
							<span><?php echo esc_html( (string) ( $row['starts'] ?? 0 ) ); ?> <?php esc_html_e( 'starts', 'iracing-racing-stats' ); ?></span>
						</div>
						<div class="iracing-share-bar" aria-hidden="true"><span style="width: <?php echo esc_attr( (string) (int) ( $row['share'] ?? 0 ) ); ?>%"></span></div>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $recent_races ) ) : ?>
		<div class="iracing-panel">
			<h3 class="iracing-section__title"><?php esc_html_e( 'Recent races', 'iracing-racing-stats' ); ?></h3>
			<div class="iracing-table-wrap">
				<table class="iracing-table iracing-table--races">
					<caption class="screen-reader-text"><?php esc_html_e( 'Recent race results', 'iracing-racing-stats' ); ?></caption>
					<colgroup>
						<col class="iracing-col-date" />
						<col class="iracing-col-main" />
						<col class="iracing-col-main" />
						<?php if ( $races_have_car ) : ?><col class="iracing-col-main" /><?php endif; ?>
						<?php if ( $races_have_pos ) : ?><col class="iracing-col-num" /><col class="iracing-col-num" /><?php endif; ?>
						<?php if ( $races_have_laps ) : ?><col class="iracing-col-num" /><?php endif; ?>
						<?php if ( $races_have_incidents ) : ?><col class="iracing-col-num" /><?php endif; ?>
						<?php if ( $races_have_delta ) : ?><col class="iracing-col-num" /><?php endif; ?>
					</colgroup>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Date', 'iracing-racing-stats' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Series', 'iracing-racing-stats' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Track', 'iracing-racing-stats' ); ?></th>
							<?php if ( $races_have_car ) : ?><th scope="col"><?php esc_html_e( 'Car', 'iracing-racing-stats' ); ?></th><?php endif; ?>
							<?php if ( $races_have_pos ) : ?><th scope="col" class="iracing-num"><?php esc_html_e( 'Start', 'iracing-racing-stats' ); ?></th><th scope="col" class="iracing-num"><?php esc_html_e( 'Finish', 'iracing-racing-stats' ); ?></th><?php endif; ?>
							<?php if ( $races_have_laps ) : ?><th scope="col" class="iracing-num"><?php esc_html_e( 'Laps', 'iracing-racing-stats' ); ?></th><?php endif; ?>
							<?php if ( $races_have_incidents ) : ?><th scope="col" class="iracing-num"><?php esc_html_e( 'Inc', 'iracing-racing-stats' ); ?></th><?php endif; ?>
							<?php if ( $races_have_delta ) : ?><th scope="col" class="iracing-num"><?php esc_html_e( 'iRating', 'iracing-racing-stats' ); ?></th><?php endif; ?>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $recent_races as $race ) : ?>
						<?php
						$delta  = isset( $race['irating_change'] ) ? (int) $race['irating_change'] : 0;
						$dcls   = $delta > 0 ? 'iracing-delta--up' : ( $delta < 0 ? 'iracing-delta--down' : '' );
						$series = IRacing_Stats_Renderer::series_label( $race );
						?>
						<tr>
							<td class="iracing-date" data-label="<?php esc_attr_e( 'Date', 'iracing-racing-stats' ); ?>"><?php echo esc_html( IRacing_Stats_Renderer::format_date( $race['date'] ?? '' ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Series', 'iracing-racing-stats' ); ?>"><?php echo $series['muted'] ? '<span class="iracing-muted">' . esc_html( $series['text'] ) . '</span>' : esc_html( $series['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td data-label="<?php esc_attr_e( 'Track', 'iracing-racing-stats' ); ?>"><?php echo esc_html( IRacing_Stats_Renderer::display_text( $race['track_name'] ?? '' ) ); ?></td>
							<?php if ( $races_have_car ) : ?><td data-label="<?php esc_attr_e( 'Car', 'iracing-racing-stats' ); ?>"><?php echo esc_html( IRacing_Stats_Renderer::display_text( $race['car_name'] ?? '' ) ); ?></td><?php endif; ?>
							<?php if ( $races_have_pos ) : ?>
								<td class="iracing-num" data-label="<?php esc_attr_e( 'Start', 'iracing-racing-stats' ); ?>"><?php echo esc_html( isset( $race['start_position'] ) && '' !== (string) $race['start_position'] ? (string) $race['start_position'] : IRacing_Stats_Renderer::missing_label() ); ?></td>
								<td class="iracing-num" data-label="<?php esc_attr_e( 'Finish', 'iracing-racing-stats' ); ?>"><?php echo esc_html( isset( $race['finish_position'] ) && '' !== (string) $race['finish_position'] ? (string) $race['finish_position'] : IRacing_Stats_Renderer::missing_label() ); ?></td>
							<?php endif; ?>
							<?php if ( $races_have_laps ) : ?><td class="iracing-num" data-label="<?php esc_attr_e( 'Laps', 'iracing-racing-stats' ); ?>"><?php echo esc_html( isset( $race['laps'] ) ? (string) $race['laps'] : IRacing_Stats_Renderer::missing_label() ); ?></td><?php endif; ?>
							<?php if ( $races_have_incidents ) : ?><td class="iracing-num" data-label="<?php esc_attr_e( 'Inc', 'iracing-racing-stats' ); ?>"><?php echo esc_html( isset( $race['incidents'] ) ? (string) $race['incidents'] : IRacing_Stats_Renderer::missing_label() ); ?></td><?php endif; ?>
							<?php if ( $races_have_delta ) : ?>
								<td class="iracing-num" data-label="<?php esc_attr_e( 'iRating', 'iracing-racing-stats' ); ?>"><span class="iracing-delta <?php echo esc_attr( $dcls ); ?>"><?php echo esc_html( ( $delta > 0 ? '+' : '' ) . $delta ); ?></span></td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $clean_tracks ) || ! empty( $fastest_by_track ) ) : ?>
	<div class="<?php echo $pair_clean_best ? 'iracing-split' : 'iracing-stack'; ?>">
		<?php if ( ! empty( $clean_tracks ) ) : ?>
			<div class="iracing-panel">
				<h3 class="iracing-section__title"><?php esc_html_e( 'Cleanest tracks', 'iracing-racing-stats' ); ?></h3>
				<div class="iracing-table-wrap">
					<table class="iracing-table iracing-table--stats">
						<colgroup><col class="iracing-col-main" /><col class="iracing-col-num" /><col class="iracing-col-num" /></colgroup>
						<thead><tr><th><?php esc_html_e( 'Track', 'iracing-racing-stats' ); ?></th><th class="iracing-num"><?php esc_html_e( 'Clean', 'iracing-racing-stats' ); ?></th><th class="iracing-num"><?php esc_html_e( 'Laps', 'iracing-racing-stats' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $clean_tracks as $track ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Track', 'iracing-racing-stats' ); ?>"><?php echo esc_html( $track['track_name'] ?? '' ); ?></td>
								<td class="iracing-num" data-label="<?php esc_attr_e( 'Clean', 'iracing-racing-stats' ); ?>"><?php echo esc_html( $track['clean_pct'] ?? '' ); ?></td>
								<td class="iracing-num" data-label="<?php esc_attr_e( 'Laps', 'iracing-racing-stats' ); ?>"><?php echo esc_html( (string) ( $track['laps'] ?? '' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $fastest_by_track ) ) : ?>
			<div class="iracing-panel">
				<h3 class="iracing-section__title"><?php esc_html_e( 'Best laps', 'iracing-racing-stats' ); ?></h3>
				<div class="iracing-table-wrap">
					<table class="iracing-table iracing-table--stats">
						<colgroup><col class="iracing-col-main" /><col class="iracing-col-num" /><col class="iracing-col-main" /></colgroup>
						<thead><tr><th><?php esc_html_e( 'Track', 'iracing-racing-stats' ); ?></th><th class="iracing-num"><?php esc_html_e( 'Lap', 'iracing-racing-stats' ); ?></th><th><?php esc_html_e( 'Car', 'iracing-racing-stats' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $fastest_by_track as $entry ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Track', 'iracing-racing-stats' ); ?>"><?php echo esc_html( $entry['track_name'] ?? '' ); ?></td>
								<td class="iracing-laptime iracing-num" data-label="<?php esc_attr_e( 'Lap', 'iracing-racing-stats' ); ?>"><?php echo esc_html( IRacing_Stats_Renderer::display_text( $entry['best_lap'] ?? '' ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Car', 'iracing-racing-stats' ); ?>"><?php echo esc_html( $entry['car_name'] ?? '' ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<?php if ( ! empty( $fastest_by_car ) ) : ?>
		<div class="iracing-panel">
			<h3 class="iracing-section__title"><?php esc_html_e( 'Best laps by car', 'iracing-racing-stats' ); ?></h3>
			<div class="iracing-table-wrap">
				<table class="iracing-table iracing-table--stats">
					<colgroup><col class="iracing-col-main" /><col class="iracing-col-num" /><col class="iracing-col-main" /></colgroup>
					<thead><tr><th><?php esc_html_e( 'Car', 'iracing-racing-stats' ); ?></th><th class="iracing-num"><?php esc_html_e( 'Lap', 'iracing-racing-stats' ); ?></th><th><?php esc_html_e( 'Track', 'iracing-racing-stats' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $fastest_by_car as $entry ) : ?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Car', 'iracing-racing-stats' ); ?>"><?php echo esc_html( $entry['car_name'] ?? '' ); ?></td>
							<td class="iracing-laptime iracing-num" data-label="<?php esc_attr_e( 'Lap', 'iracing-racing-stats' ); ?>"><?php echo esc_html( IRacing_Stats_Renderer::display_text( $entry['best_lap'] ?? '' ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Track', 'iracing-racing-stats' ); ?>"><?php echo esc_html( $entry['track_name'] ?? '' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $recent_tracks ) || ! empty( $recent_cars ) ) : ?>
	<div class="<?php echo $pair_recent ? 'iracing-split' : 'iracing-stack'; ?>">
		<?php if ( ! empty( $recent_tracks ) ) : ?>
			<div class="iracing-panel">
				<h3 class="iracing-section__title"><?php esc_html_e( 'Recent tracks', 'iracing-racing-stats' ); ?></h3>
				<div class="iracing-table-wrap">
					<table class="iracing-table iracing-table--stats">
						<colgroup><col class="iracing-col-main" /><col class="iracing-col-date" /><col class="iracing-col-num" /></colgroup>
						<thead><tr><th><?php esc_html_e( 'Track', 'iracing-racing-stats' ); ?></th><th><?php esc_html_e( 'Last driven', 'iracing-racing-stats' ); ?></th><th class="iracing-num"><?php esc_html_e( 'Laps', 'iracing-racing-stats' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $recent_tracks as $track ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Track', 'iracing-racing-stats' ); ?>"><?php echo esc_html( $track['track_name'] ?? '' ); ?></td>
								<td class="iracing-date" data-label="<?php esc_attr_e( 'Last driven', 'iracing-racing-stats' ); ?>"><?php echo esc_html( IRacing_Stats_Renderer::format_date( $track['last_driven'] ?? '' ) ); ?></td>
								<td class="iracing-num" data-label="<?php esc_attr_e( 'Laps', 'iracing-racing-stats' ); ?>"><?php echo esc_html( (string) ( $track['laps'] ?? '' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>
		<?php if ( ! empty( $recent_cars ) ) : ?>
			<div class="iracing-panel">
				<h3 class="iracing-section__title"><?php esc_html_e( 'Recent cars', 'iracing-racing-stats' ); ?></h3>
				<div class="iracing-table-wrap">
					<table class="iracing-table iracing-table--stats">
						<colgroup><col class="iracing-col-main" /><col class="iracing-col-date" /><col class="iracing-col-num" /></colgroup>
						<thead><tr><th><?php esc_html_e( 'Car', 'iracing-racing-stats' ); ?></th><th><?php esc_html_e( 'Last used', 'iracing-racing-stats' ); ?></th><th class="iracing-num"><?php esc_html_e( 'Laps', 'iracing-racing-stats' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $recent_cars as $car ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Car', 'iracing-racing-stats' ); ?>"><?php echo esc_html( $car['car_name'] ?? '' ); ?></td>
								<td class="iracing-date" data-label="<?php esc_attr_e( 'Last used', 'iracing-racing-stats' ); ?>"><?php echo esc_html( IRacing_Stats_Renderer::format_date( $car['last_used'] ?? '' ) ); ?></td>
								<td class="iracing-num" data-label="<?php esc_attr_e( 'Laps', 'iracing-racing-stats' ); ?>"><?php echo esc_html( (string) ( $car['laps'] ?? '' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<?php if ( ! empty( $current_season ) ) : ?>
		<div class="iracing-panel iracing-season">
			<div class="iracing-season__series"><?php echo esc_html( $current_season['series_name'] ?? '' ); ?></div>
			<div class="iracing-season__stats">
				<span><strong><?php echo esc_html( (string) ( $current_season['starts'] ?? '0' ) ); ?></strong> <?php esc_html_e( 'starts', 'iracing-racing-stats' ); ?></span>
				<span><strong><?php echo esc_html( (string) ( $current_season['wins'] ?? '0' ) ); ?></strong> <?php esc_html_e( 'wins', 'iracing-racing-stats' ); ?></span>
			</div>
		</div>
	<?php endif; ?>
</section>
