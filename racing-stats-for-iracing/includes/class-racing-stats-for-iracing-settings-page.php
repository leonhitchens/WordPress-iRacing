<?php
/**
 * Settings screen for the Garage61 token, driver ID, and cache.
 *
 * @package Racing_Stats_For_IRacing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin settings page.
 */
class Racing_Stats_For_IRacing_Settings_Page {

	/**
	 * Register the Settings submenu.
	 */
	public static function register(): void {
		add_options_page(
			__( 'Racing Stats for iRacing', 'racing-stats-for-iracing' ),
			__( 'Racing Stats', 'racing-stats-for-iracing' ),
			'manage_options',
			'racing-stats-for-iracing',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Register settings, section, and fields.
	 */
	public static function register_settings(): void {
		register_setting(
			'racing_stats_for_iracing_settings',
			Racing_Stats_For_IRacing_Options::API_KEY,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_api_key' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);

		register_setting(
			'racing_stats_for_iracing_settings',
			Racing_Stats_For_IRacing_Options::DRIVER_ID,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_driver_id' ),
				'default'           => '',
			)
		);

		register_setting(
			'racing_stats_for_iracing_settings',
			Racing_Stats_For_IRacing_Options::CACHE_TTL,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_ttl' ),
				'default'           => 60,
			)
		);

		add_settings_section(
			'racing_stats_for_iracing_main',
			__( 'Garage61 API Configuration', 'racing-stats-for-iracing' ),
			array( __CLASS__, 'section_description' ),
			'racing-stats-for-iracing'
		);

		add_settings_field(
			Racing_Stats_For_IRacing_Options::API_KEY,
			__( 'Personal Access Token', 'racing-stats-for-iracing' ),
			array( __CLASS__, 'field_api_key' ),
			'racing-stats-for-iracing',
			'racing_stats_for_iracing_main'
		);

		add_settings_field(
			Racing_Stats_For_IRacing_Options::DRIVER_ID,
			__( 'Driver ID', 'racing-stats-for-iracing' ),
			array( __CLASS__, 'field_driver_id' ),
			'racing-stats-for-iracing',
			'racing_stats_for_iracing_main'
		);

		add_settings_field(
			Racing_Stats_For_IRacing_Options::CACHE_TTL,
			__( 'Cache Duration (minutes)', 'racing-stats-for-iracing' ),
			array( __CLASS__, 'field_cache_ttl' ),
			'racing-stats-for-iracing',
			'racing_stats_for_iracing_main'
		);
	}

	/**
	 * Keep the saved token when the password field is left blank.
	 *
	 * @param mixed $value Submitted token.
	 * @return string Result.
	 */
	public static function sanitize_api_key( $value ): string {
		$value = sanitize_text_field( (string) $value );
		if ( '' === $value ) {
			return Racing_Stats_For_IRacing_Options::get_api_key();
		}
		return $value;
	}

	/**
	 * Driver IDs are numeric.
	 *
	 * @param mixed $value Submitted driver ID.
	 * @return string Result.
	 */
	public static function sanitize_driver_id( $value ): string {
		return racing_stats_for_iracing_sanitize_driver_id( (string) $value );
	}

	/**
	 * Clamp cache TTL to 1–1440 minutes.
	 *
	 * @param mixed $value Submitted TTL.
	 * @return int Result.
	 */
	public static function sanitize_ttl( $value ): int {
		$ttl = absint( $value );
		if ( $ttl < 1 ) {
			$ttl = 60;
		}
		return min( 1440, $ttl );
	}

	/**
	 * Intro copy for the settings section.
	 */
	public static function section_description(): void {
		echo '<p>';
		echo wp_kses(
			sprintf(
				/* translators: %s: Garage61 authentication documentation URL */
				__( 'Enter your <a href="%s" target="_blank" rel="noopener noreferrer">Garage61 Personal Access Token</a> and your driver ID. These stay in the WordPress database and are never printed on the public site. Garage61 is contacted only after both values are saved.', 'racing-stats-for-iracing' ),
				esc_url( 'https://garage61.net/developer/authentication' )
			),
			array(
				'a' => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			)
		);
		echo '</p>';
	}

	/**
	 * Token field. The saved secret is never echoed back.
	 */
	public static function field_api_key(): void {
		$saved = Racing_Stats_For_IRacing_Options::get_api_key();
		$hint  = $saved
			? sprintf(
				/* translators: %s: last four characters of the saved token */
				__( 'Saved token ending in %s. Leave blank to keep it.', 'racing-stats-for-iracing' ),
				substr( $saved, -4 )
			)
			: __( 'Paste a new token.', 'racing-stats-for-iracing' );
		?>
		<input
			type="password"
			name="<?php echo esc_attr( Racing_Stats_For_IRacing_Options::API_KEY ); ?>"
			id="<?php echo esc_attr( Racing_Stats_For_IRacing_Options::API_KEY ); ?>"
			value=""
			class="regular-text"
			autocomplete="new-password"
			placeholder="<?php echo esc_attr( $saved ? '••••••••••••' : '' ); ?>"
		/>
		<p class="description">
			<?php echo esc_html( $hint ); ?>
			<?php esc_html_e( 'Generate a token at garage61.net → Developer → Tokens.', 'racing-stats-for-iracing' ); ?>
		</p>
		<?php
	}

	/**
	 * Driver ID field.
	 */
	public static function field_driver_id(): void {
		$value = Racing_Stats_For_IRacing_Options::get_driver_id();
		?>
		<input
			type="text"
			name="<?php echo esc_attr( Racing_Stats_For_IRacing_Options::DRIVER_ID ); ?>"
			id="<?php echo esc_attr( Racing_Stats_For_IRacing_Options::DRIVER_ID ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			class="regular-text"
			inputmode="numeric"
			pattern="[0-9]*"
		/>
		<p class="description"><?php esc_html_e( 'Your driver ID. Used as a cache key; Garage61 reads the driver from the token.', 'racing-stats-for-iracing' ); ?></p>
		<?php
	}

	/**
	 * Cache TTL field.
	 */
	public static function field_cache_ttl(): void {
		$value = Racing_Stats_For_IRacing_Options::get_cache_ttl();
		?>
		<input
			type="number"
			name="<?php echo esc_attr( Racing_Stats_For_IRacing_Options::CACHE_TTL ); ?>"
			id="<?php echo esc_attr( Racing_Stats_For_IRacing_Options::CACHE_TTL ); ?>"
			value="<?php echo esc_attr( (string) $value ); ?>"
			min="1"
			max="1440"
			class="small-text"
		/>
		<p class="description"><?php esc_html_e( 'How long to cache API responses (1–1440 minutes). Default: 60. A last-good copy is kept for a week if Garage61 is down.', 'racing-stats-for-iracing' ); ?></p>
		<?php
	}

	/**
	 * Render the settings page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage these settings.', 'racing-stats-for-iracing' ) );
		}

		if (
			isset( $_POST['racing_stats_for_iracing_clear_cache'], $_POST['racing_stats_for_iracing_clear_cache_nonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['racing_stats_for_iracing_clear_cache_nonce'] ) ), 'racing_stats_for_iracing_clear_cache' )
		) {
			self::clear_all_transients();
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Racing stats cache cleared.', 'racing-stats-for-iracing' ) . '</p></div>';
		}

		if ( isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::clear_all_transients();
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'racing_stats_for_iracing_settings' );
				do_settings_sections( 'racing-stats-for-iracing' );
				submit_button( __( 'Save Settings', 'racing-stats-for-iracing' ) );
				?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Cache', 'racing-stats-for-iracing' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: cache duration in minutes */
					esc_html__( 'API responses are cached for %s minutes. Clear the cache after upgrading so the dashboard can rebuild from Garage61.', 'racing-stats-for-iracing' ),
					esc_html( (string) Racing_Stats_For_IRacing_Options::get_cache_ttl() )
				);
				?>
			</p>
			<form method="post">
				<?php wp_nonce_field( 'racing_stats_for_iracing_clear_cache', 'racing_stats_for_iracing_clear_cache_nonce' ); ?>
				<input type="hidden" name="racing_stats_for_iracing_clear_cache" value="1" />
				<?php submit_button( __( 'Clear Cache', 'racing-stats-for-iracing' ), 'secondary' ); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Usage', 'racing-stats-for-iracing' ); ?></h2>
			<p><?php esc_html_e( 'Gutenberg Block: Add the Racing Dashboard block to any page or post.', 'racing-stats-for-iracing' ); ?></p>
			<p>
				<?php esc_html_e( 'Shortcode:', 'racing-stats-for-iracing' ); ?>
				<code>[racing_stats_for_iracing]</code>
				<?php esc_html_e( 'The previous shortcode', 'racing-stats-for-iracing' ); ?>
				<code>[iracing_stats]</code>
				<?php esc_html_e( 'still works.', 'racing-stats-for-iracing' ); ?>
			</p>
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: 1: Garage61 terms URL, 2: Garage61 privacy URL */
						__( 'This plugin sends the saved token to Garage61 only after you save it here. See the <a href="%1$s" target="_blank" rel="noopener noreferrer">Garage61 Terms of Service</a> and <a href="%2$s" target="_blank" rel="noopener noreferrer">Privacy Policy</a>.', 'racing-stats-for-iracing' ),
						esc_url( 'https://garage61.net/docs/terms-of-service' ),
						esc_url( 'https://garage61.net/docs/privacy' )
					),
					array(
						'a' => array(
							'href'   => true,
							'target' => true,
							'rel'    => true,
						),
					)
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Delete plugin transients, including leftovers from the previous slug.
	 */
	public static function clear_all_transients(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache clear deletes matching transients by prefix.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_racing_stats_for_iracing_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_racing_stats_for_iracing_' ) . '%',
				$wpdb->esc_like( '_transient_iracing_stats_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_iracing_stats_' ) . '%'
			)
		);
	}
}
