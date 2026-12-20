<?php
/**
 * Jetpack-compatible Markdown storage: HTML in post_content, source in post_content_filtered.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Jetpack-compatible Markdown storage: HTML in post_content, source in post_content_filtered.
 */
final class Storage {

	public const META_KEY                   = '_bristlecone_markdown';
	public const META_LEGACY_KEY            = '_bits_markdown';
	public const META_WPCOM_IS_MARKDOWN_KEY = '_wpcom_is_markdown';
	public const META_WPCOM_KEY             = '_wpcom_markdown';
	public const META_FRONT_MATTER          = '_bristlecone_markdown_front_matter';
	public const META_LEGACY_FRONT_MATTER   = '_bits_markdown_front_matter';

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Saves converted in wp_insert_post_data, waiting for wp_insert_post.
	 *
	 * A new post has no ID yet when its content is converted, and a failed or
	 * nested insert never reaches wp_insert_post. Each entry is therefore matched
	 * by the Markdown source written to post_content_filtered, which is unique to
	 * that save, so front matter can only reach the post it came from.
	 *
	 * @var list<array{post_id: int, source: string, front_matter: array<string, mixed>, rewrite: bool}>
	 */
	private array $pending = array();

	/**
	 * True while this class updates a post itself.
	 *
	 * @var bool
	 */
	private bool $skip_conversion = false;

	/**
	 * Priority wpautop had on the_content before a Markdown post removed it.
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
	 * Hook saving, editing, revisions, and display.
	 */
	public function register(): void {
		add_filter( 'wp_insert_post_data', array( $this, 'filter_insert_post_data' ), 10, 2 );
		add_action( 'wp_insert_post', array( $this, 'on_insert_post' ), 10, 2 );
		add_filter( 'edit_post_content', array( $this, 'filter_edit_post_content' ), 10, 2 );
		add_filter( '_wp_post_revision_fields', array( $this, 'revision_fields' ) );
		add_action( 'wp_restore_post_revision', array( $this, 'restore_revision' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'maybe_disable_wpautop' ), 8 );
		add_filter( 'the_content', array( $this, 'restore_wpautop' ), PHP_INT_MAX );
		add_filter( 'the_content', array( $this, 'wrap_document_content' ), 9 );
		add_filter( 'wp_kses_allowed_html', array( $this, 'allow_html' ), 10, 2 );
	}

	/**
	 * Post meta keys that mark a document-mode Markdown post.
	 *
	 * Jetpack’s WPCom_Markdown::IS_MD_META is `_wpcom_is_markdown`. `_wpcom_markdown`
	 * is also recognized in case anything wrote that key.
	 *
	 * @return list<string>
	 */
	public static function markdown_flag_keys(): array {
		return array(
			self::META_KEY,
			self::META_LEGACY_KEY,
			self::META_WPCOM_IS_MARKDOWN_KEY,
			self::META_WPCOM_KEY,
		);
	}

	/**
	 * Whether a post is stored as converted Markdown.
	 *
	 * @param int $post_id Post ID.
	 */
	public function is_markdown_post( int $post_id ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}

