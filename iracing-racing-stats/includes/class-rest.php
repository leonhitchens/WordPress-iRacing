<?php
/**
 * Public REST endpoint used to refresh the dashboard without blocking page load.
 * Never returns credentials.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IRacing_Stats_REST {

	public static function register(): void {
		register_rest_route(
			'iracing-stats/v1',
			'/dashboard',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_dashboard' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'driver_id' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	public static function get_dashboard( WP_REST_Request $request ): WP_REST_Response {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$rlkey = 'iracing_stats_rl_' . md5( $ip );
		$hits  = (int) get_transient( $rlkey );
		if ( $hits > 30 ) {
			return new WP_REST_Response(
				array(
					'html'  => IRacing_Stats_Renderer::empty_state( __( 'Racing stats are refreshing. Please try again in a minute.', 'iracing-racing-stats' ) ),
					'stale' => true,
				),
				429
			);
		}
		set_transient( $rlkey, $hits + 1, MINUTE_IN_SECONDS );

		$driver_id = $request->get_param( 'driver_id' );
		$driver_id = $driver_id ? sanitize_text_field( $driver_id ) : (string) get_option( 'iracing_garage61_driver_id', '' );
		$api_key   = (string) get_option( 'iracing_garage61_api_key', '' );

		if ( IRacing_Stats_Fixtures::enabled() ) {
			$data = IRacing_Stats_Fixtures::dashboard();
			return new WP_REST_Response(
				array(
					'html'  => IRacing_Stats_Renderer::dashboard_html( $data ),
					'stale' => false,
				),
				200
			);
		}

		if ( ! $driver_id || ! $api_key ) {
			return new WP_REST_Response(
				array(
					'html'  => IRacing_Stats_Renderer::empty_state( __( 'Racing stats are not available yet.', 'iracing-racing-stats' ) ),
					'stale' => false,
				),
				200
			);
		}

		$api  = new Garage61_API( $api_key, $driver_id );
		$data = $api->get_dashboard_data( true );

		if ( is_wp_error( $data ) ) {
			$message = current_user_can( 'manage_options' )
				? $data->get_error_message()
				: __( 'Racing stats could not be loaded right now.', 'iracing-racing-stats' );
			$html    = current_user_can( 'manage_options' )
				? IRacing_Stats_Renderer::notice( esc_html( $message ) )
				: IRacing_Stats_Renderer::empty_state( $message );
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
				'html'  => IRacing_Stats_Renderer::dashboard_html( $data ),
				'stale' => ! empty( $data['stale'] ),
			),
			200
		);
	}
}
