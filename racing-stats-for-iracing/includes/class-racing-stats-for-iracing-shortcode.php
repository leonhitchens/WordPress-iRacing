<?php
/**
 * Shortcodes for the racing dashboard.
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the current and legacy shortcodes.
 */
class Racing_Stats_For_IRacing_Shortcode {

	/**
	 * Keep the previous shortcode working after the rename.
	 */
	public static function register(): void {
		add_shortcode( 'racing_stats_for_iracing', array( __CLASS__, 'render' ) );
		add_shortcode( 'iracing_stats', array( __CLASS__, 'render' ) );
	}

	/**
	 * Render the racing dashboard via shortcode.
	 *
	 * Usage: [racing_stats_for_iracing] or [iracing_stats]
	 * Optional overrides: [iracing_stats driver_id="123456"]
	 *
	 * @param array|string $atts    Shortcode attributes.
	 * @param string       $content Enclosed content.
	 * @param string       $tag     Shortcode tag.
	 * @return string Result.
	 */
	public static function render( $atts, $content = '', $tag = 'racing_stats_for_iracing' ): string {
		$atts = shortcode_atts(
			array(
				'driver_id' => '',
			),
			is_array( $atts ) ? $atts : array(),
			$tag
		);

		if ( ! empty( $atts['driver_id'] ) ) {
			$atts['driver_id'] = racing_stats_for_iracing_sanitize_driver_id( (string) $atts['driver_id'] );
		}

		return Racing_Stats_For_IRacing_Renderer::render( $atts );
	}
}
