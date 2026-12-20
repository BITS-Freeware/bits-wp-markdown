<?php
/**
 * One-time repair of HTML saved by 1.6.0 and earlier.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * One-time repair of HTML saved by 1.6.0 and earlier.
 *
 * Those versions stored two kinds of broken HTML for whole-document posts:
 * shortcodes whose quoted attributes became `&quot;` (galleries, captions, and
 * forms stopped working), and a paragraph that was only a URL turned into a
 * link (the video or other embed stopped showing). The Markdown source in
 * post_content_filtered is intact, so each affected post is converted again.
 *
 * The work runs in WP-Cron, after every plugin has registered its shortcodes,
 * in batches, and only touches post_content: no revision, no modified date, and
 * no front matter is applied again.
 */
final class Upgrade {

	public const VERSION_OPTION = 'bristlecone_markdown_db_version';
	public const CURSOR_OPTION  = 'bristlecone_markdown_reconvert_cursor';
	public const CRON_HOOK      = 'bristlecone_markdown_reconvert';
	public const DB_VERSION     = '1.6.1';
	public const BATCH          = 50;

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Shared instance.
	 */
	public static function instance(): self {
		return self::$instance ??= new self();
	}

	/**
	 * Hook the repair schedule and its batches.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'maybe_schedule' ), 99 );
		add_action( self::CRON_HOOK, array( $this, 'run_batch' ) );
	}

	/**
	 * Schedule the repair until it has finished once.
	 */
	public function maybe_schedule(): void {
		if ( version_compare( (string) get_option( self::VERSION_OPTION, '0' ), self::DB_VERSION, '>=' ) ) {
			return;
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_HOOK );
		}
	}

	/**
	 * Repair one batch of posts and schedule the next, or record completion.
	 *
	 * @return int Posts repaired in this batch.
	 */
	public function run_batch(): int {
		global $wpdb;

		$cursor = (int) get_option( self::CURSOR_OPTION, 0 );
		$tags   = self::registered_shortcodes();
		$keys   = array( Storage::META_KEY, Storage::META_LEGACY_KEY );

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time repair; the result is not reusable.
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN (%s, %s)
				WHERE p.ID > %d AND p.post_type <> 'revision' AND p.post_content_filtered <> ''
				AND ( p.post_content LIKE %s OR p.post_content LIKE %s )
				ORDER BY p.ID ASC LIMIT %d",
				$keys[0],
				$keys[1],
				$cursor,
				'%' . $wpdb->esc_like( '&quot;' ) . '%',
				'%' . $wpdb->esc_like( '<p><a href="http' ) . '%',
				self::BATCH
			)
		);
		$ids = array_map( 'intval', is_array( $ids ) ? $ids : array() );

		$repaired = 0;
		foreach ( $ids as $id ) {
			$cursor = $id;
			$post   = get_post( $id );
			if ( ! is_object( $post ) || has_blocks( (string) $post->post_content ) ) {
				continue;
			}

			$html = (string) $post->post_content;
			if ( ! self::needs_reconversion( $html, $tags ) ) {
				continue;
			}

			$fixed = Storage::instance()->convert_document( (string) $post->post_content_filtered, (string) $id )->html;
			if ( $fixed === $html ) {
				continue;
			}

			$wpdb->update( $wpdb->posts, array( 'post_content' => $fixed ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Avoids a revision, a new modified date, and front matter being applied again.
			clean_post_cache( $id );
			++$repaired;
		}

		if ( count( $ids ) < self::BATCH ) {
			update_option( self::VERSION_OPTION, self::DB_VERSION );
			delete_option( self::CURSOR_OPTION );
			return $repaired;
		}

		update_option( self::CURSOR_OPTION, $cursor, false );
		wp_schedule_single_event( time() + 10, self::CRON_HOOK );

		return $repaired;
	}

	/**
	 * True when stored HTML shows either defect.
	 *
	 * @param string       $html HTML.
	 * @param list<string> $tags Registered shortcode names.
	 */
	public static function needs_reconversion( string $html, array $tags ): bool {
		if ( preg_match( '#<p><a href="(https?://[^"]+)">\1</a></p>#i', $html ) ) {
			return true;
		}

		if ( array() === $tags || ! str_contains( $html, '&quot;' ) ) {
			return false;
		}

		$names = implode( '|', array_map( static fn ( string $tag ): string => preg_quote( $tag, '/' ), $tags ) );

		// A shortcode tag with an escaped quote before its closing bracket.
		return (bool) preg_match( '/\[(?:' . $names . ')(?![\w-])[^\]]*&quot;/', $html );
	}

	/**
	 * Names of every registered shortcode.
	 *
	 * @return list<string>
	 */
	private static function registered_shortcodes(): array {
		$registered = $GLOBALS['shortcode_tags'] ?? array();
		return is_array( $registered ) ? array_map( 'strval', array_keys( $registered ) ) : array();
	}
}
