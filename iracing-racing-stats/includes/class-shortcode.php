<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IRacing_Shortcode {

	public static function register(): void {
		add_shortcode( 'iracing_stats', array( __CLASS__, 'render' ) );
	}

	/**
	 * Render the racing dashboard via shortcode.
	 *
	 * Usage: [iracing_stats]
	 * Optional overrides: [iracing_stats driver_id="123456"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'driver_id' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'iracing_stats'
		);

		return IRacing_Stats_Renderer::render( $atts );
	}
}
