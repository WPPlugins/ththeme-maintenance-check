<?php
/**
 * Plugin Name:       THTheme Maintenance Check for Site Health
 * Plugin URI:        https://ththeme.net/app/
 * Description:       Adds a read-only Tools > Site Health test flagging installed WordPress.org plugins over 1 or 2 years without updates, plus an optional opt-in connector syncing backend plugin inventory, PHP version and autoload size to THTheme Monitor (/app/).
 * Version:           2.0.3
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            THTheme Editorial Team
 * Author URI:        https://ththeme.net/about/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ththeme-maintenance-check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'THTHEME_MC_CACHE_KEY', 'ththeme_mc_plugin_audit_v2' );
define( 'THTHEME_MC_CACHE_TTL', DAY_IN_SECONDS );
define( 'THTHEME_MC_OPT_LOOKUPS', 'ththeme_mc_enable_lookup' );
define( 'THTHEME_MC_OPT_KEY', 'ththeme_mc_workspace_key' );
define( 'THTHEME_MC_OPT_LAST', 'ththeme_mc_last_sync' );
define( 'THTHEME_MC_CRON_HOOK', 'ththeme_mc_weekly_sync' );

add_filter( 'site_status_tests', 'ththeme_mc_register_site_health_test' );

/**
 * Register the direct Site Health freshness test.
 *
 * @param array<string,mixed> $tests Existing Site Health test definitions.
 * @return array<string,mixed>
 */
function ththeme_mc_register_site_health_test( $tests ) {
	$tests['direct']['ththeme_plugin_freshness'] = array(
		'label' => __( 'Installed plugin update freshness', 'ththeme-maintenance-check' ),
		'test'  => 'ththeme_mc_run_site_health_test',
	);
	return $tests;
}

/**
 * Resolve optional THTheme Monitor workspace key (opt-in only; nothing is transmitted unless configured).
 *
 * @return string
 */
function ththeme_mc_get_workspace_key() {
	if ( defined( 'THTHEME_WORKSPACE_KEY' ) && is_string( THTHEME_WORKSPACE_KEY ) && '' !== THTHEME_WORKSPACE_KEY ) {
		return trim( THTHEME_WORKSPACE_KEY );
	}
	return trim( (string) get_option( THTHEME_MC_OPT_KEY, '' ) );
}

/**
 * Fetch installed plugin slugs directly from the official WordPress.org API (cached 24 hours).
 * Used locally by Tools > Site Health once explicitly enabled by an administrator.
 *
 * @return array<string,array<string,mixed>>|WP_Error
 */
function ththeme_mc_fetch_wporg_freshness() {
	$cached = get_transient( THTHEME_MC_CACHE_KEY );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$installed = get_plugins();
	$slugs     = array();
	foreach ( array_keys( $installed ) as $file ) {
		$dir = dirname( $file );
		if ( '.' !== $dir && preg_match( '/^[a-z0-9][a-z0-9._-]{0,79}$/i', $dir ) ) {
			$slugs[] = strtolower( $dir );
		}
	}
	$slugs = array_slice( array_values( array_unique( $slugs ) ), 0, 50 );
	if ( empty( $slugs ) ) {
		return array();
	}

	$query = array(
		'action'                        => 'plugin_information',
		'request[fields][sections]'     => 0,
		'request[fields][description]'  => 0,
		'request[fields][versions]'     => 0,
		'request[fields][screenshots]'  => 0,
		'request[fields][contributors]' => 0,
		'request[fields][ratings]'      => 0,
		'request[fields][reviews]'      => 0,
		'request[fields][banners]'      => 0,
		'request[fields][icons]'        => 0,
		'request[fields][last_updated]' => 1,
		'request[fields][tested]'       => 1,
		'request[fields][requires_php]' => 1,
	);
	$url   = 'https://api.wordpress.org/plugins/info/1.2/?' . http_build_query( $query );
	foreach ( $slugs as $slug ) {
		$url .= '&' . rawurlencode( 'request[slugs][]' ) . '=' . rawurlencode( $slug );
	}

	$res = wp_safe_remote_get( $url, array( 'timeout' => 8 ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'ththeme_wporg_unavailable' );
	}
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'ththeme_wporg_unavailable' );
	}

	$out = array();
	foreach ( $slugs as $slug ) {
		if ( empty( $data[ $slug ] ) || ! is_array( $data[ $slug ] ) || empty( $data[ $slug ]['slug'] ) ) {
			continue;
		}
		$it           = $data[ $slug ];
		$out[ $slug ] = array(
			'name'         => isset( $it['name'] ) ? wp_strip_all_tags( html_entity_decode( (string) $it['name'], ENT_QUOTES, 'UTF-8' ) ) : $slug,
			'last_updated' => isset( $it['last_updated'] ) ? substr( (string) $it['last_updated'], 0, 10 ) : '',
			'tested'       => ! empty( $it['tested'] ) ? (string) $it['tested'] : '',
			'requires_php' => ! empty( $it['requires_php'] ) ? (string) $it['requires_php'] : '',
		);
	}
	set_transient( THTHEME_MC_CACHE_KEY, $out, THTHEME_MC_CACHE_TTL );
	return $out;
}

