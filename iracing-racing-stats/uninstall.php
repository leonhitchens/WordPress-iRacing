<?php
/**
 * Uninstall cleanup.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'iracing_garage61_api_key' );
delete_option( 'iracing_garage61_driver_id' );
delete_option( 'iracing_cache_ttl' );
delete_option( 'iracing_stats_version' );

global $wpdb;

$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_iracing_stats_%' OR option_name LIKE '_transient_timeout_iracing_stats_%' OR option_name LIKE '_transient_iracing_stats_rl_%' OR option_name LIKE '_transient_timeout_iracing_stats_rl_%'"
);
