<?php
/**
 * Uninstall handler.
 *
 * Free and Pro install side by side and share their data. While the other
 * package is installed, active or not, only what belongs to the package being
 * deleted goes (pro/uninstall.php, when this is Pro) and the shared data stays.
 *
 * The last package deleted removes the plugin's settings and the image
 * downloads still waiting after a Pro import (user meta _wpm_pcf_import_media).
 * Option groups, per-product attachments and uploaded files are merchant
 * content, and Pro's cart editing switch (wpm_pcf_cart_editing) and the
 * answer to the review ask (wpm_pcf_review_ask) are the merchant's choices:
 * they are removed only when the "Remove all data on
 * uninstall" setting (option wpm_pcf_remove_data) is on, so deleting a package
 * to reinstall it by hand keeps them.
 * Order line item meta is never removed: it is part of the order record.
 *
 * No functions here: a bulk delete of both packages includes both copies of
 * this file in one request.
 *
 * @package WPMelon\PCF
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// The other package: any plugin folder but this one holding our main file (Free
// and Pro share its name), so a renamed folder counts too. scandir(), not glob():
// a "[" in the path would make glob() find nothing, and that would delete the data.
$wpm_pcf_other_package = false;
foreach ( (array) scandir( WP_PLUGIN_DIR ) as $wpm_pcf_folder ) {
	if ( '.' === $wpm_pcf_folder || '..' === $wpm_pcf_folder ) {
		continue;
	}
	$wpm_pcf_path = WP_PLUGIN_DIR . '/' . $wpm_pcf_folder;
	if ( is_file( $wpm_pcf_path . '/wpmelon-product-customization-fields.php' ) && realpath( $wpm_pcf_path ) !== realpath( __DIR__ ) ) {
		$wpm_pcf_other_package = true;
		break;
	}
}

// Read once: the option is deleted last, after pro/uninstall.php has read it too.
$wpm_pcf_remove_all = ! $wpm_pcf_other_package && 'yes' === get_option( 'wpm_pcf_remove_data', 'no' );

if ( ! $wpm_pcf_other_package ) {
	delete_option( 'wpm_pcf_groups_version' );
	wp_clear_scheduled_hook( 'wpm_pcf_cleanup_uploads' );
	// Image downloads waiting after Pro's import (user meta, any user).
	delete_metadata( 'user', 0, '_wpm_pcf_import_media', '', true );
}

if ( $wpm_pcf_remove_all ) {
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
	// Pro's "Let customers change their options from the cart": a choice kept across a reinstall.
	delete_option( 'wpm_pcf_cart_editing' );
	// The review ask's state: a store that answered it is not asked again after a reinstall.
	delete_option( 'wpm_pcf_review_ask' );
	// Where Pro's import downloaded an image from; the images stay in the media library.
	delete_post_meta_by_key( '_wpm_pcf_source_url' );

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
}

// Pro's data (only in the Pro package). It reads wpm_pcf_remove_data itself.
if ( file_exists( __DIR__ . '/pro/uninstall.php' ) ) {
	require __DIR__ . '/pro/uninstall.php';
}

if ( $wpm_pcf_remove_all ) {
	delete_option( 'wpm_pcf_remove_data' );
}
