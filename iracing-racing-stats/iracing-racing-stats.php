<?php
/**
 * Plugin Name: iRacing Racing Stats
 * Plugin URI:  https://github.com/leonhitchens/wordpress-iracing
 * Description: Display iRacing statistics powered by the Garage61 API as a Gutenberg block or shortcode.
 * Version:     3.0.1
 * Author:      Leon Hitchens
 * Author URI:  https://leonhitchens.com
 * License:     GPL-2.0-or-later
 * Text Domain: iracing-racing-stats
 * Requires at least: 5.8
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IRACING_STATS_VERSION', '3.0.1' );
define( 'IRACING_STATS_DIR', plugin_dir_path( __FILE__ ) );
define( 'IRACING_STATS_URL', plugin_dir_url( __FILE__ ) );

require_once IRACING_STATS_DIR . 'includes/class-fixtures.php';
require_once IRACING_STATS_DIR . 'includes/class-garage61-api.php';
require_once IRACING_STATS_DIR . 'includes/class-renderer.php';
require_once IRACING_STATS_DIR . 'includes/class-rest.php';
require_once IRACING_STATS_DIR . 'includes/class-settings-page.php';
require_once IRACING_STATS_DIR . 'includes/class-shortcode.php';

add_action( 'admin_menu', array( 'IRacing_Settings_Page', 'register' ) );
add_action( 'admin_init', array( 'IRacing_Settings_Page', 'register_settings' ) );
add_action( 'init', 'iracing_stats_register_block' );
add_action( 'init', array( 'IRacing_Shortcode', 'register' ) );
add_action( 'rest_api_init', array( 'IRacing_Stats_REST', 'register' ) );
add_action( 'wp_enqueue_scripts', 'iracing_stats_enqueue_assets' );
add_action( 'plugins_loaded', 'iracing_stats_maybe_upgrade' );

/**
 * Bump stored version and clear stale caches after an upgrade.
 */
function iracing_stats_maybe_upgrade(): void {
	$stored = (string) get_option( 'iracing_stats_version', '' );
	if ( $stored === IRACING_STATS_VERSION ) {
		return;
	}
	IRacing_Settings_Page::clear_all_transients();
	update_option( 'iracing_stats_version', IRACING_STATS_VERSION, false );
}

function iracing_stats_register_block() {
	register_block_type(
		IRACING_STATS_DIR . 'blocks/racing-dashboard/block.json',
		array(
			'render_callback' => 'iracing_stats_render_block',
		)
	);
}

function iracing_stats_render_block( $attributes ) {
	$driver_id = '';
	if ( is_array( $attributes ) && ! empty( $attributes['driverId'] ) ) {
		$driver_id = sanitize_text_field( (string) $attributes['driverId'] );
	}
	return IRacing_Stats_Renderer::render(
		array(
			'driver_id' => $driver_id,
		)
	);
}

function iracing_stats_enqueue_assets() {
	if ( ! iracing_stats_should_enqueue() ) {
		return;
	}

	$css = file_exists( IRACING_STATS_DIR . 'assets/css/racing-stats.min.css' )
		? 'assets/css/racing-stats.min.css'
		: 'assets/css/racing-stats.css';

	wp_enqueue_style(
		'iracing-racing-stats',
		IRACING_STATS_URL . $css,
		array(),
		IRACING_STATS_VERSION
	);

	if ( ! iracing_stats_needs_js() ) {
		return;
	}

	wp_enqueue_script(
		'iracing-racing-stats',
		IRACING_STATS_URL . 'assets/js/racing-stats.js',
		array(),
		IRACING_STATS_VERSION,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);

	wp_localize_script(
		'iracing-racing-stats',
		'iRacingStats',
		array(
			'restUrl'   => esc_url_raw( rest_url( 'iracing-stats/v1/dashboard' ) ),
			'errorText' => __( 'Racing stats could not be loaded right now.', 'iracing-racing-stats' ),
		)
	);
}

/**
 * JS is only needed when the dashboard still has to fetch or refresh.
 */
function iracing_stats_needs_js(): bool {
	if ( IRacing_Stats_Fixtures::enabled() ) {
		return false;
	}

	$driver_id = (string) get_option( 'iracing_garage61_driver_id', '' );
	$api_key   = (string) get_option( 'iracing_garage61_api_key', '' );
	if ( ! $driver_id || ! $api_key ) {
		return false;
	}

	$api    = new Garage61_API( $api_key, $driver_id );
	$cached = $api->get_cached_dashboard();
	return ! is_array( $cached ) || ! empty( $cached['stale'] );
}

function iracing_stats_should_enqueue(): bool {
	if ( IRacing_Stats_Fixtures::enabled() ) {
		return true;
	}
	if ( iracing_stats_page_has_shortcode() ) {
		return true;
	}
	if ( function_exists( 'has_block' ) && has_block( 'iracing-racing-stats/racing-dashboard' ) ) {
		return true;
	}
	return false;
}

function iracing_stats_page_has_shortcode() {
	if ( is_admin() ) {
		return false;
	}

	$posts = array();
	if ( is_singular() ) {
		$post = get_post();
		if ( $post instanceof WP_Post ) {
			$posts[] = $post;
		}
	}

	global $wp_query;
	if ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
		$posts = array_merge( $posts, $wp_query->posts );
	}

	foreach ( $posts as $post ) {
		if ( $post instanceof WP_Post && has_shortcode( (string) $post->post_content, 'iracing_stats' ) ) {
			return true;
		}
		if ( $post instanceof WP_Post && function_exists( 'has_block' ) && has_block( 'iracing-racing-stats/racing-dashboard', $post ) ) {
			return true;
		}
	}

	return false;
}
