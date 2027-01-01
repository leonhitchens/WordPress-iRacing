<?php
/**
 * Option names, getters, and one-time migration from the previous plugin.
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings storage with backward-compatible reads of legacy option names.
 */
class Racing_Stats_For_IRacing_Options {

	const API_KEY   = 'racing_stats_for_iracing_api_key';
	const DRIVER_ID = 'racing_stats_for_iracing_driver_id';
	const CACHE_TTL = 'racing_stats_for_iracing_cache_ttl';
	const VERSION   = 'racing_stats_for_iracing_version';
	const MIGRATED  = 'racing_stats_for_iracing_migrated';

	const LEGACY_API_KEY   = 'iracing_garage61_api_key';
	const LEGACY_DRIVER_ID = 'iracing_garage61_driver_id';
	const LEGACY_CACHE_TTL = 'iracing_cache_ttl';
	const LEGACY_VERSION   = 'iracing_stats_version';

	/**
	 * Copy legacy settings once so an in-place swap keeps working.
	 */
	public static function maybe_migrate(): void {
		if ( get_option( self::MIGRATED ) ) {
			return;
		}

		self::copy_legacy_option( self::LEGACY_API_KEY, self::API_KEY );
		self::copy_legacy_option( self::LEGACY_DRIVER_ID, self::DRIVER_ID );
		self::copy_legacy_option( self::LEGACY_CACHE_TTL, self::CACHE_TTL );
		self::copy_legacy_option( self::LEGACY_VERSION, self::VERSION );

		update_option( self::MIGRATED, '1', false );
	}

	/**
	 * Copy a legacy option when the new option is still empty.
	 *
	 * @param string $legacy_key Old option name.
	 * @param string $new_key    New option name.
	 */
	private static function copy_legacy_option( string $legacy_key, string $new_key ): void {
		$current = get_option( $new_key, null );
		if ( null !== $current && '' !== $current && false !== $current ) {
			return;
		}

		$legacy = get_option( $legacy_key, null );
		if ( null === $legacy || false === $legacy || '' === $legacy ) {
			return;
		}

		update_option( $new_key, $legacy, false );
	}

	/**
	 * Saved Garage61 token. Falls back to the legacy option until migration runs.
	 *
	 * @return string Result.
	 */
	public static function get_api_key(): string {
		$value = get_option( self::API_KEY, null );
		if ( null === $value || false === $value || '' === $value ) {
			$value = get_option( self::LEGACY_API_KEY, '' );
		}
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Saved driver ID. Falls back to the legacy option until migration runs.
	 *
	 * @return string Result.
	 */
	public static function get_driver_id(): string {
		$value = get_option( self::DRIVER_ID, null );
		if ( null === $value || false === $value || '' === $value ) {
			$value = get_option( self::LEGACY_DRIVER_ID, '' );
		}
		return is_string( $value ) || is_numeric( $value ) ? (string) $value : '';
	}

	/**
	 * Cache lifetime in minutes.
	 *
	 * @return int Result.
	 */
	public static function get_cache_ttl(): int {
		$value = get_option( self::CACHE_TTL, null );
		if ( null === $value || false === $value || '' === $value ) {
			$value = get_option( self::LEGACY_CACHE_TTL, 60 );
		}
		$ttl = absint( $value );
		if ( $ttl < 1 ) {
			$ttl = 60;
		}
		return min( 1440, $ttl );
	}

	/**
	 * Whether the site owner has saved both required credentials.
	 *
	 * @return bool Result.
	 */
	public static function is_configured(): bool {
		return '' !== self::get_api_key() && '' !== self::get_driver_id();
	}

	/**
	 * Option names removed on uninstall, including legacy keys.
	 *
	 * @return string[]
	 */
	public static function all_option_names(): array {
		return array(
			self::API_KEY,
			self::DRIVER_ID,
			self::CACHE_TTL,
			self::VERSION,
			self::MIGRATED,
			self::LEGACY_API_KEY,
			self::LEGACY_DRIVER_ID,
			self::LEGACY_CACHE_TTL,
			self::LEGACY_VERSION,
		);
	}
}
