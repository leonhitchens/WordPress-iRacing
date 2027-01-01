<?php
/**
 * Plugin Name: Racing Stats for iRacing
 * Plugin URI:  https://github.com/leonhitchens/WordPress-iRacing
 * Description: Display racing statistics from the Garage61 API as a Gutenberg block or shortcode.
 * Version:     3.1.0
 * Author:      Leon Hitchens
 * Author URI:  https://leonhitchens.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: racing-stats-for-iracing
 * Requires at least: 5.8
 * Requires PHP: 8.0
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RACING_STATS_FOR_IRACING_VERSION', '3.1.0' );
define( 'RACING_STATS_FOR_IRACING_DIR', plugin_dir_path( __FILE__ ) );
define( 'RACING_STATS_FOR_IRACING_URL', plugin_dir_url( __FILE__ ) );
define( 'RACING_STATS_FOR_IRACING_FILE', __FILE__ );

require_once RACING_STATS_FOR_IRACING_DIR . 'includes/class-racing-stats-for-iracing-options.php';
require_once RACING_STATS_FOR_IRACING_DIR . 'includes/class-racing-stats-for-iracing-fixtures.php';
require_once RACING_STATS_FOR_IRACING_DIR . 'includes/class-racing-stats-for-iracing-api.php';
require_once RACING_STATS_FOR_IRACING_DIR . 'includes/class-racing-stats-for-iracing-renderer.php';
require_once RACING_STATS_FOR_IRACING_DIR . 'includes/class-racing-stats-for-iracing-rest.php';
require_once RACING_STATS_FOR_IRACING_DIR . 'includes/class-racing-stats-for-iracing-settings-page.php';
require_once RACING_STATS_FOR_IRACING_DIR . 'includes/class-racing-stats-for-iracing-shortcode.php';

register_activation_hook( __FILE__, 'racing_stats_for_iracing_activate' );

add_action( 'plugins_loaded', 'racing_stats_for_iracing_bootstrap' );
add_action( 'admin_menu', array( 'Racing_Stats_For_IRacing_Settings_Page', 'register' ) );
add_action( 'admin_init', array( 'Racing_Stats_For_IRacing_Settings_Page', 'register_settings' ) );
add_action( 'init', 'racing_stats_for_iracing_register_block' );
add_action( 'init', array( 'Racing_Stats_For_IRacing_Shortcode', 'register' ) );
add_action( 'rest_api_init', array( 'Racing_Stats_For_IRacing_REST', 'register' ) );
add_action( 'wp_enqueue_scripts', 'racing_stats_for_iracing_enqueue_assets' );

/**
 * Copy legacy settings on first activation of the renamed plugin.
 */
function racing_stats_for_iracing_activate(): void {
	Racing_Stats_For_IRacing_Options::maybe_migrate();
}

/**
 * Migrate settings and clear stale caches after an upgrade.
 */
function racing_stats_for_iracing_bootstrap(): void {
	Racing_Stats_For_IRacing_Options::maybe_migrate();
	racing_stats_for_iracing_maybe_upgrade();
}

/**
 * Bump stored version and clear stale caches after an upgrade.
 */
function racing_stats_for_iracing_maybe_upgrade(): void {
	$stored = (string) get_option( Racing_Stats_For_IRacing_Options::VERSION, '' );
	if ( '' === $stored ) {
		$stored = (string) get_option( Racing_Stats_For_IRacing_Options::LEGACY_VERSION, '' );
	}
	if ( RACING_STATS_FOR_IRACING_VERSION === $stored ) {
		return;
	}
	Racing_Stats_For_IRacing_Settings_Page::clear_all_transients();
	update_option( Racing_Stats_For_IRacing_Options::VERSION, RACING_STATS_FOR_IRACING_VERSION, false );
}

/**
 * Register the dashboard block and keep the previous block name working.
 */
