<?php
/**
 * Front-end renderer for the racing dashboard.
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Racing Stats For IRacing Renderer.
 */
class Racing_Stats_For_IRacing_Renderer {

	/**
	 * Render dashboard, loading, empty, or admin notice markup.
	 *
	 * @param array $atts Shortcode/block attributes.
	 * @return string Result.
	 */
	public static function render( array $atts = array() ): string {
		$driver_id = ! empty( $atts['driver_id'] )
			? racing_stats_for_iracing_sanitize_driver_id( (string) $atts['driver_id'] )
			: Racing_Stats_For_IRacing_Options::get_driver_id();
		$api_key   = Racing_Stats_For_IRacing_Options::get_api_key();

		if ( Racing_Stats_For_IRacing_Fixtures::enabled() ) {
			return self::dashboard_html( Racing_Stats_For_IRacing_Fixtures::dashboard() );
		}

		if ( ! $driver_id || ! $api_key ) {
			if ( current_user_can( 'manage_options' ) ) {
				return self::notice(
					sprintf(
						/* translators: %s: settings URL */
						__( 'Racing Stats: add your Garage61 token and Driver ID in <a href="%s">Settings → Racing Stats</a>.', 'racing-stats-for-iracing' ),
						esc_url( admin_url( 'options-general.php?page=racing-stats-for-iracing' ) )
					)
				);
			}
			return self::empty_state( __( 'Racing stats are not available yet.', 'racing-stats-for-iracing' ) );
		}

		$api    = new Racing_Stats_For_IRacing_API( $api_key, $driver_id );
		$cached = $api->get_cached_dashboard();

		if ( is_array( $cached ) ) {
			$html = self::dashboard_html( $cached );
			if ( ! empty( $cached['stale'] ) ) {
				$html = self::wrap_refresh( $html, $driver_id );
			}
			return $html;
		}

		return self::loading_state( $driver_id );
	}

	/**
	 * Render the dashboard template.
	 *
	 * @param array $data Dashboard payload.
	 * @return string Result.
	 */
	public static function dashboard_html( array $data ): string {
		ob_start();
		require_once RACING_STATS_FOR_IRACING_DIR . 'templates/dashboard.php';
		racing_stats_for_iracing_include_dashboard( $data );
		return (string) ob_get_clean();
	}

	/**
	 * Format a stored ISO date or timestamp for display.
	 * Uses the site timezone. Never returns ISO or an em dash.
	 *
	 * @param mixed $raw Parameter.
	 * @return string Result.
	 */
	public static function format_date( $raw ): string {
		$raw = is_string( $raw ) || is_numeric( $raw ) ? trim( (string) $raw ) : '';
		if ( '' === $raw ) {
			return self::missing_label();
		}

		$tz = wp_timezone();
		try {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
				$dt = new DateTimeImmutable( $raw . ' 12:00:00', $tz );
			} elseif ( is_numeric( $raw ) ) {
				$ts = (int) $raw;
				if ( $ts > 10000000000 ) {
					$ts = (int) round( $ts / 1000 );
				}
				$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
			} else {
				$dt = new DateTimeImmutable( $raw, $tz );
			}
		} catch ( Exception $e ) {
			return self::missing_label();
		}

