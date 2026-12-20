<?php
/**
 * Gutenberg Markdown block.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Gutenberg Markdown block.
 */
final class Block {

	/**
	 * Prefix of the transients that cache rendered blocks.
	 */
	public const CACHE_PREFIX = 'bristlecone_markdown_block_';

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
	 * Hook block registration and the editor defaults.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_apply_default_templates' ) );
	}

	/**
	 * Register the Markdown block and its editor scripts.
	 */
	public function register_block(): void {
		$block_js = BRISTLECONE_MARKDOWN_DIR . 'assets/js/block.js';
		$lists_js = BRISTLECONE_MARKDOWN_DIR . 'assets/js/list-continuation.js';
		$help_js  = BRISTLECONE_MARKDOWN_DIR . 'assets/js/editor-helpers.js';

		wp_register_script(
			'bristlecone-markdown-editor-helpers',
			BRISTLECONE_MARKDOWN_URL . 'assets/js/editor-helpers.js',
			array(),
			file_exists( $help_js ) ? (string) filemtime( $help_js ) : BRISTLECONE_MARKDOWN_VERSION,
			true
		);

		wp_register_script(
			'bristlecone-markdown-list-continuation',
			BRISTLECONE_MARKDOWN_URL . 'assets/js/list-continuation.js',
			array(),
			file_exists( $lists_js ) ? (string) filemtime( $lists_js ) : BRISTLECONE_MARKDOWN_VERSION,
			true
		);

		wp_register_script(
			'bristlecone-markdown-block',
			BRISTLECONE_MARKDOWN_URL . 'assets/js/block.js',
			array(
				'wp-blocks',
				'wp-element',
				'wp-block-editor',
				'wp-components',
				'wp-i18n',
				'wp-api-fetch',
				'wp-data',
				'wp-dom-ready',
				'bristlecone-markdown-list-continuation',
				'bristlecone-markdown-editor-helpers',
			),
			file_exists( $block_js ) ? (string) filemtime( $block_js ) : BRISTLECONE_MARKDOWN_VERSION,
			true
		);

		wp_set_script_translations( 'bristlecone-markdown-block', 'bristlecone-markdown' );

		wp_localize_script(
			'bristlecone-markdown-block',
			'bristleconeMarkdownBlock',
			self::editor_script_config()
		);

		register_block_type(
			BRISTLECONE_MARKDOWN_DIR . 'blocks/markdown',
			array(
				'editor_script'   => 'bristlecone-markdown-block',
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Data passed to the block editor script. JetpackMarkdownBlock merges alias flags on top.
	 *
	 * @return array<string, mixed>
	 */
	public static function editor_script_config(): array {
		$settings = Settings::instance();
		$preview  = '';
		if ( function_exists( 'rest_url' ) && function_exists( 'esc_url_raw' ) ) {
			$preview = esc_url_raw( rest_url( 'bristlecone-markdown/v1/preview' ) );
		}

		return array_merge(
			array(
				'previewUrl' => $preview,
			),
			DefaultMarkdownEditor::script_flags(
				$settings->default_to_markdown_enabled(),
				$settings->enabled_post_types()
			)
		);
	}

	/**
	 * When the setting is on, start new block-editor posts with an empty Markdown block.
	 * Existing content and Classic Editor / document-mode paths are left alone.
	 */
	public function maybe_apply_default_templates(): void {
		$settings = Settings::instance();
		if ( ! $settings->default_to_markdown_enabled() ) {
			return;
		}

		foreach ( $settings->enabled_post_types() as $post_type ) {
			$object = function_exists( 'get_post_type_object' ) ? get_post_type_object( $post_type ) : null;
			if ( ! is_object( $object ) ) {
				continue;
			}

			$apply = DefaultMarkdownEditor::should_apply(
				true,
				true,
				$this->post_type_uses_block_editor( $post_type )
			);
			DefaultMarkdownEditor::assign_unlocked_template( $object, $apply );
		}
	}

	/**
	 * Whether a post type is edited in the block editor.
	 *
	 * @param string $post_type Post type name.
	 */
	private function post_type_uses_block_editor( string $post_type ): bool {
		if ( function_exists( 'post_type_supports' ) && ! post_type_supports( $post_type, 'editor' ) ) {
			return false;
		}

		if ( function_exists( 'use_block_editor_for_post_type' ) ) {
			return (bool) use_block_editor_for_post_type( $post_type );
		}

		return true;
	}

	/**
	 * Serialize Markdown as a Markdown block for the block editor.
	 *
	 * @param string $markdown Markdown source.
	 * @param string $html HTML.
	 */
	public static function serialize_source( string $markdown, string $html = '' ): string {
		$inner = '<div class="wp-block-bristlecone-markdown bristlecone-markdown">' . $html . '</div>';

		return serialize_block(
			array(
				'blockName'    => 'bristlecone/markdown',
				'attrs'        => array(
					'markdown' => $markdown,
					'html'     => $html,
				),
				'innerBlocks'  => array(),
				'innerHTML'    => $inner,
				'innerContent' => array( $inner ),
			)
		);
	}

	/**
	 * Render a Markdown block on the front end.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content Content.
	 */
	public function render( array $attributes, string $content ): string {
		$markdown = isset( $attributes['markdown'] ) && is_string( $attributes['markdown'] )
			? $attributes['markdown']
			: '';

		$sanitizer = new Sanitizer();

		if ( '' === $markdown ) {
			return $sanitizer->sanitize_post( $content );
		}

		$post_id  = get_the_ID();
		$rendered = $this->rendered( $markdown, $post_id ? (string) $post_id : 'block' );

		// The page-level check reads the HTML a block stores; a block saved
		// without it (such as one wrapped by the REST API) is seen only here.
		Assets::instance()->enqueue( true, $rendered['highlight'], $rendered['math'] );

		$wrapper = get_block_wrapper_attributes(
			array(
				'class' => 'wp-block-bristlecone-markdown bristlecone-markdown',
			)
		);

		return '<div ' . $wrapper . '>' . $rendered['html'] . '</div>';
	}

	/**
	 * Converted and sanitized HTML for a block, cached by everything it depends on.
	 *
	 * Parsing on every page view is the slowest part of showing a long post. The
	 * key covers the source, the post (footnote ids), the plugin version, the
	 * settings, and the registered shortcodes, so any change renders afresh.
	 *
	 * @param string $markdown Markdown source.
	 * @param string $id Document key.
	 * @return array{html: string, highlight: bool, math: bool}
	 */
	private function rendered( string $markdown, string $id ): array {
		$settings  = Settings::instance();
		$shortcode = isset( $GLOBALS['shortcode_tags'] ) && is_array( $GLOBALS['shortcode_tags'] ) ? array_keys( $GLOBALS['shortcode_tags'] ) : array();
		$key       = self::CACHE_PREFIX . md5(
			(string) wp_json_encode(
				array(
					BRISTLECONE_MARKDOWN_VERSION,
					$id,
					$settings->highlighting_enabled(),
					$settings->math_enabled(),
					$shortcode,
					$markdown,
				)
			)
		);

		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['html'], $cached['highlight'], $cached['math'] ) ) {
			return $cached;
		}

		$result   = Storage::instance()->convert( $markdown, array( 'id' => $id ) );
		$rendered = array(
			'html'      => ( new Sanitizer() )->sanitize_post( $result->html ),
			'highlight' => str_contains( $result->html, 'hljs' ),
			'math'      => $result->has_math,
		);
		set_transient( $key, $rendered, WEEK_IN_SECONDS );

		return $rendered;
	}
}