function racing_stats_for_iracing_register_block(): void {
	$args = array(
		'render_callback' => 'racing_stats_for_iracing_render_block',
	);

	register_block_type( RACING_STATS_FOR_IRACING_DIR . 'blocks/racing-dashboard/block.json', $args );

	register_block_type(
		'iracing-racing-stats/racing-dashboard',
		array(
			'api_version'     => 3,
			'render_callback' => 'racing_stats_for_iracing_render_block',
			'attributes'      => array(
				'driverId' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		)
	);
}

/**
 * Render the dashboard block.
 *
 * @param array $attributes Block attributes.
 * @return string Result.
 */
function racing_stats_for_iracing_render_block( $attributes ): string {
	$driver_id = '';
	if ( is_array( $attributes ) && ! empty( $attributes['driverId'] ) ) {
		$driver_id = racing_stats_for_iracing_sanitize_driver_id( (string) $attributes['driverId'] );
	}
	return Racing_Stats_For_IRacing_Renderer::render(
		array(
			'driver_id' => $driver_id,
		)
	);
}

/**
 * Keep a driver ID to digits so it is safe as a cache key.
 *
 * @param string $driver_id Raw driver ID.
 * @return string Result.
 */
function racing_stats_for_iracing_sanitize_driver_id( string $driver_id ): string {
	return preg_replace( '/[^0-9]/', '', $driver_id ) ?? '';
}

/**
 * Enqueue dashboard CSS, and JS only when a refresh is needed.
 */
function racing_stats_for_iracing_enqueue_assets(): void {
	if ( ! racing_stats_for_iracing_should_enqueue() ) {
		return;
	}

	wp_enqueue_style(
		'racing-stats-for-iracing',
		RACING_STATS_FOR_IRACING_URL . 'assets/css/racing-stats.css',
		array(),
		RACING_STATS_FOR_IRACING_VERSION
	);

	if ( ! racing_stats_for_iracing_needs_js() ) {
		return;
	}

	wp_enqueue_script(
		'racing-stats-for-iracing',
		RACING_STATS_FOR_IRACING_URL . 'assets/js/racing-stats.js',
		array(),
		RACING_STATS_FOR_IRACING_VERSION,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);

	wp_localize_script(
		'racing-stats-for-iracing',
		'racingStatsForIracing',
		array(
			'restUrl'   => esc_url_raw( rest_url( 'racing-stats-for-iracing/v1/dashboard' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'errorText' => __( 'Racing stats could not be loaded right now.', 'racing-stats-for-iracing' ),
		)
	);
}

/**
 * JS is only needed when the dashboard still has to fetch or refresh.
 *
 * @return bool Result.
 */
function racing_stats_for_iracing_needs_js(): bool {
	if ( Racing_Stats_For_IRacing_Fixtures::enabled() ) {
		return false;
	}

	if ( ! Racing_Stats_For_IRacing_Options::is_configured() ) {
		return false;
	}

	$api    = new Racing_Stats_For_IRacing_API(
		Racing_Stats_For_IRacing_Options::get_api_key(),
		Racing_Stats_For_IRacing_Options::get_driver_id()
	);
	$cached = $api->get_cached_dashboard();
	return ! is_array( $cached ) || ! empty( $cached['stale'] );
}

/**
 * Whether the current request should load dashboard assets.
 *
 * @return bool Result.
 */
function racing_stats_for_iracing_should_enqueue(): bool {
	if ( Racing_Stats_For_IRacing_Fixtures::enabled() ) {
		return true;
	}
	if ( racing_stats_for_iracing_page_has_dashboard() ) {
		return true;
	}
	if ( function_exists( 'has_block' ) && ( has_block( 'racing-stats-for-iracing/racing-dashboard' ) || has_block( 'iracing-racing-stats/racing-dashboard' ) ) ) {
		return true;
	}
	return false;
}

/**
 * Detect the shortcode or either block name in the current query.
 *
 * @return bool Result.
 */
function racing_stats_for_iracing_page_has_dashboard(): bool {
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
		if ( ! $post instanceof WP_Post ) {
			continue;
		}
		$content = (string) $post->post_content;
		if ( has_shortcode( $content, 'iracing_stats' ) || has_shortcode( $content, 'racing_stats_for_iracing' ) ) {
			return true;
		}
		if ( function_exists( 'has_block' ) && ( has_block( 'racing-stats-for-iracing/racing-dashboard', $post ) || has_block( 'iracing-racing-stats/racing-dashboard', $post ) ) ) {
			return true;
		}
	}

	return false;
}
