<?php
/**
 * Uninstall: remove TapirWP Product Tabs's own data. Data from other plugins is never touched.
 *
 * @package TapirWP Product Tabs
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Keep the data by defining TAPIRTABS_KEEP_DATA in wp-config.php.
 */
if ( defined( 'TAPIRTABS_KEEP_DATA' ) && TAPIRTABS_KEEP_DATA ) {
	return;
}

/**
 * Remove the data of the current site.
 */
function tapirtabs_uninstall_site() {
	delete_post_meta_by_key( '_tapirtabs_tabs' );
	delete_post_meta_by_key( '_tapirtabs_from_yikes' );
	delete_option( 'tapirtabs_yikes_imported' );
	delete_metadata( 'user', 0, 'tapirtabs_hide_import_notice', '', true );

	$tapirtabs_ids = get_posts(
		array(
			'post_type'      => 'tapirtabs_tab',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $tapirtabs_ids as $tapirtabs_id ) {
		wp_delete_post( $tapirtabs_id, true );
	}
}

if ( is_multisite() ) {
	$tapirtabs_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $tapirtabs_sites as $tapirtabs_site ) {
		switch_to_blog( $tapirtabs_site );
		tapirtabs_uninstall_site();
		restore_current_blog();
	}
} else {
	tapirtabs_uninstall_site();
}
