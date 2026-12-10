<?php
/**
 * Uninstall cleanup for THTheme Maintenance Check for Site Health.
 *
 * Removes all options, transients, and scheduled cron hooks stored by this plugin.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ththeme_mc_enable_lookup' );
delete_option( 'ththeme_mc_workspace_key' );
delete_option( 'ththeme_mc_last_sync' );
delete_transient( 'ththeme_mc_plugin_audit_v2' );
wp_clear_scheduled_hook( 'ththeme_mc_weekly_sync' );