		foreach ( self::markdown_flag_keys() as $key ) {
			if ( (bool) get_post_meta( $post_id, $key, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Stamp `_bristlecone_markdown` once a Jetpack/legacy Markdown post is adopted.
	 *
	 * @param int $post_id Post ID.
	 */
	public function ensure_native_markdown_flag( int $post_id ): void {
		if ( $post_id <= 0 ) {
			return;
		}

		if ( (bool) get_post_meta( $post_id, self::META_KEY, true ) ) {
			return;
		}

		if ( ! $this->is_markdown_post( $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, self::META_KEY, 1 );
	}

	/**
	 * Convert a whole-document Markdown post as it is saved.
	 *
	 * @param array $data Slashed post fields to be saved.
	 * @param array $postarr Post fields passed to wp_insert_post().
	 * @return array<string, mixed>
	 */
	public function filter_insert_post_data( array $data, array $postarr ): array {
		if ( $this->skip_conversion ) {
			return $data;
		}

		$post_id   = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		$post_type = (string) ( $data['post_type'] ?? 'post' );

		if ( 'revision' === $post_type ) {
			return $data;
		}

		$inline_edit = isset( $_POST['_inline_edit'] ) ? sanitize_text_field( wp_unslash( $_POST['_inline_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' !== $inline_edit ) {
			return $data;
		}

		$content = (string) ( $data['post_content'] ?? '' );
		if ( '' === $content ) {
			return $data;
		}

		$unslashed = wp_unslash( $content );

		if ( $this->is_unchanged_markdown_save( $post_id, $unslashed ) ) {
			return $data;
		}

		if ( has_blocks( $unslashed ) ) {
			$extracted = $this->extract_document_markdown( $unslashed );
			if ( is_string( $extracted ) && '' !== $extracted ) {
				$data['post_content_filtered'] = wp_slash( $extracted );
				$result                        = $this->convert( $extracted, array( 'id' => $post_id > 0 ? (string) $post_id : 'p' ) );
				$this->remember( $post_id, $extracted, $result->front_matter, false );
			}
			return $data;
		}

		if ( ! Settings::instance()->is_post_type_enabled( $post_type ) ) {
			return $data;
		}

		$data['post_content_filtered'] = $content;
		$result                        = $this->convert_document( $unslashed, $post_id > 0 ? (string) $post_id : 'p' );
		$data['post_content']          = wp_slash( $result->html );
		// A new post's footnote ids need its ID, so it is converted again once it has one.
		$this->remember( $post_id, $unslashed, $result->front_matter, 0 === $post_id );

		return $data;
	}

	/**
	 * Keep a converted save until WordPress reports the post's ID.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $source Markdown source.
	 * @param array  $front_matter Parsed front matter.
	 * @param bool   $rewrite Whether to convert again once the post has an ID.
	 */
	private function remember( int $post_id, string $source, array $front_matter, bool $rewrite ): void {
		$this->pending = array_values(
			array_filter(
				$this->pending,
				static fn ( array $entry ): bool => ! ( $entry['post_id'] === $post_id && ( $post_id > 0 || $entry['source'] === $source ) )
			)
		);

		$this->pending[] = array(
			'post_id'      => $post_id,
			'source'       => $source,
			'front_matter' => $front_matter,
			'rewrite'      => $rewrite,
		);

		// Entries from inserts that failed are never claimed; keep the list short.
		if ( count( $this->pending ) > 20 ) {
			array_shift( $this->pending );
		}
	}

	/**
	 * Take the pending entry for a post that was just inserted or updated.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $stored_source Markdown source stored with the post.
	 * @return array{post_id: int, source: string, front_matter: array<string, mixed>, rewrite: bool}|null
	 */
	private function claim( int $post_id, string $stored_source ): ?array {
		foreach ( $this->pending as $index => $entry ) {
			$same_post = $entry['post_id'] > 0 && $entry['post_id'] === $post_id;
			$new_post  = 0 === $entry['post_id'] && $entry['source'] === $stored_source;
			if ( $same_post || $new_post ) {
				unset( $this->pending[ $index ] );
				$this->pending = array_values( $this->pending );
				return $entry;
			}
		}

		return null;
	}

	/**
	 * True when a save resends the stored HTML of a Markdown post unchanged.
	 *
	 * Bulk edit, importers, and other plugins calling wp_update_post() pass the
	 * rendered HTML back. Converting it would overwrite the Markdown source in
	 * post_content_filtered, so those saves keep the stored source and HTML.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $unslashed Unslashed.
	 */
	private function is_unchanged_markdown_save( int $post_id, string $unslashed ): bool {
		if ( $post_id <= 0 || ! $this->is_markdown_post( $post_id ) ) {
			return false;
		}

		$stored = get_post( $post_id );
		if ( ! is_object( $stored ) || (string) ( $stored->post_content_filtered ?? '' ) === '' ) {
			return false;
		}

		return (string) $stored->post_content === $unslashed;
	}

	/**
	 * Flag the saved post and apply its front matter.
	 *
	 * @param int   $post_id Post ID.
	 * @param mixed $post Post object.
	 */
	public function on_insert_post( int $post_id, $post ): void {
		if ( $this->skip_conversion || $post_id <= 0 || array() === $this->pending ) {
			return;
		}

		$stored_source = is_object( $post ) ? (string) ( $post->post_content_filtered ?? '' ) : '';
		$entry         = $this->claim( $post_id, $stored_source );
		if ( null === $entry ) {
			return;
		}

		update_post_meta( $post_id, self::META_KEY, 1 );

		if ( array() !== $entry['front_matter'] ) {
			FrontMatterMapper::instance()->apply( $post_id, $entry['front_matter'] );
			update_post_meta( $post_id, self::META_FRONT_MATTER, $entry['front_matter'] );
		}

		if ( $entry['rewrite'] ) {
			$stored = get_post( $post_id );
			$source = is_object( $stored ) ? (string) ( $stored->post_content_filtered ?? '' ) : '';
			if ( '' !== $source && ! has_blocks( (string) $stored->post_content ) ) {
				$result                = $this->convert_document( $source, (string) $post_id );
				$this->skip_conversion = true;
				wp_update_post(
					wp_slash(
						array(
							'ID'           => $post_id,
							'post_content' => $result->html,
						)
					)
				);
				$this->skip_conversion = false;
			}
		}
	}

	/**
	 * Give editors the Markdown source instead of the stored HTML.
	 *
	 * @param string $content Content.
	 * @param int    $post_id Post ID.
	 */
	public function filter_edit_post_content( string $content, int $post_id ): string {
		if ( ! $this->is_markdown_post( $post_id ) ) {
			return $content;
		}

		$post = get_post( $post_id );
		if ( $post && is_string( $post->post_content_filtered ) && '' !== $post->post_content_filtered ) {
			$this->ensure_native_markdown_flag( $post_id );
			return $post->post_content_filtered;
		}

		return $content;
	}

	/**
	 * Show the Markdown source in revisions.
	 *
	 * @param array $fields Revision fields and their labels.
	 * @return array<string, string>
	 */
	public function revision_fields( array $fields ): array {
		$fields['post_content_filtered'] = __( 'Markdown content', 'bristlecone-markdown' );
		return $fields;
	}

	/**
	 * Restore a revision from its Markdown source.
	 *
	 * @param int $post_id Post ID.
	 * @param int $revision_id Revision ID.
	 */
	public function restore_revision( int $post_id, int $revision_id ): void {
		if ( ! $this->is_markdown_post( $revision_id ) && ! $this->is_markdown_post( $post_id ) ) {
			return;
		}

		$revision = get_post( $revision_id );
		if ( ! $revision || '' === $revision->post_content_filtered ) {
			return;
		}

		add_filter( 'wp_revisions_to_keep', '__return_false', 99 );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $revision->post_content_filtered,
				)
			)
		);
		remove_filter( 'wp_revisions_to_keep', '__return_false', 99 );
	}

	/**
	 * Markdown posts store finished HTML, so wpautop must not add paragraphs and
	 * line breaks to it. wpautop is removed for this post only and put back at
	 * the end of the_content, at the priority it had. If a theme or plugin had
	 * already removed it, it stays removed.
	 *
	 * @param string $content Content.
	 */
	public function maybe_disable_wpautop( string $content ): string {
		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return $content;
		}

		if ( has_blocks( $post->post_content ) ) {
			return $content;
		}

		if ( ! $this->is_markdown_post( (int) $post->ID ) ) {
			return $content;
		}

		$priority = has_filter( 'the_content', 'wpautop' );
		if ( false === $priority ) {
			return $content;
		}

		remove_filter( 'the_content', 'wpautop', (int) $priority );
		$this->wpautop_priority ??= (int) $priority;

		return $content;
	}

	/**
	 * Put wpautop back after a Markdown post, at the priority it had.
	 *
	 * @param string $content Content.
	 */
	public function restore_wpautop( string $content ): string {
		if ( null !== $this->wpautop_priority ) {
			add_filter( 'the_content', 'wpautop', $this->wpautop_priority );
			$this->wpautop_priority = null;
		}

		return $content;
	}

	/**
	 * Wrap a whole-document Markdown post for the front-end styles.
	 *
	 * @param string $content Content.
	 */
	public function wrap_document_content( string $content ): string {
		$post = get_post();
		if ( ! $post instanceof \WP_Post || '' === $content ) {
			return $content;
		}

		if ( has_blocks( $post->post_content ) ) {
			return $content;
		}

		if ( ! $this->is_markdown_post( (int) $post->ID ) ) {
			return $content;
		}

		$trimmed = ltrim( $content );
		if ( str_starts_with( $trimmed, '<div class="bristlecone-markdown">' )
			|| str_starts_with( $trimmed, '<div class="bits-markdown">' ) ) {
			return $content;
		}

		return '<div class="bristlecone-markdown">' . $content . '</div>';
	}

	/**
	 * Widen the post allowlist with the tags Markdown produces.
	 *
	 * @param array $tags Allowed tags and attributes.
	 * @param mixed $context Conversion context.
	 * @return array<string, mixed>
	 */
	public function allow_html( array $tags, $context ): array {
		if ( 'post' === $context ) {
			return ( new Sanitizer() )->expand_allowed_html( $tags );
		}

		// Comment contexts are widened by Comments::allow_html(), and only while
		// a Markdown comment is being saved.
		return $tags;
	}

	/**
	 * Convert Markdown with the site's settings and sanitize the result.
	 *
	 * @param string $markdown Markdown source.
	 * @param array  $context Conversion context.
	 */
	public function convert( string $markdown, array $context = array() ): ConversionResult {
		$settings = Settings::instance();
		$result   = ( new Parser() )->convert(
			$markdown,
			array_merge(
				array(
					'highlight' => $settings->highlighting_enabled(),
					'math'      => $settings->math_enabled(),
				),
				$context
			)
		);

		$sanitizer = new Sanitizer();
		$html      = ( $context['comment'] ?? false )
			? $sanitizer->sanitize_comment( $result->html )
			: $sanitizer->sanitize_post( $result->html );

		return new ConversionResult( $html, $result->front_matter, $result->has_math, $result->has_code );
	}

	/**
	 * Convert a whole-document post, the HTML stored in post_content.
	 *
	 * Only this mode gets WordPress's auto-embed pass on the_content, so a
	 * paragraph that is only a URL stays plain for it to embed.
	 *
	 * @param string $markdown Markdown source.
	 * @param string $id Document key.
	 */
	public function convert_document( string $markdown, string $id ): ConversionResult {
		return $this->convert(
			$markdown,
			array(
				'id'     => $id,
				'embeds' => true,
			)
		);
	}

	/**
	 * The Markdown source of a block-editor post, if any.
	 *
	 * @param string $content Content.
	 */
	private function extract_document_markdown( string $content ): ?string {
		if ( ! function_exists( 'parse_blocks' ) ) {
			return null;
		}

		$extra = array();
		if ( function_exists( 'get_option' ) ) {
			$extra = Settings::instance()->custom_block_alias_objects();
		}

		return BlockMarkup::document_markdown_from_blocks( parse_blocks( $content ), $extra );
	}
}
