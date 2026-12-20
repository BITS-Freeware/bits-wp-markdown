<?php
/**
 * Comment Markdown conversion.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Comment Markdown conversion.
 */
final class Comments {

	public const META_KEY        = '_bristlecone_markdown';
	public const META_LEGACY_KEY = '_bits_markdown';

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * True between conversion (priority 9) and the end of core's kses pass
	 * (priority 10) on pre_comment_content, so the wider allowlist applies to
	 * this plugin's output only.
	 *
	 * @var bool
	 */
	private bool $sanitizing = false;

	/**
	 * True once a comment was converted, until comment_post or wp_insert_comment
	 * stamps the comment.
	 *
	 * @var bool
	 */
	private bool $converted = false;

	/**
	 * True while core filters a pingback or trackback.
	 *
	 * @var bool
	 */
	private bool $linkback = false;

	/**
	 * Priority wpautop had on comment_text before a Markdown comment removed it.
	 *
	 * @var int|null
	 */
	private ?int $wpautop_priority = null;

	/**
	 * Shared instance.
	 */
	public static function instance(): self {
		return self::$instance ??= new self();
	}

	/**
	 * Hook comment conversion, sanitizing, and display.
	 */
	public function register(): void {
		add_filter( 'preprocess_comment', array( $this, 'filter_preprocess_comment' ), 1 );
		add_filter( 'pre_comment_content', array( $this, 'filter_pre_comment_content' ), 9 );
		add_filter( 'pre_comment_content', array( $this, 'end_sanitizing' ), 11 );
		add_filter( 'wp_kses_allowed_html', array( $this, 'allow_html' ), 10, 2 );
		add_action( 'wp_insert_comment', array( $this, 'on_insert_comment' ), 10, 2 );
		add_action( 'edit_comment', array( $this, 'forget_conversion' ) );
		add_filter( 'comment_text', array( $this, 'maybe_disable_wpautop' ), 20, 2 );
		add_filter( 'comment_text', array( $this, 'reenable_wpautop' ), PHP_INT_MAX );
	}

	/**
	 * Pingbacks and trackbacks are excerpts of other sites, not Markdown.
	 *
	 * @param mixed $commentdata Comment fields.
	 * @return array<string, mixed>
	 */
	public function filter_preprocess_comment( $commentdata ) {
		$type           = is_array( $commentdata ) ? (string) ( $commentdata['comment_type'] ?? '' ) : '';
		$this->linkback = self::is_linkback( $type );
		return $commentdata;
	}

	/**
	 * Whether a comment type is a pingback or trackback.
	 *
	 * @param string $comment_type Comment type.
	 */
	public static function is_linkback( string $comment_type ): bool {
		return in_array( $comment_type, array( 'pingback', 'trackback' ), true );
	}

	/**
	 * Convert a new comment from Markdown to HTML.
	 *
	 * @param string $content Content.
	 */
	public function filter_pre_comment_content( string $content ): string {
		if ( $this->linkback ) {
			$this->linkback = false;
			return $content;
		}

		$this->sanitizing = true;
		$this->converted  = true;

		return Storage::instance()->convert(
			$content,
			array(
				'id'      => 'c-' . substr( md5( $content ), 0, 8 ),
				'comment' => true,
			)
		)->html;
	}

	/**
	 * Close the window in which the wider comment allowlist applies.
	 *
	 * @param string $content Content.
	 */
	public function end_sanitizing( string $content ): string {
		$this->sanitizing = false;
		return $content;
	}

	/**
	 * Widen core's comment allowlist only while this plugin's output is filtered.
	 *
	 * @param array $tags Allowed tags and attributes.
	 * @param mixed $context Conversion context.
	 * @return array<string, mixed>
	 */
	public function allow_html( array $tags, $context ): array {
		if ( ! $this->sanitizing || ! in_array( $context, array( 'pre_comment_content', 'comment' ), true ) ) {
			return $tags;
		}

		return ( new Sanitizer() )->comment_allowed_html( $tags );
	}

	/**
	 * Flag every comment this request converted, whichever path created it
	 * (the comment form, the REST API, or the admin reply box).
	 *
	 * @param int         $comment_id Comment ID.
	 * @param \WP_Comment $comment Comment.
	 */
	public function on_insert_comment( $comment_id, $comment = null ): void {
		if ( ! $this->converted ) {
			return;
		}

		$this->converted = false;
		if ( $comment instanceof \WP_Comment && self::is_linkback( (string) $comment->comment_type ) ) {
			return;
		}

		update_comment_meta( (int) $comment_id, self::META_KEY, 1 );
	}

	/**
	 * An edited comment keeps the flag it had, and must not pass this
	 * request's conversion on to a comment inserted later.
	 */
	public function forget_conversion(): void {
		$this->converted = false;
	}

	/**
	 * Skip wpautop for a comment stored as converted Markdown.
	 *
	 * @param string           $text Text.
	 * @param \WP_Comment|null $comment Comment.
	 */
	public function maybe_disable_wpautop( string $text, $comment = null ): string {
		$id = 0;
		if ( $comment instanceof \WP_Comment ) {
			$id = (int) $comment->comment_ID;
		}

		if ( ! $id || ! ( get_comment_meta( $id, self::META_KEY, true ) || get_comment_meta( $id, self::META_LEGACY_KEY, true ) ) ) {
			return $text;
		}

		// Remove wpautop for this comment only, and put it back only if it was there.
		$priority = has_filter( 'comment_text', 'wpautop' );
		if ( false === $priority ) {
			return $text;
		}

		remove_filter( 'comment_text', 'wpautop', (int) $priority );
		$this->wpautop_priority ??= (int) $priority;

		return $text;
	}

	/**
	 * Put wpautop back after a Markdown comment, at the priority it had.
	 *
	 * @param string $text Text.
	 */
	public function reenable_wpautop( string $text ): string {
		if ( null !== $this->wpautop_priority ) {
			add_filter( 'comment_text', 'wpautop', $this->wpautop_priority );
			$this->wpautop_priority = null;
		}

		return $text;
	}
}