/**
 * Evaluate installed plugins using fixed update-date thresholds (Aging >1 yr, Stale >2 yr).
 *
 * @return array<string,mixed>
 */
function ththeme_mc_run_site_health_test() {
	if ( ! get_option( THTHEME_MC_OPT_LOOKUPS ) ) {
		return array(
			'label'       => __( 'Plugin update check is disabled', 'ththeme-maintenance-check' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Maintenance', 'ththeme-maintenance-check' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Enable WordPress.org lookups in THTheme Settings to check update dates.', 'ththeme-maintenance-check' ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'tools.php?page=ththeme-sync' ) ) . '">' . esc_html__( 'Open THTheme Settings', 'ththeme-maintenance-check' ) . '</a></p>',
			'test'        => 'ththeme_plugin_freshness',
		);
	}
	$records = ththeme_mc_fetch_wporg_freshness();
	if ( is_wp_error( $records ) || empty( $records ) ) {
		return array(
			'label'       => __( 'WordPress.org plugin update dates could not be confirmed', 'ththeme-maintenance-check' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => __( 'Maintenance', 'ththeme-maintenance-check' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'The directory may be temporarily unavailable, or none of the checked plugin folders matched a public listing.', 'ththeme-maintenance-check' ) . '</p>',
			'actions'     => '',
			'test'        => 'ththeme_plugin_freshness',
		);
	}
	$now   = time();
	$stale = array();
	$aging = array();

	foreach ( $records as $rec ) {
		if ( empty( $rec['last_updated'] ) ) {
			continue;
		}
		$ts = strtotime( $rec['last_updated'] . ' UTC' );
		if ( ! $ts ) {
			continue;
		}
		$days = (int) floor( ( $now - $ts ) / DAY_IN_SECONDS );
		$row  = sprintf(
			/* translators: 1: plugin name, 2: last updated date (YYYY-MM-DD), 3: tested up to WordPress version. */
			esc_html__( '%1$s (last updated %2$s, tested up to %3$s)', 'ththeme-maintenance-check' ),
			esc_html( $rec['name'] ),
			esc_html( $rec['last_updated'] ),
			esc_html( $rec['tested'] ? $rec['tested'] : __( 'n/a', 'ththeme-maintenance-check' ) )
		);
		if ( $days > 730 ) {
			$stale[] = $row;
		} elseif ( $days > 365 ) {
			$aging[] = $row;
		}
	}

	if ( empty( $stale ) && empty( $aging ) ) {
		return array(
			'label'       => __( 'All checked WordPress.org plugins updated within the last year', 'ththeme-maintenance-check' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'ththeme-maintenance-check' ),
				'color' => 'blue',
			),
			'description' => '<p>' . sprintf(
				/* translators: %d: number of plugins checked. */
				esc_html__( 'Checked %d installed plugins listed on WordPress.org. None crossed 12 months without a release.', 'ththeme-maintenance-check' ),
				count( $records )
			) . '</p>',
			'actions'     => '',
			'test'        => 'ththeme_plugin_freshness',
		);
	}

	$desc = '';
	if ( ! empty( $stale ) ) {
		$desc .= '<p><strong>' . esc_html__( 'Stale (over 2 years without an update):', 'ththeme-maintenance-check' ) . '</strong></p><ul><li>' . implode( '</li><li>', $stale ) . '</li></ul>';
	}
	if ( ! empty( $aging ) ) {
		$desc .= '<p><strong>' . esc_html__( 'Aging (1 to 2 years without an update):', 'ththeme-maintenance-check' ) . '</strong></p><ul><li>' . implode( '</li><li>', $aging ) . '</li></ul>';
	}
	$desc .= '<p>' . esc_html__( 'Review older releases on staging before upgrading WordPress core or PHP.', 'ththeme-maintenance-check' ) . '</p>';

	return array(
		'label'       => sprintf(
			/* translators: 1: number of stale plugins, 2: number of aging plugins. */
			__( '%1$d stale and %2$d aging WordPress.org plugins detected', 'ththeme-maintenance-check' ),
			count( $stale ),
			count( $aging )
		),
		'status'      => 'recommended',
		'badge'       => array(
			'label' => __( 'Security', 'ththeme-maintenance-check' ),
			'color' => 'orange',
		),
		'description' => $desc,
		'actions'     => '<p><a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Review installed plugins', 'ththeme-maintenance-check' ) . '</a></p>',
		'test'        => 'ththeme_plugin_freshness',
	);
}