		return wp_date( 'M j, Y', $dt->getTimestamp(), $tz );
	}

	/**
	 * Missing label.
	 *
	 * @return string Result.
	 */
	public static function missing_label(): string {
		return __( 'Not listed', 'racing-stats-for-iracing' );
	}

	/**
	 * Series name, or a muted fallback when the API left it blank.
	 *
	 * @param array $race Race row.
	 * @return array Result.
	 */
	public static function series_label( array $race ): array {
		$name = trim( (string) ( $race['series_name'] ?? '' ) );
		if ( '' !== $name ) {
			return array(
				'text'  => $name,
				'muted' => false,
			);
		}

		$type = (int) ( $race['event_type'] ?? 0 );
		if ( 2 === $type ) {
			$text = __( 'Practice', 'racing-stats-for-iracing' );
		} elseif ( in_array( $type, array( 3, 4, 5 ), true ) ) {
			$text = __( 'Hosted', 'racing-stats-for-iracing' );
		} else {
			$text = self::missing_label();
		}

		return array(
			'text'  => $text,
			'muted' => true,
		);
	}

	/**
	 * Display text.
	 *
	 * @param mixed $value Parameter.
	 * @return string Result.
	 */
	public static function display_text( $value ): string {
		$text = trim( (string) $value );
		return '' === $text ? self::missing_label() : $text;
	}

	/**
	 * Loading state.
	 *
	 * @param string $driver_id Parameter.
	 * @return string Result.
	 */
	public static function loading_state( string $driver_id ): string {
		ob_start();
		?>
		<div class="iracing-dashboard iracing-dashboard--loading" data-iracing-load="1" data-driver-id="<?php echo esc_attr( $driver_id ); ?>" aria-busy="true" aria-live="polite">
			<p class="iracing-kicker"><?php esc_html_e( 'On track', 'racing-stats-for-iracing' ); ?></p>
			<p class="iracing-loading__title"><?php esc_html_e( 'Loading racing stats…', 'racing-stats-for-iracing' ); ?></p>
			<div class="iracing-skeleton" aria-hidden="true">
				<span></span><span></span><span></span>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Empty state.
	 *
	 * @param string $message Parameter.
	 * @return string Result.
	 */
	public static function empty_state( string $message ): string {
		return '<div class="iracing-dashboard iracing-dashboard--empty" role="status"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Notice.
	 *
	 * @param string $html Parameter.
	 * @return string Result.
	 */
	public static function notice( string $html ): string {
		return '<div class="iracing-stats-notice">' . wp_kses_post( $html ) . '</div>';
	}

	/**
	 * Wrap refresh.
	 *
	 * @param string $html Parameter.
	 * @param string $driver_id Parameter.
	 * @return string Result.
	 */
	private static function wrap_refresh( string $html, string $driver_id ): string {
		return '<div class="iracing-dashboard-shell" data-iracing-load="1" data-driver-id="' . esc_attr( $driver_id ) . '">' . $html . '</div>';
	}

	/**
	 * Inline SVG sparkline / line chart.
	 *
	 * @param array  $points Array of numeric values in date order.
	 * @param string $label  Accessible name.
	 * @param string $color  Stroke color.
	 * @return string Result.
	 */
	public static function svg_line( array $points, string $label, string $color = '#FF5A0A' ): string {
		$values = array_values( array_map( 'floatval', $points ) );
		if ( count( $values ) < 2 ) {
			return '';
		}
		$w      = 640;
		$h      = 180;
		$pad_x  = 8;
		$pad_y  = 12;
		$min    = min( $values );
		$max    = max( $values );
		$span   = ( $max - $min ) ? ( $max - $min ) : 1;
		$n      = count( $values );
		$coords = array();
		foreach ( $values as $i => $value ) {
			$x        = $pad_x + ( $i / ( $n - 1 ) ) * ( $w - 2 * $pad_x );
			$y        = $h - $pad_y - ( ( $value - $min ) / $span ) * ( $h - 2 * $pad_y );
			$coords[] = round( $x, 2 ) . ',' . round( $y, 2 );
		}
		$polyline = implode( ' ', $coords );
		$area     = $pad_x . ',' . ( $h - $pad_y ) . ' ' . $polyline . ' ' . ( $w - $pad_x ) . ',' . ( $h - $pad_y );

		return sprintf(
			'<svg class="iracing-chart" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d" role="img" aria-label="%3$s" preserveAspectRatio="none"><polygon points="%4$s" fill="%5$s" opacity="0.14"></polygon><polyline points="%6$s" fill="none" stroke="%5$s" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"></polyline></svg>',
			$w,
			$h,
			esc_attr( $label ),
			esc_attr( $area ),
			esc_attr( $color ),
			esc_attr( $polyline )
		);
	}

	/**
	 * Daily activity bars.
	 *
	 * @param array $days Array of { date, seconds }.
	 * @return string Result.
	 */
	public static function svg_bars( array $days ): string {
		if ( empty( $days ) ) {
			return '';
		}
		$max = 1;
		foreach ( $days as $day ) {
			$max = max( $max, (int) ( $day['seconds'] ?? 0 ) );
		}
		$n     = count( $days );
		$w     = 640;
		$h     = 120;
		$gap   = 3;
		$bar_w = ( $w - ( $gap * ( $n - 1 ) ) ) / $n;
		$rects = '';
		foreach ( $days as $i => $day ) {
			$seconds = (int) ( $day['seconds'] ?? 0 );
			$bh      = $seconds > 0 ? max( 4, ( $seconds / $max ) * ( $h - 8 ) ) : 2;
			$x       = $i * ( $bar_w + $gap );
			$y       = $h - $bh;
			$fill    = $seconds > 0 ? '#FF5A0A' : '#E8D9C8';
			$title   = sprintf(
				'%s: %s',
				$day['date'] ?? '',
				$seconds ? gmdate( 'G\h i\m', $seconds ) : '0m'
			);
			$rects  .= sprintf(
				'<rect x="%s" y="%s" width="%s" height="%s" rx="2" fill="%s"><title>%s</title></rect>',
				esc_attr( (string) round( $x, 2 ) ),
				esc_attr( (string) round( $y, 2 ) ),
				esc_attr( (string) round( $bar_w, 2 ) ),
				esc_attr( (string) round( $bh, 2 ) ),
				esc_attr( $fill ),
				esc_html( $title )
			);
		}
		return '<svg class="iracing-bars" width="' . (int) $w . '" height="' . (int) $h . '" viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" role="img" aria-label="' . esc_attr__( 'Time on track over the last 30 days', 'racing-stats-for-iracing' ) . '" preserveAspectRatio="none">' . $rects . '</svg>';
	}
}
