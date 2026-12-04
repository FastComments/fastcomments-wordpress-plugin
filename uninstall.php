<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes everything the plugin stored for the current site. Self-contained on purpose: deleting a plugin must never
 * fatal on a missing file, so a partially installed plugin (e.g. a folder missing core/) stays uninstallable.
 */
function fc_uninstall_site() {
	global $wpdb;

	$option_names = array(
		'fastcomments_token',
		'fastcomments_tenant_id',
		'fastcomments_token_validated',
		'fastcomments_connection_token',
		'fastcomments_token_domain_sent',
		'fastcomments_setup',
		'fastcomments_setup_opened_at',
		'fastcomments_sso_key',
		'fastcomments_sso_enabled',
		'fastcomments_site_pin',
		'fastcomments_site_copy_pin',
		'fastcomments_site_server_mismatch',
		'fastcomments_site_notice_emailed',
		'fastcomments_stream_last_fetch_timestamp',
		'fastcomments_stream_last_send_timestamp',
		'fastcomments_stream_last_send_id',
		'fastcomments_pending_id_mappings',
		'fastcomments_sso_users_last_sent_id',
		'fastcomments_sso_users_synced_at',
		'fastcomments_comment_sent_count',
		'fastcomments_cron',
		'fastcomments_version',
		'fc_fastcomments_comment_ids_version',
		'fastcomments_log_level',
		'fastcomments_site',
		'fastcomments_cdn',
		'fastcomments_widget',
		'fastcomments_sync_interval',
		'fastcomments_review_eligibility_started',
		'fastcomments_review_snooze_until',
		'fastcomments_review_dismissed',
		'fastcomments_review_action_taken',
		'lock_commandSendComments',
	);
	foreach ( $option_names as $option_name ) {
		delete_option( $option_name );
	}

	wp_clear_scheduled_hook( 'fastcomments_cron_hook' );
	wp_clear_scheduled_hook( 'fastcomments_send_comments_continue_hook' );
	wp_clear_scheduled_hook( 'fastcomments_cron' ); // hook name used by very old versions

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own tables, named from the site's prefix.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fastcomments_comment_ids" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fastcomments_event_ids" );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	delete_metadata( 'comment', 0, 'fastcomments_id', '', true );
}

if ( is_multisite() ) {
	// Each site of a network has its own options and tables, and WordPress only runs this file once.
	$fc_uninstall_offset = 0;
	do {
		$fc_uninstall_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $fc_uninstall_offset ) );
		foreach ( $fc_uninstall_site_ids as $fc_uninstall_site_id ) {
			switch_to_blog( $fc_uninstall_site_id );
			fc_uninstall_site();
			restore_current_blog();
		}
		$fc_uninstall_offset += 100;
	} while ( count( $fc_uninstall_site_ids ) === 100 );
} else {
	fc_uninstall_site();
}
