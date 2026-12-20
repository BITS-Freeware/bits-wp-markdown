<?php
/**
 * Uninstall Bristlecone Markdown.
 *
 * Removes the plugin's settings, notices, cached block output, scheduled
 * repair, and the markers it adds to posts and comments, on every site of a
 * network. Posts and comments keep their HTML, so they still display; Jetpack's
 * own Markdown markers are left alone.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove this plugin's data from the current site.
 */
function bristlecone_markdown_uninstall_site(): void {
	global $wpdb;

	foreach ( array(
		'bristlecone_markdown_settings',
		'bits_markdown_settings',
		'bristlecone_markdown_jetpack_notice_dismissed',
		'bristlecone_markdown_conflict_notice_dismissed',
		'bits_markdown_jetpack_notice_dismissed',
		'bits_markdown_conflict_notice_dismissed',
		'bristlecone_markdown_db_version',
		'bristlecone_markdown_reconvert_cursor',
	) as $option ) {
		delete_option( $option );
	}

	wp_clear_scheduled_hook( 'bristlecone_markdown_reconvert' );

	foreach ( array( '_bristlecone_markdown', '_bristlecone_markdown_front_matter', '_bits_markdown', '_bits_markdown_front_matter' ) as $key ) {
		delete_metadata( 'post', 0, $key, '', true );
	}
	foreach ( array( '_bristlecone_markdown', '_bits_markdown' ) as $key ) {
		delete_metadata( 'comment', 0, $key, '', true );
	}

	// Transients: cached block output and short-lived notices. With a persistent
	// object cache they are not in this table and expire within a week.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall cleanup of this plugin's own transients.
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_bristlecone_markdown_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_bristlecone_markdown_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $bristlecone_markdown_site_id ) {
		switch_to_blog( (int) $bristlecone_markdown_site_id );
		bristlecone_markdown_uninstall_site();
		restore_current_blog();
	}
} else {
	bristlecone_markdown_uninstall_site();
}
