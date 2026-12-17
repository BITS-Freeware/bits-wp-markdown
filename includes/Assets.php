<?php

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Front-end and editor assets. KaTeX loads only when math is present.
 */
final class Assets {

	private static ?self $instance = null;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic_editor' ) );
	}

	/**
	 * List continuation for the Classic Editor's text box on Markdown post types.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public function enqueue_classic_editor( $hook_suffix ): void {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! self::wants_classic_list_continuation( (string) $screen->post_type, $screen->is_block_editor(), Settings::instance()->enabled_post_types() ) ) {
			return;
		}

		// Block::register_block() registers the list helper on init.
		$classic_js = BRISTLECONE_MARKDOWN_DIR . 'assets/js/classic-editor.js';

		wp_enqueue_script(
			'bristlecone-markdown-classic-editor',
			BRISTLECONE_MARKDOWN_URL . 'assets/js/classic-editor.js',
			array( 'bristlecone-markdown-list-continuation' ),
			file_exists( $classic_js ) ? (string) filemtime( $classic_js ) : BRISTLECONE_MARKDOWN_VERSION,
			true
		);
	}

	/**
	 * Whether a Classic Editor screen gets list continuation.
	 *
	 * @param string       $post_type       Screen post type.
	 * @param bool         $is_block_editor Whether the screen is the block editor.
	 * @param list<string> $enabled_types   Post types with whole-document Markdown.
	 */
	public static function wants_classic_list_continuation( string $post_type, bool $is_block_editor, array $enabled_types ): bool {
		return ! $is_block_editor && '' !== $post_type && in_array( $post_type, $enabled_types, true );
	}

	public function enqueue_frontend(): void {
		if ( is_admin() ) {
			return;
		}

		wp_register_style(
			'bristlecone-markdown',
			BRISTLECONE_MARKDOWN_URL . 'assets/css/frontend.css',
			array(),
			BRISTLECONE_MARKDOWN_VERSION
		);

		wp_register_style(
			'bristlecone-markdown-highlight',
			BRISTLECONE_MARKDOWN_URL . 'assets/css/highlight-github.css',
			array( 'bristlecone-markdown' ),
			BRISTLECONE_MARKDOWN_VERSION
		);

		wp_register_style(
			'bristlecone-markdown-katex',
			BRISTLECONE_MARKDOWN_URL . 'assets/vendor/katex/katex.min.css',
			array(),
			BRISTLECONE_MARKDOWN_VERSION
		);

		wp_register_script(
			'bristlecone-markdown-katex',
			BRISTLECONE_MARKDOWN_URL . 'assets/vendor/katex/katex.min.js',
			array(),
			BRISTLECONE_MARKDOWN_VERSION,
			true
		);

		wp_register_script(
			'bristlecone-markdown-math',
			BRISTLECONE_MARKDOWN_URL . 'assets/js/math.js',
			array( 'bristlecone-markdown-katex' ),
			BRISTLECONE_MARKDOWN_VERSION,
			true
		);

		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$content = $post->post_content . ' ' . (string) $post->post_content_filtered;
		$needs   = $this->needs_assets( $content );

		if ( $needs['css'] ) {
			wp_enqueue_style( 'bristlecone-markdown' );
		}

		if ( $needs['highlight'] && Settings::instance()->highlighting_enabled() ) {
			wp_enqueue_style( 'bristlecone-markdown-highlight' );
		}

		if ( $needs['math'] && Settings::instance()->math_enabled() ) {
			wp_enqueue_style( 'bristlecone-markdown-katex' );
			wp_enqueue_script( 'bristlecone-markdown-math' );
		}
	}

	public function enqueue_editor(): void {
		wp_enqueue_style(
			'bristlecone-markdown-editor',
			BRISTLECONE_MARKDOWN_URL . 'assets/css/editor.css',
			array(),
			BRISTLECONE_MARKDOWN_VERSION
		);

		if ( Settings::instance()->highlighting_enabled() ) {
			wp_enqueue_style(
				'bristlecone-markdown-highlight',
				BRISTLECONE_MARKDOWN_URL . 'assets/css/highlight-github.css',
				array(),
				BRISTLECONE_MARKDOWN_VERSION
			);
		}

		if ( Settings::instance()->math_enabled() ) {
			wp_enqueue_style(
				'bristlecone-markdown-katex',
				BRISTLECONE_MARKDOWN_URL . 'assets/vendor/katex/katex.min.css',
				array(),
				BRISTLECONE_MARKDOWN_VERSION
			);
			wp_enqueue_script(
				'bristlecone-markdown-katex',
				BRISTLECONE_MARKDOWN_URL . 'assets/vendor/katex/katex.min.js',
				array(),
				BRISTLECONE_MARKDOWN_VERSION,
				true
			);
			wp_enqueue_script(
				'bristlecone-markdown-math',
				BRISTLECONE_MARKDOWN_URL . 'assets/js/math.js',
				array( 'bristlecone-markdown-katex' ),
				BRISTLECONE_MARKDOWN_VERSION,
				true
			);
		}

		wp_enqueue_style( 'bristlecone-markdown', BRISTLECONE_MARKDOWN_URL . 'assets/css/frontend.css', array(), BRISTLECONE_MARKDOWN_VERSION );
	}

	/**
	 * @return array{css: bool, highlight: bool, math: bool}
	 */
	private function needs_assets( string $content ): array {
		$math      = str_contains( $content, 'bristlecone-markdown-math' ) || str_contains( $content, 'bits-markdown-math' ) || str_contains( $content, '$$' ) || (bool) preg_match( '/\$[^$]+\$/', $content );
		$highlight = str_contains( $content, 'hljs' ) || str_contains( $content, '```' ) || str_contains( $content, '<pre' );
		$has_block = has_block( 'bristlecone/markdown' ) || has_block( 'bits/markdown' ) || has_block( 'jetpack/markdown' );
		$css       = $math || $highlight || str_contains( $content, 'bristlecone-markdown' ) || str_contains( $content, 'bits-markdown' ) || str_contains( $content, 'wp-block-jetpack-markdown' ) || Storage::instance()->is_markdown_post( (int) get_the_ID() ) || $has_block;

		return array(
			'css'       => $css,
			'highlight' => $highlight || $has_block || str_contains( $content, '<pre' ),
			'math'      => $math,
		);
	}
}
