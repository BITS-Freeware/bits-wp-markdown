<?php
/**
 * Loads the parts of WordPress core that shortcodes, kses, hooks, and
 * formatting need, without a database. Only tests that run in a separate
 * process include this, because the other tests stub these functions.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

// phpcs:disable

if ( defined( 'ABSPATH' ) ) {
	return;
}

$bristlecone_markdown_wp = dirname( __DIR__, 2 ) . '/vendor/roots/wordpress-no-content/';

define( 'ABSPATH', $bristlecone_markdown_wp );
define( 'WPINC', 'wp-includes' );

function __( $text, $domain = 'default' ) { return $text; }
function _x( $text, $context, $domain = 'default' ) { return $text; }
function _doing_it_wrong( $function_name, $message, $version ) {}
function wp_allowed_protocols() { return array( 'http', 'https', 'mailto' ); }
function get_option( $name, $default = false ) { return $GLOBALS['bristlecone_markdown_test_options'][ $name ] ?? $default; }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, is_array( $args ) ? $args : array() ); }
function get_post( $post = null ) {
	$id = null === $post ? (int) ( $GLOBALS['bristlecone_markdown_test_current_post'] ?? 0 ) : (int) ( is_object( $post ) ? $post->ID : $post );
	return $GLOBALS['bristlecone_markdown_test_posts'][ $id ] ?? null;
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	$value = $GLOBALS['bristlecone_markdown_test_meta'][ (int) $post_id ][ $key ] ?? '';
	return $single ? $value : array( $value );
}
function get_comment_meta( $comment_id, $key = '', $single = false ) {
	$value = $GLOBALS['bristlecone_markdown_test_comment_meta'][ (int) $comment_id ][ $key ] ?? '';
	return $single ? $value : array( $value );
}
function update_comment_meta( $comment_id, $key, $value ) {
	$GLOBALS['bristlecone_markdown_test_comment_meta'][ (int) $comment_id ][ $key ] = $value;
	return true;
}
function has_blocks( $post = null ) { return is_string( $post ) && str_contains( $post, '<!-- wp:' ); }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['bristlecone_markdown_test_options'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['bristlecone_markdown_test_options'][ $name ] ); $GLOBALS['bristlecone_markdown_test_deleted_options'][] = $name; return true; }
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['bristlecone_markdown_test_cron'][ $hook ] ?? false; }
function wp_schedule_single_event( $timestamp, $hook, $args = array() ) { $GLOBALS['bristlecone_markdown_test_cron'][ $hook ] = $timestamp; return true; }
function wp_clear_scheduled_hook( $hook, $args = array() ) { unset( $GLOBALS['bristlecone_markdown_test_cron'][ $hook ] ); return 0; }
function clean_post_cache( $post ) { $GLOBALS['bristlecone_markdown_test_cleaned'][] = (int) $post; }
function get_the_ID() { return (int) ( $GLOBALS['bristlecone_markdown_test_current_post'] ?? 0 ); }
function get_block_wrapper_attributes( $extra = array() ) { return 'class="' . ( $extra['class'] ?? '' ) . '"'; }
function get_transient( $key ) { return $GLOBALS['bristlecone_markdown_test_transients'][ $key ] ?? false; }
function set_transient( $key, $value, $expiration = 0 ) { $GLOBALS['bristlecone_markdown_test_transients'][ $key ] = $value; ++$GLOBALS['bristlecone_markdown_test_transient_writes']; return true; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function wp_json_encode( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, $depth ); }
function wp_enqueue_style( $handle ) { $GLOBALS['bristlecone_markdown_test_enqueued'][] = $handle; }
function wp_enqueue_script( $handle ) { $GLOBALS['bristlecone_markdown_test_enqueued'][] = $handle; }

if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 604800 );
}
if ( ! defined( 'BRISTLECONE_MARKDOWN_VERSION' ) ) {
	define( 'BRISTLECONE_MARKDOWN_VERSION', '0.0.0-test' );
}
$GLOBALS['bristlecone_markdown_test_transient_writes'] = 0;

require ABSPATH . 'wp-includes/plugin.php';
require ABSPATH . 'wp-includes/formatting.php';
// The HTML API and the token map it needs, which kses uses in newer
// releases. Load the files that the installed core's wp-settings.php
// loads, in its order, so this works on the oldest supported release and
// on the latest one alike.
preg_match_all( "#require ABSPATH \\. WPINC \\. '(/(?:class-wp-token-map|html-api/[^']+)\\.php)';#", (string) file_get_contents( ABSPATH . 'wp-settings.php' ), $bristlecone_markdown_html_api );
foreach ( $bristlecone_markdown_html_api[1] as $bristlecone_markdown_file ) {
	require_once ABSPATH . WPINC . $bristlecone_markdown_file;
}
unset( $bristlecone_markdown_html_api, $bristlecone_markdown_file );
require ABSPATH . 'wp-includes/kses.php';
require ABSPATH . 'wp-includes/shortcodes.php';
require ABSPATH . 'wp-includes/class-wp-post.php';
require ABSPATH . 'wp-includes/class-wp-comment.php';
require ABSPATH . 'wp-includes/class-wp-error.php';

// Core adds these at load (default-filters.php).
add_filter( 'the_content', 'wpautop' );
add_filter( 'comment_text', 'wpautop', 30 );