/**
 * Push read-only plugin/theme slugs, PHP/WP versions, and wp_options autoload byte size
 * to the admin's own THTheme Monitor (/app/) workspace. Sends zero user data, emails, or DB rows.
 *
 * @return array<string,mixed>
 */
function ththeme_mc_push_inventory() {
	$key = ththeme_mc_get_workspace_key();
	if ( ! preg_match( '/^tht_live_[a-f0-9]{24,64}$/i', $key ) ) {
		return array(
			'ok'      => false,
			'message' => __( 'Missing or invalid workspace key (expected tht_live_...).', 'ththeme-maintenance-check' ),
		);
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	// Match WordPress Site Health's measurement, including on WordPress 6.4 and 6.5.
	$autoload_bytes = 0;
	foreach ( wp_load_alloptions() as $option_value ) {
		if ( is_array( $option_value ) || is_object( $option_value ) ) {
			$option_value = maybe_serialize( $option_value );
		}
		$autoload_bytes += strlen( (string) $option_value );
	}
	$active_list = (array) get_option( 'active_plugins', array() );
	$plugins     = array();
	foreach ( get_plugins() as $file => $meta ) {
		$dir = dirname( $file );
		if ( '.' === $dir ) {
			continue;
		}
		$plugins[] = array(
			'slug'    => strtolower( sanitize_key( $dir ) ),
			'name'    => wp_strip_all_tags( (string) ( $meta['Name'] ?? $dir ) ),
			'version' => (string) ( $meta['Version'] ?? '' ),
			'active'  => in_array( $file, $active_list, true ),
		);
	}
	$theme = wp_get_theme();
	$body  = array(
		'action'         => 'ingest_wp',
		'url'            => home_url( '/' ),
		'label'          => get_bloginfo( 'name' ),
		'wp_version'     => get_bloginfo( 'version' ),
		'php_version'    => PHP_VERSION,
		'autoload_bytes' => $autoload_bytes,
		'theme'          => array(
			'slug'    => strtolower( $theme->get_stylesheet() ),
			'name'    => wp_strip_all_tags( (string) $theme->get( 'Name' ) ),
			'version' => (string) $theme->get( 'Version' ),
		),
		'plugins'        => array_slice( $plugins, 0, 80 ),
	);

	$res = wp_safe_remote_post(
		'https://ththeme.net/api/workspace',
		array(
			'timeout' => 12,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json; charset=utf-8',
			),
			'body'    => wp_json_encode( $body ),
		)
	);
	if ( is_wp_error( $res ) ) {
		$out = array(
			'ok'      => false,
			'time'    => gmdate( 'c' ),
			'message' => $res->get_error_message(),
		);
	} else {
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array(
			'ok'      => 200 === $code && ! empty( $json['ingested'] ),
			'time'    => gmdate( 'c' ),
			'message' => isset( $json['summary'] ) ? (string) $json['summary'] : ( isset( $json['error'] ) ? (string) $json['error'] : 'HTTP ' . $code ),
		);
	}
	update_option( THTHEME_MC_OPT_LAST, $out, false );
	return $out;
}
add_action( THTHEME_MC_CRON_HOOK, 'ththeme_mc_push_inventory' );

