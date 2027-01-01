<?php
/**
 * Public REST endpoint used to refresh the dashboard without blocking page load.
 * Never returns credentials.
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end dashboard refresh route.
 */
class Racing_Stats_For_IRacing_REST {

	/**
	 * Register the public dashboard route.
	 */
	public static function register(): void {
		register_rest_route(
			'racing-stats-for-iracing/v1',
			'/dashboard',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_dashboard' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
				'args'                => array(
					'driver_id' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'racing_stats_for_iracing_sanitize_driver_id',
					),
				),
			)
		);
	}

	/**
	 * Allow the same public dashboard the page already shows, with a REST nonce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool Result.
	 */
	public static function permission_check( WP_REST_Request $request ): bool {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! is_string( $nonce ) || '' === $nonce ) {
			$nonce = (string) $request->get_param( '_wpnonce' );
		}
		return (bool) wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * Return dashboard HTML for the loading state.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response Result.
	 */
	public static function get_dashboard( WP_REST_Request $request ): WP_REST_Response {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$rlkey = 'racing_stats_for_iracing_rl_' . md5( $ip );
		$hits  = (int) get_transient( $rlkey );
		if ( $hits > 30 ) {
			return new WP_REST_Response(
				array(
					'html'  => Racing_Stats_For_IRacing_Renderer::empty_state( __( 'Racing stats are refreshing. Please try again in a minute.', 'racing-stats-for-iracing' ) ),
					'stale' => true,
				),
				429
			);
		}
		set_transient( $rlkey, $hits + 1, MINUTE_IN_SECONDS );

		$saved_driver = Racing_Stats_For_IRacing_Options::get_driver_id();
		$driver_id    = $request->get_param( 'driver_id' );
		$driver_id    = $driver_id ? racing_stats_for_iracing_sanitize_driver_id( (string) $driver_id ) : $saved_driver;
		if ( $saved_driver && $driver_id && $driver_id !== $saved_driver && ! current_user_can( 'manage_options' ) ) {
			$driver_id = $saved_driver;
		}
		$api_key = Racing_Stats_For_IRacing_Options::get_api_key();

		if ( Racing_Stats_For_IRacing_Fixtures::enabled() ) {
			$data = Racing_Stats_For_IRacing_Fixtures::dashboard();
			return new WP_REST_Response(
				array(
					'html'  => Racing_Stats_For_IRacing_Renderer::dashboard_html( $data ),
					'stale' => false,
				),
				200
			);
		}

		if ( ! $driver_id || ! $api_key ) {
			return new WP_REST_Response(
				array(
					'html'  => Racing_Stats_For_IRacing_Renderer::empty_state( __( 'Racing stats are not available yet.', 'racing-stats-for-iracing' ) ),
					'stale' => false,
				),
				200
			);
		}

		$api  = new Racing_Stats_For_IRacing_API( $api_key, $driver_id );
		$data = $api->get_dashboard_data( true );

		if ( is_wp_error( $data ) ) {
			$message = current_user_can( 'manage_options' )
				? $data->get_error_message()
				: __( 'Racing stats could not be loaded right now.', 'racing-stats-for-iracing' );
			$html    = current_user_can( 'manage_options' )
				? Racing_Stats_For_IRacing_Renderer::notice( esc_html( $message ) )
				: Racing_Stats_For_IRacing_Renderer::empty_state( $message );
			return new WP_REST_Response(
				array(
					'html'  => $html,
					'stale' => true,
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'html'  => Racing_Stats_For_IRacing_Renderer::dashboard_html( $data ),
				'stale' => ! empty( $data['stale'] ),
			),
			200
		);
	}
}
