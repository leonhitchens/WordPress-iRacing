<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IRacing_Settings_Page {

	public static function register(): void {
		add_options_page(
			'iRacing Stats Settings',
			'iRacing Stats',
			'manage_options',
			'iracing-stats',
			array( __CLASS__, 'render' )
		);
	}

	public static function register_settings(): void {
		register_setting(
			'iracing_stats_settings',
			'iracing_garage61_api_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'iracing_stats_settings',
			'iracing_garage61_driver_id',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'iracing_stats_settings',
			'iracing_cache_ttl',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 60,
			)
		);

		add_settings_section(
			'iracing_stats_main',
			'Garage61 API Configuration',
			array( __CLASS__, 'section_description' ),
			'iracing-stats'
		);

		add_settings_field(
			'iracing_garage61_api_key',
			'Personal Access Token',
			array( __CLASS__, 'field_api_key' ),
			'iracing-stats',
			'iracing_stats_main'
		);

		add_settings_field(
			'iracing_garage61_driver_id',
			'Driver ID',
			array( __CLASS__, 'field_driver_id' ),
			'iracing-stats',
			'iracing_stats_main'
		);

		add_settings_field(
			'iracing_cache_ttl',
			'Cache Duration (minutes)',
			array( __CLASS__, 'field_cache_ttl' ),
			'iracing-stats',
			'iracing_stats_main'
		);
	}

	public static function section_description(): void {
		echo '<p>Enter your <a href="https://garage61.net/developer/authentication" target="_blank" rel="noopener">Garage61 Personal Access Token</a> and your iRacing Driver ID. These are stored securely in your WordPress database and never committed to the repository.</p>';
	}

	public static function field_api_key(): void {
		$value = get_option( 'iracing_garage61_api_key', '' );
		$display = ! empty( $value ) ? str_repeat( '•', 20 ) . substr( $value, -4 ) : '';
		?>
		<input
			type="password"
			name="iracing_garage61_api_key"
			id="iracing_garage61_api_key"
			value="<?php echo esc_attr( $value ); ?>"
			class="regular-text"
			autocomplete="new-password"
		/>
		<p class="description">Your Garage61 Personal Access Token. Generate one at garage61.net → Developer → Tokens.</p>
		<?php
	}

	public static function field_driver_id(): void {
		$value = get_option( 'iracing_garage61_driver_id', '' );
		?>
		<input
			type="text"
			name="iracing_garage61_driver_id"
			id="iracing_garage61_driver_id"
			value="<?php echo esc_attr( $value ); ?>"
			class="regular-text"
		/>
		<p class="description">Your Garage61 / iRacing Driver ID (numeric customer ID).</p>
		<?php
	}

	public static function field_cache_ttl(): void {
		$value = (int) get_option( 'iracing_cache_ttl', 60 );
		?>
		<input
			type="number"
			name="iracing_cache_ttl"
			id="iracing_cache_ttl"
			value="<?php echo esc_attr( $value ); ?>"
			min="1"
			max="1440"
			class="small-text"
		/>
		<p class="description">How long to cache API responses (1–1440 minutes). Default: 60.</p>
		<?php
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Handle cache clear action.
		if (
			isset( $_POST['iracing_clear_cache'], $_POST['iracing_clear_cache_nonce'] ) &&
			wp_verify_nonce( sanitize_key( $_POST['iracing_clear_cache_nonce'] ), 'iracing_clear_cache' )
		) {
			self::clear_all_transients();
			echo '<div class="notice notice-success"><p>iRacing Stats cache cleared.</p></div>';
		}

		if ( isset( $_GET['settings-updated'] ) ) {
			// Clear cache whenever settings are saved so new credentials take effect immediately.
			self::clear_all_transients();
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'iracing_stats_settings' );
				do_settings_sections( 'iracing-stats' );
				submit_button( 'Save Settings' );
				?>
			</form>

			<hr />

			<h2>Cache</h2>
			<p>API responses are cached for <?php echo esc_html( get_option( 'iracing_cache_ttl', 60 ) ); ?> minutes. Clear the cache to fetch fresh data immediately.</p>
			<form method="post">
				<?php wp_nonce_field( 'iracing_clear_cache', 'iracing_clear_cache_nonce' ); ?>
				<input type="hidden" name="iracing_clear_cache" value="1" />
				<?php submit_button( 'Clear Cache', 'secondary' ); ?>
			</form>

			<hr />

			<h2>Usage</h2>
			<p><strong>Gutenberg Block:</strong> Add the <em>iRacing Racing Dashboard</em> block to any page or post.</p>
			<p><strong>Shortcode:</strong> <code>[iracing_stats]</code></p>

			<hr />

			<h2>API Diagnostics</h2>
			<p>Shows the raw response from each Garage61 endpoint. Useful for debugging missing sections.</p>
			<?php self::render_diagnostics(); ?>
		</div>
		<?php
	}

	private static function render_diagnostics(): void {
		$api_key   = get_option( 'iracing_garage61_api_key', '' );
		$driver_id = get_option( 'iracing_garage61_driver_id', '' );

		if ( ! $api_key ) {
			echo '<p><em>Enter your API key above and save before running diagnostics.</em></p>';
			return;
		}

		// Only run diagnostics when explicitly requested.
		if ( ! isset( $_GET['iracing_diag'] ) || '1' !== $_GET['iracing_diag'] ) {
			$diag_url = add_query_arg( 'iracing_diag', '1' );
			echo '<p><a href="' . esc_url( $diag_url ) . '" class="button">Run Diagnostics</a></p>';
			return;
		}

		$api       = new Garage61_API( $api_key, $driver_id );
		$endpoints = array(
			'/me/accounts?ratingHistory=false' => $api->get_driver_profile(),
			'/me/statistics (raw)'             => self::fetch_raw( $api_key, '/me/statistics' ),
			'/cars (raw)'                      => self::fetch_raw( $api_key, '/cars' ),
			'/tracks (raw)'                    => self::fetch_raw( $api_key, '/tracks' ),
		);

		echo '<table class="widefat striped" style="max-width:900px">';
		echo '<thead><tr><th>Endpoint</th><th>Top-level keys / status</th></tr></thead><tbody>';

		foreach ( $endpoints as $label => $result ) {
			echo '<tr><td><code>' . esc_html( $label ) . '</code></td><td>';
			if ( is_wp_error( $result ) ) {
				echo '<span style="color:#c00">Error: ' . esc_html( $result->get_error_message() ) . '</span>';
			} elseif ( is_array( $result ) ) {
				$keys = array_keys( $result );
				// If first key is numeric it's a flat array — show count and first row keys.
				if ( is_int( $keys[0] ?? null ) ) {
					$count     = count( $result );
					$first_row = $count > 0 ? array_keys( $result[0] ) : array();
					echo esc_html( "Flat array ({$count} rows). First row keys: " . implode( ', ', $first_row ) );
				} else {
					echo esc_html( 'Keys: ' . implode( ', ', $keys ) );
					// If has items[], show count and first item keys.
					if ( isset( $result['items'] ) && is_array( $result['items'] ) ) {
						$count     = count( $result['items'] );
						$first_row = $count > 0 ? array_keys( $result['items'][0] ) : array();
						echo esc_html( " | items: {$count} rows. First item keys: " . implode( ', ', $first_row ) );
					}
					// If has drivingStatistics[], show count and first row keys.
					if ( isset( $result['drivingStatistics'] ) && is_array( $result['drivingStatistics'] ) ) {
						$count     = count( $result['drivingStatistics'] );
						$first_row = $count > 0 ? array_keys( $result['drivingStatistics'][0] ) : array();
						echo esc_html( " | drivingStatistics: {$count} rows. First row keys: " . implode( ', ', $first_row ) );
					}
				}
			} else {
				echo esc_html( print_r( $result, true ) );
			}
			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	private static function fetch_raw( string $api_key, string $endpoint ): array|WP_Error {
		$url      = 'https://garage61.net/api/v1' . $endpoint;
		$response = wp_remote_get( $url, array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $api_key,
				'Accept'        => 'application/json',
			),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'http_error', "HTTP {$code}" );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : new WP_Error( 'json_error', 'Could not parse response' );
	}

	private static function clear_all_transients(): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				'_transient_iracing_stats_%',
				'_transient_timeout_iracing_stats_%'
			)
		);
	}
}
