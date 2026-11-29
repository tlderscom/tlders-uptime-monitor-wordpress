<?php
/**
 * Plugin Name:       TLDers Uptime Monitor
 * Plugin URI:        https://tlders.com/
 * Description:       Website uptime and response-time monitoring: parallel checks, down/up alerts by email or webhook, and a public status page. Shortcode: [tlders_status]
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  tlders-core
 * Author:            TLDers
 * License:           GPL-2.0-or-later
 * Text Domain:       tlders-uptime-monitor
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/src/Store.php';

add_action(
	'tlders_core_loaded',
	static function (): void {
		if ( version_compare( TLDERS_CORE_VERSION, '0.2.0', '<' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Uptime Monitor needs TLDers Core 0.2.0 or newer. Please update TLDers Core.', 'tlders-uptime-monitor' ) . '</p></div>';
				}
			);
			return;
		}
		require_once __DIR__ . '/src/Checker.php';
		require_once __DIR__ . '/src/Module.php';
		( new TLDers\Uptime\Module( __FILE__ ) )->boot();
	}
);

register_activation_hook( __FILE__, array( 'TLDers\Uptime\Store', 'install' ) );

register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'tlders_uptime_run' );
		wp_clear_scheduled_hook( 'tlders_uptime_daily' );
	}
);

add_action(
	'admin_notices',
	static function (): void {
		if ( ! did_action( 'tlders_core_loaded' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Uptime Monitor requires the TLDers Core plugin.', 'tlders-uptime-monitor' ) . '</p></div>';
		}
	}
);