add_action( 'admin_menu', 'ththeme_mc_register_admin_menu' );

/**
 * Register the Tools > THTheme Settings page.
 */
function ththeme_mc_register_admin_menu() {
	add_management_page(
		__( 'THTheme Settings', 'ththeme-maintenance-check' ),
		__( 'THTheme Settings', 'ththeme-maintenance-check' ),
		'manage_options',
		'ththeme-sync',
		'ththeme_mc_render_settings_page'
	);
}

/**
 * Render the Tools > THTheme Settings page.
 */
function ththeme_mc_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice      = '';
	$notice_type = 'info';
	if ( isset( $_POST['ththeme_mc_save_lookup'] ) && check_admin_referer( 'ththeme_mc_lookup_settings' ) ) {
		update_option( THTHEME_MC_OPT_LOOKUPS, isset( $_POST['ththeme_mc_lookup'] ) ? 1 : 0, false );
		delete_transient( THTHEME_MC_CACHE_KEY );
		$notice = __( 'Lookup settings saved.', 'ththeme-maintenance-check' );
	}
	if ( isset( $_POST['ththeme_mc_save'] ) && check_admin_referer( 'ththeme_mc_settings' ) ) {
		$raw_key = isset( $_POST['ththeme_mc_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ththeme_mc_key'] ) ) ) : '';
		if ( '' !== $raw_key && ! preg_match( '/^tht_live_[a-f0-9]{24,64}$/i', $raw_key ) ) {
			$notice_type = 'error';
			$notice      = __( 'Invalid workspace key format. Expected a key starting with tht_live_.', 'ththeme-maintenance-check' );
		} else {
			update_option( THTHEME_MC_OPT_KEY, $raw_key, false );
			if ( '' !== $raw_key && ! wp_next_scheduled( THTHEME_MC_CRON_HOOK ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', THTHEME_MC_CRON_HOOK );
			} elseif ( '' === $raw_key ) {
				wp_clear_scheduled_hook( THTHEME_MC_CRON_HOOK );
			}
			$notice = '' === $raw_key
				? __( 'Workspace key cleared and scheduled sync stopped.', 'ththeme-maintenance-check' )
				: __( 'Workspace key saved.', 'ththeme-maintenance-check' );
		}
	}
	if ( isset( $_POST['ththeme_mc_sync_now'] ) && check_admin_referer( 'ththeme_mc_settings' ) ) {
		$r           = ththeme_mc_push_inventory();
		$notice_type = $r['ok'] ? 'success' : 'error';
		$notice      = sprintf(
			/* translators: %s: sync status message. */
			$r['ok'] ? __( 'Synced: %s', 'ththeme-maintenance-check' ) : __( 'Sync error: %s', 'ththeme-maintenance-check' ),
			(string) $r['message']
		);
	}
	$cur_key = ththeme_mc_get_workspace_key();
	$last    = get_option( THTHEME_MC_OPT_LAST, array() );
	echo '<div class="wrap"><h1>' . esc_html__( 'THTheme Settings', 'ththeme-maintenance-check' ) . '</h1>';
	if ( $notice ) {
		echo '<div class="notice notice-' . esc_attr( $notice_type ) . '"><p>' . esc_html( $notice ) . '</p></div>';
	}
	echo '<h2>' . esc_html__( 'Plugin update checks', 'ththeme-maintenance-check' ) . '</h2><form method="post">';
	wp_nonce_field( 'ththeme_mc_lookup_settings' );
	echo '<label><input type="checkbox" name="ththeme_mc_lookup" value="1" ' . checked( (bool) get_option( THTHEME_MC_OPT_LOOKUPS ), true, false ) . '> ' . esc_html__( 'Allow Site Health to send up to 50 installed plugin folder slugs to api.wordpress.org to retrieve update dates.', 'ththeme-maintenance-check' ) . '</label>';
	echo '<p class="description"><a href="' . esc_url( 'https://wordpress.org/about/privacy/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'WordPress.org Privacy Policy', 'ththeme-maintenance-check' ) . '</a></p>';
	submit_button( __( 'Save Lookup Settings', 'ththeme-maintenance-check' ), 'primary', 'ththeme_mc_save_lookup' );
	echo '</form><h2>' . esc_html__( 'THTheme Monitor Sync', 'ththeme-maintenance-check' ) . '</h2>';
	echo '<p>' . esc_html__( 'Enter a workspace key to enable optional inventory sync to THTheme.', 'ththeme-maintenance-check' ) . '</p>';
	echo '<form method="post">';
	wp_nonce_field( 'ththeme_mc_settings' );
	echo '<table class="form-table"><tr><th scope="row"><label for="ththeme_mc_key">' . esc_html__( 'Workspace Key', 'ththeme-maintenance-check' ) . '</label></th><td>';
	echo '<input type="password" id="ththeme_mc_key" name="ththeme_mc_key" class="regular-text" placeholder="tht_live_..." autocomplete="new-password">';
	if ( $cur_key ) {
		echo '<p class="description">' . esc_html__( 'A key is configured. Enter a new key to replace the saved key or save an empty field to clear the saved key.', 'ththeme-maintenance-check' ) . '</p>';
	}
	echo '<p class="description">' . esc_html__( 'Sync sends the site URL and title, WordPress and PHP versions, total autoload bytes, active theme name, slug and version, and up to 80 plugin names, slugs, versions and active states to THTheme (ththeme.net).', 'ththeme-maintenance-check' ) . ' ';
	echo '<a href="' . esc_url( 'https://ththeme.net/terms/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of Service', 'ththeme-maintenance-check' ) . '</a> &middot; ';
	echo '<a href="' . esc_url( 'https://ththeme.net/privacy/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'ththeme-maintenance-check' ) . '</a></p></td></tr></table>';
	submit_button( __( 'Save Key', 'ththeme-maintenance-check' ), 'primary', 'ththeme_mc_save', false );
	echo ' ';
	submit_button( __( 'Sync Inventory Now', 'ththeme-maintenance-check' ), 'secondary', 'ththeme_mc_sync_now', false );
	echo '</form>';
	if ( is_array( $last ) && ! empty( $last['time'] ) ) {
		echo '<p style="margin-top:16px"><strong>' . esc_html__( 'Last sync:', 'ththeme-maintenance-check' ) . '</strong> ' . esc_html( (string) $last['time'] . ' - ' . (string) ( $last['message'] ?? '' ) ) . '</p>';
	}
	echo '</div>';
}

register_deactivation_hook( __FILE__, 'ththeme_mc_deactivate' );

/**
 * Clean up scheduled cron and transient cache on deactivation.
 */
function ththeme_mc_deactivate() {
	wp_clear_scheduled_hook( THTHEME_MC_CRON_HOOK );
	delete_transient( THTHEME_MC_CACHE_KEY );
}
