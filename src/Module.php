<?php
namespace TLDers\Uptime;

use TLDers\Core\Features;
use TLDers\Core\Fields;
use TLDers\Core\Module as Base;
use TLDers\Core\Plugin;
use WP_Error;
use WP_Post;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class Module extends Base {

	public const CPT    = 'tlders_monitor';
	public const PREFIX = '_tlders_up_';
	public const CRON   = 'tlders_uptime_run';
	public const DAILY  = 'tlders_uptime_daily';

	public function slug(): string {
		return 'uptime';
	}

	public function name(): string {
		return 'TLDers Uptime Monitor';
	}

	public function version(): string {
		return '0.2.0';
	}

	public function description(): string {
		return __( 'Website uptime and response-time monitoring with alerts and a status page.', 'tlders-uptime-monitor' );
	}

	public function shortcodes(): array {
		return array( 'tlders_status' );
	}

	protected function menu_title(): string {
		return __( 'Uptime Settings', 'tlders-uptime-monitor' );
	}

	public function settings_fields(): array {
		return array(
			'alert_email' => array( 'type' => 'email', 'label' => __( 'Alert email', 'tlders-uptime-monitor' ), 'default' => get_option( 'admin_email' ) ),
			'webhook_url' => array( 'type' => 'url', 'label' => __( 'Webhook URL', 'tlders-uptime-monitor' ), 'default' => '', 'description' => __( 'Optional. Slack or Discord incoming webhook; receives a JSON message on every down/up change.', 'tlders-uptime-monitor' ) ),
			'confirm'     => array( 'type' => 'number', 'label' => __( 'Failed checks before alerting', 'tlders-uptime-monitor' ), 'default' => 2, 'min' => 1, 'description' => __( '2 = a site must fail twice in a row before it counts as down (avoids false alarms).', 'tlders-uptime-monitor' ) ),
			'retention'   => array( 'type' => 'number', 'label' => __( 'Keep check history (days)', 'tlders-uptime-monitor' ), 'default' => 90, 'min' => 7 ),
			'status_title' => array( 'type' => 'text', 'label' => __( 'Status page title', 'tlders-uptime-monitor' ), 'default' => __( 'System status', 'tlders-uptime-monitor' ) ),
		);
	}

	public function free_features(): array {
		return array(
			__( 'Monitors with parallel checks every 5 to 60 minutes', 'tlders-uptime-monitor' ),
			__( 'Status codes, "page must contain" text and timeouts', 'tlders-uptime-monitor' ),
			__( 'Down and up alerts by email, Slack or Discord, without false alarms', 'tlders-uptime-monitor' ),
			__( 'Public status page with 90-day history', 'tlders-uptime-monitor' ),
		);
	}

	public function pro_features(): array {
		return array(
			'uptime.incidents'   => array( 'label' => __( 'Incidents on the status page', 'tlders-uptime-monitor' ), 'description' => __( 'Post incident updates (investigating, identified, monitoring, resolved) that appear on your status page, with an incident history.', 'tlders-uptime-monitor' ) ),
			'uptime.maintenance' => array( 'label' => __( 'Maintenance windows', 'tlders-uptime-monitor' ), 'description' => __( 'Schedule maintenance: alerts pause for the affected monitors and the status page announces it.', 'tlders-uptime-monitor' ) ),
			'uptime.reports'     => array( 'label' => __( 'Monthly uptime report', 'tlders-uptime-monitor' ), 'description' => __( 'An email on the 1st of each month with uptime, response time and failed checks per monitor for the month before.', 'tlders-uptime-monitor' ) ),
		);
	}

	public static function fields(): array {
		return array(
			'url'      => array( 'type' => 'url', 'label' => __( 'URL to check', 'tlders-uptime-monitor' ), 'public' => false ),
			'keyword'  => array( 'type' => 'string', 'label' => __( 'Page must contain', 'tlders-uptime-monitor' ), 'public' => false, 'help' => __( 'Optional text that must appear in the page (uses GET instead of HEAD).', 'tlders-uptime-monitor' ) ),
			'expect'   => array( 'type' => 'string', 'label' => __( 'Expected status codes', 'tlders-uptime-monitor' ), 'public' => false, 'default' => '200-399', 'help' => __( 'e.g. 200-399, 200, or 200,401', 'tlders-uptime-monitor' ) ),
			'interval' => array( 'type' => 'select', 'label' => __( 'Check every', 'tlders-uptime-monitor' ), 'public' => false, 'default' => '5', 'options' => array( '5' => __( '5 minutes', 'tlders-uptime-monitor' ), '10' => __( '10 minutes', 'tlders-uptime-monitor' ), '15' => __( '15 minutes', 'tlders-uptime-monitor' ), '30' => __( '30 minutes', 'tlders-uptime-monitor' ), '60' => __( '1 hour', 'tlders-uptime-monitor' ) ) ),
			'timeout'  => array( 'type' => 'integer', 'label' => __( 'Timeout (seconds)', 'tlders-uptime-monitor' ), 'public' => false, 'default' => 10 ),
			'alerts'   => array( 'type' => 'select', 'label' => __( 'Send alerts', 'tlders-uptime-monitor' ), 'public' => false, 'default' => 'yes', 'options' => array( 'yes' => __( 'Yes', 'tlders-uptime-monitor' ), 'no' => __( 'No', 'tlders-uptime-monitor' ) ) ),
			'public'   => array( 'type' => 'select', 'label' => __( 'Show on status page', 'tlders-uptime-monitor' ), 'public' => false, 'default' => 'yes', 'options' => array( 'yes' => __( 'Yes', 'tlders-uptime-monitor' ), 'no' => __( 'No', 'tlders-uptime-monitor' ) ) ),
		);
	}

	protected function hooks(): void {
		add_filter( 'cron_schedules', static fn( $s ) => $s + array( 'tlders_five_minutes' => array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Every 5 minutes' ) ) );
		add_action( self::CRON, array( $this, 'run_due' ) );
		add_action( self::DAILY, fn() => Store::purge( (int) $this->setting( 'retention' ) ) );
		add_action( 'admin_init', array( Store::class, 'maybe_upgrade' ) );
		add_action( 'add_meta_boxes_' . self::CPT, array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . self::CPT, array( $this, 'save' ), 10, 2 );
		add_action( 'before_delete_post', static function ( $id ) {
			if ( self::CPT === get_post_type( $id ) ) {
				Store::delete_monitor( (int) $id );
			}
		} );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_tlders_uptime_check', array( $this, 'check_now' ) );
	}

	public function init(): void {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array( 'name' => __( 'Uptime Monitors', 'tlders-uptime-monitor' ), 'singular_name' => __( 'Monitor', 'tlders-uptime-monitor' ), 'add_new_item' => __( 'Add Monitor', 'tlders-uptime-monitor' ), 'edit_item' => __( 'Edit Monitor', 'tlders-uptime-monitor' ), 'all_items' => __( 'Uptime Monitors', 'tlders-uptime-monitor' ) ),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => Plugin::MENU_SLUG,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array( 'create_posts' => 'manage_options' ),
				'map_meta_cap'    => true,
				'rewrite'         => false,
			)
		);
		Fields::register( self::CPT, self::PREFIX, self::fields() );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'tlders_five_minutes', self::CRON );
		}
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
		add_shortcode( 'tlders_status', array( $this, 'shortcode_status' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			Plugin::REST_NAMESPACE,
			'/uptime/run',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'permission_callback' => static fn( WP_REST_Request $r ) => hash_equals( self::cron_key(), (string) $r['key'] ),
				'callback'            => fn() => array( 'checked' => $this->run_due() ),
			)
		);
	}

	public static function cron_key(): string {
		$key = (string) get_option( 'tlders_uptime_key' );
		if ( strlen( $key ) < 32 ) {
			$key = wp_generate_password( 40, false );
			update_option( 'tlders_uptime_key', $key, false );
		}
		return $key;
	}

	/* --------------------------------------------------------------- Checking */

	public function monitor( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || self::CPT !== $post->post_type ) {
			return null;
		}
		$m = array( 'id' => $id, 'name' => get_the_title( $post ), 'status' => $post->post_status ) + Fields::values( $id, self::PREFIX, self::fields(), true );
		foreach ( array( 'state' => 'unknown', 'since' => 0, 'fails' => 0, 'last' => 0, 'last_ms' => 0, 'last_code' => 0, 'last_error' => '' ) as $k => $default ) {
			$v       = get_post_meta( $id, self::PREFIX . $k, true );
			$m[ $k ] = '' === $v ? $default : ( is_int( $default ) ? (int) $v : (string) $v );
		}
		return $m;
	}

	/** @return int Number of monitors checked. */
	public function run_due( bool $force = false, array $only = array() ): int {
		$ids = get_posts( array( 'post_type' => self::CPT, 'post_status' => 'publish', 'numberposts' => 200, 'fields' => 'ids' ) );
		$due = array();
		foreach ( $ids as $id ) {
			if ( $only && ! in_array( (int) $id, $only, true ) ) {
				continue;
			}
			$m = $this->monitor( (int) $id );
			if ( ! $m || ! $m['url'] ) {
				continue;
			}
			// 30s tolerance so a 5-minute monitor is not skipped when cron runs slightly early.
			if ( $force || $m['last'] + (int) $m['interval'] * MINUTE_IN_SECONDS - 30 <= time() ) {
				$due[ (int) $id ] = $m;
			}
		}
		if ( ! $due ) {
			return 0;
		}
		foreach ( Checker::run( $due ) as $id => $result ) {
			$this->apply_result( $due[ $id ], $result );
		}
		return count( $due );
	}

	/** Store a result and handle down/up transitions. */
	public function apply_result( array $m, array $r, ?int $now = null ): void {
		$now = $now ?? time();
		Store::record( $m['id'], $r['ok'], $r['code'], $r['ms'], $r['error'], $now );
		$meta = array( 'last' => $now, 'last_ms' => $r['ms'], 'last_code' => $r['code'], 'last_error' => $r['error'] );

		if ( $r['ok'] ) {
			$meta['fails'] = 0;
			if ( 'down' === $m['state'] ) {
				$this->alert( $m, 'up', $r, $now - (int) $m['since'] );
			}
			if ( 'up' !== $m['state'] ) {
				$meta['state'] = 'up';
				$meta['since'] = $now;
			}
		} else {
			$meta['fails'] = $m['fails'] + 1;
			if ( 'down' !== $m['state'] && $meta['fails'] >= max( 1, (int) $this->setting( 'confirm' ) ) ) {
				$meta['state'] = 'down';
				$meta['since'] = $now;
				$this->alert( $m, 'down', $r, 0 );
			}
		}
		foreach ( $meta as $k => $v ) {
			update_post_meta( $m['id'], self::PREFIX . $k, $v );
		}
	}

	private function alert( array $m, string $state, array $r, int $downtime ): void {
		/**
		 * Whether to send this down/up alert (TLDers Pro holds alerts back during maintenance windows).
		 */
		if ( 'no' === $m['alerts'] || ! apply_filters( 'tlders_uptime_send_alert', true, $m, $state, $r ) ) {
			return;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( 'down' === $state ) {
			/* translators: 1: monitor, 2: reason */
			$text = sprintf( __( '🔴 %1$s is DOWN: %2$s', 'tlders-uptime-monitor' ), $m['name'], $r['error'] ?: (string) $r['code'] );
		} else {
			/* translators: 1: monitor, 2: duration */
			$text = sprintf( __( '🟢 %1$s is back UP after %2$s', 'tlders-uptime-monitor' ), $m['name'], human_time_diff( 0, max( 60, $downtime ) ) );
		}
		$to = (string) $this->setting( 'alert_email' );
		if ( is_email( $to ) ) {
			wp_mail( $to, '[' . $site . '] ' . $text, $text . "\n\n" . $m['url'] . "\n" . admin_url( 'edit.php?post_type=' . self::CPT ) );
		}
		$hook = (string) $this->setting( 'webhook_url' );
		if ( $hook ) {
			wp_safe_remote_post(
				$hook,
				array(
					'timeout'  => 5,
					'blocking' => false,
					'headers'  => array( 'Content-Type' => 'application/json' ),
					'body'     => wp_json_encode( array( 'text' => $text . ' ' . $m['url'], 'content' => $text . ' ' . $m['url'] ) ), // Slack uses "text", Discord "content".
				)
			);
		}
		do_action( 'tlders_uptime_alert', $m, $state, $r );
	}

	/* --------------------------------------------------------------- Admin */

	public function add_meta_box(): void {
		add_meta_box( 'tlders_up', __( 'Monitor', 'tlders-uptime-monitor' ), array( $this, 'render_meta_box' ), self::CPT, 'normal', 'high' );
	}

	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'tlders_up_save', 'tlders_up_nonce' );
		Fields::render_table( $post->ID, self::PREFIX, self::fields(), 'tlders_up' );
		echo '<p class="description">' . esc_html__( 'The title is the name visitors see on the status page; the URL is never shown publicly.', 'tlders-uptime-monitor' ) . '</p>';
	}

	public function save( int $post_id, WP_Post $post ): void {
		if ( ! Fields::can_save( $post_id, 'tlders_up_nonce', 'tlders_up_save' ) ) {
			return;
		}
		$in = Fields::posted( 'tlders_up' );
		if ( isset( $in['timeout'] ) ) {
			$in['timeout'] = (string) max( 2, min( 30, (int) $in['timeout'] ) );
		}
		Fields::save( $post_id, self::PREFIX, self::fields(), $in );
	}

	public function columns( array $cols ): array {
		return array(
			'cb'             => $cols['cb'],
			'title'          => __( 'Monitor', 'tlders-uptime-monitor' ),
			'tlders_state'   => __( 'Status', 'tlders-uptime-monitor' ),
			'tlders_up24'    => __( '24 h', 'tlders-uptime-monitor' ),
			'tlders_up30'    => __( '30 days', 'tlders-uptime-monitor' ),
			'tlders_ms'      => __( 'Response', 'tlders-uptime-monitor' ),
			'tlders_last'    => __( 'Last check', 'tlders-uptime-monitor' ),
		);
	}

	public function column( string $col, int $id ): void {
		$m = $this->monitor( $id );
		if ( ! $m ) {
			return;
		}
		switch ( $col ) {
			case 'tlders_state':
				$colors = array( 'up' => '#00a32a', 'down' => '#d63638', 'unknown' => '#8c8f94' );
				$labels = array( 'up' => __( 'Up', 'tlders-uptime-monitor' ), 'down' => __( 'Down', 'tlders-uptime-monitor' ), 'unknown' => __( 'Not checked yet', 'tlders-uptime-monitor' ) );
				printf( '<span style="color:%s;font-weight:600">● %s</span>', esc_attr( $colors[ $m['state'] ] ?? '#8c8f94' ), esc_html( $labels[ $m['state'] ] ?? $m['state'] ) );
				if ( $m['since'] && 'unknown' !== $m['state'] ) {
					/* translators: %s duration */
					echo '<br><small>' . esc_html( sprintf( __( 'for %s', 'tlders-uptime-monitor' ), human_time_diff( $m['since'] ) ) ) . '</small>';
				}
				if ( 'down' === $m['state'] && $m['last_error'] ) {
					echo '<br><small>' . esc_html( $m['last_error'] ) . '</small>';
				}
				echo '<br><small><code>' . esc_html( $m['url'] ) . '</code></small>';
				break;
			case 'tlders_up24':
			case 'tlders_up30':
				$u = Store::uptime( $id, 'tlders_up24' === $col ? DAY_IN_SECONDS : 30 * DAY_IN_SECONDS );
				echo null === $u ? '—' : esc_html( number_format_i18n( $u, 2 ) . '%' );
				break;
			case 'tlders_ms':
				$avg = Store::avg_ms( $id, DAY_IN_SECONDS );
				echo null === $avg ? '—' : esc_html( $avg . ' ms' );
				break;
			case 'tlders_last':
				echo $m['last'] ? esc_html( sprintf( /* translators: %s time */ __( '%s ago', 'tlders-uptime-monitor' ), human_time_diff( $m['last'] ) ) ) : '—';
				break;
		}
	}

	public function row_actions( array $actions, WP_Post $post ): array {
		if ( self::CPT === $post->post_type && 'publish' === $post->post_status && current_user_can( 'manage_options' ) ) {
			$url                    = wp_nonce_url( admin_url( 'admin-post.php?action=tlders_uptime_check&monitor=' . $post->ID ), 'tlders_uptime_check_' . $post->ID );
			$actions['tlders_check'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check now', 'tlders-uptime-monitor' ) . '</a>';
		}
		return $actions;
	}

	public function check_now(): void {
		$id = isset( $_GET['monitor'] ) ? absint( $_GET['monitor'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked next.
		check_admin_referer( 'tlders_uptime_check_' . $id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'tlders-uptime-monitor' ) );
		}
		$this->run_due( true, array( $id ) );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::CPT ) );
		exit;
	}

	protected function render_settings_extra(): void {
		$url = rest_url( Plugin::REST_NAMESPACE . '/uptime/run' ) . '?key=' . self::cron_key();
		echo '<h2>' . esc_html__( 'Reliable checks with a real cron job', 'tlders-uptime-monitor' ) . '</h2>';
		echo '<p>' . esc_html__( 'WP-Cron only runs when your site gets visits, so checks can be late on quiet sites. For checks every 5 minutes, add this to your server\'s crontab (or any external cron service):', 'tlders-uptime-monitor' ) . '</p>';
		echo '<pre style="white-space:pre-wrap;word-break:break-all;background:#f6f7f7;padding:1em">*/5 * * * * curl -fsS "' . esc_html( $url ) . '" &gt;/dev/null</pre>';
		echo '<p class="description">' . esc_html__( 'Keep this URL private: the key lets anyone trigger checks (it cannot change anything else).', 'tlders-uptime-monitor' ) . '</p>';
		/** TLDers Pro adds its uptime tools (e.g. "Send report now") here. */
		do_action( 'tlders_uptime_settings_extra', $this );
		foreach ( array_keys( $this->pro_features() ) as $id ) {
			if ( ! Features::can_use( $id ) ) {
				echo Features::locked( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in locked().
			}
		}
	}

	/* ------------------------------------------------------------ Status page */

	public function shortcode_status( $atts ): string {
		$atts = shortcode_atts( array( 'days' => 90, 'title' => '' ), $atts, 'tlders_status' );
		$days = max( 7, min( 90, (int) $atts['days'] ) );
		$this->enqueue_assets();

		$key  = 'tlders_status_html_' . md5( $days . '|' . $atts['title'] . '|' . get_locale() );
		$html = get_transient( $key );
		if ( is_string( $html ) ) {
			return $html;
		}

		$monitors = array();
		foreach ( get_posts( array( 'post_type' => self::CPT, 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids' ) ) as $id ) {
			$m = $this->monitor( (int) $id );
			if ( $m && 'no' !== $m['public'] ) {
				$monitors[] = $m;
			}
		}
		if ( ! $monitors ) {
			return '';
		}

		$down    = count( array_filter( $monitors, static fn( $m ) => 'down' === $m['state'] ) );
		$overall = 0 === $down ? array( 'ok', __( 'All systems operational', 'tlders-uptime-monitor' ) ) : ( $down === count( $monitors ) ? array( 'bad', __( 'Major outage', 'tlders-uptime-monitor' ) ) : array( 'warn', __( 'Partial outage', 'tlders-uptime-monitor' ) ) );

		$html  = '<div class="tlders-tool tlders-status">';
		$html .= '<h2 class="tlders-status__title">' . esc_html( $atts['title'] ?: (string) $this->setting( 'status_title' ) ) . '</h2>';
		$html .= '<p class="tlders-status__overall is-' . esc_attr( $overall[0] ) . '">' . esc_html( $overall[1] ) . '</p>';
		/** Extra status page content above the monitors (TLDers Pro adds incidents and maintenance here). */
		$html .= (string) apply_filters( 'tlders_status_before', '', $monitors, $days );
		foreach ( $monitors as $m ) {
			$daily = Store::daily( $m['id'], $days );
			$u30   = Store::uptime( $m['id'], 30 * DAY_IN_SECONDS );
			$ms    = Store::avg_ms( $m['id'], DAY_IN_SECONDS );
			$state = array( 'up' => __( 'Operational', 'tlders-uptime-monitor' ), 'down' => __( 'Down', 'tlders-uptime-monitor' ), 'unknown' => __( 'Waiting for first check', 'tlders-uptime-monitor' ) )[ $m['state'] ] ?? '';

			$html .= '<section class="tlders-status__item"><header><span class="tlders-status__name">' . esc_html( $m['name'] ) . '</span><span class="tlders-status__state is-' . esc_attr( $m['state'] ) . '">' . esc_html( $state ) . '</span></header>';
			$html .= '<div class="tlders-status__bars" role="img" aria-label="' . esc_attr( sprintf( /* translators: 1: days, 2: percent */ __( 'Uptime over the last %1$d days: %2$s', 'tlders-uptime-monitor' ), $days, null === $u30 ? '—' : number_format_i18n( $u30, 2 ) . '%' ) ) . '">';
			for ( $i = $days - 1; $i >= 0; $i-- ) {
				$day   = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
				$pct   = $daily[ $day ] ?? null;
				$class = null === $pct ? 'none' : ( $pct >= 99.9 ? 'ok' : ( $pct >= 95 ? 'warn' : 'bad' ) );
				$tip   = $day . ': ' . ( null === $pct ? __( 'no data', 'tlders-uptime-monitor' ) : number_format_i18n( $pct, 2 ) . '%' );
				$html .= '<span class="is-' . $class . '" title="' . esc_attr( $tip ) . '"></span>';
			}
			$html .= '</div><footer><span>' . esc_html( sprintf( /* translators: %d days */ __( '%d days ago', 'tlders-uptime-monitor' ), $days ) ) . '</span>';
			$html .= '<span>' . ( null === $u30 ? '' : esc_html( sprintf( /* translators: %s percent */ __( '%s uptime (30 days)', 'tlders-uptime-monitor' ), number_format_i18n( $u30, 2 ) . '%' ) ) ) . ( null === $ms ? '' : ' · ' . esc_html( $ms . ' ms' ) ) . '</span>';
			$html .= '<span>' . esc_html__( 'Today', 'tlders-uptime-monitor' ) . '</span></footer></section>';
		}
		/** Extra status page content below the monitors (TLDers Pro adds past incidents here). */
		$html .= (string) apply_filters( 'tlders_status_after', '', $monitors, $days );
		$html .= '</div>';
		set_transient( $key, $html, MINUTE_IN_SECONDS );
		return $html;
	}
}
