<?php
/**
 * Uninstall handler.
 *
 * Removes the plugin's settings. Option groups, per-product attachments and
 * uploaded files are merchant content: they are removed only when the
 * "Remove all data on uninstall" setting (option wpm_pcf_remove_data) is on.
 * Order line item meta is never removed: it is part of the order record.
 *
 * @package WPMelon\PCF
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wpm_pcf_groups_version' );
wp_clear_scheduled_hook( 'wpm_pcf_cleanup_uploads' );

if ( 'yes' === get_option( 'wpm_pcf_remove_data', 'no' ) ) {
	$wpm_pcf_group_ids = get_posts(
		[
			'post_type'      => 'wpm_pcf_group',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		]
	);
	foreach ( $wpm_pcf_group_ids as $wpm_pcf_group_id ) {
		wp_delete_post( (int) $wpm_pcf_group_id, true );
	}

	delete_post_meta_by_key( '_wpm_pcf_groups' );

	$wpm_pcf_uploads = wp_upload_dir( null, false );
	$wpm_pcf_dir     = defined( 'WPM_PCF_UPLOAD_DIR' ) && is_string( WPM_PCF_UPLOAD_DIR ) && '' !== WPM_PCF_UPLOAD_DIR
		? untrailingslashit( WPM_PCF_UPLOAD_DIR )
		: trailingslashit( $wpm_pcf_uploads['basedir'] ) . 'wpm-pcf';
	if ( is_dir( $wpm_pcf_dir ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		if ( $wp_filesystem ) {
			$wp_filesystem->delete( $wpm_pcf_dir, true );
		}
	}

	delete_option( 'wpm_pcf_remove_data' );
}

if ( file_exists( __DIR__ . '/pro/uninstall.php' ) ) {
	require __DIR__ . '/pro/uninstall.php';
}
