<?php
/**
 * Uninstall cleanup.
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$racing_stats_for_iracing_options = array(
	'racing_stats_for_iracing_api_key',
	'racing_stats_for_iracing_driver_id',
	'racing_stats_for_iracing_cache_ttl',
	'racing_stats_for_iracing_version',
	'racing_stats_for_iracing_migrated',
	'iracing_garage61_api_key',
	'iracing_garage61_driver_id',
	'iracing_cache_ttl',
	'iracing_stats_version',
);

foreach ( $racing_stats_for_iracing_options as $racing_stats_for_iracing_option ) {
	delete_option( $racing_stats_for_iracing_option );
}

global $wpdb;

$racing_stats_for_iracing_like = array(
	$wpdb->esc_like( '_transient_racing_stats_for_iracing_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_racing_stats_for_iracing_' ) . '%',
	$wpdb->esc_like( '_transient_iracing_stats_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_iracing_stats_' ) . '%',
);

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall must delete leftover transients by prefix.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$racing_stats_for_iracing_like[0],
		$racing_stats_for_iracing_like[1],
		$racing_stats_for_iracing_like[2],
		$racing_stats_for_iracing_like[3]
	)
);
