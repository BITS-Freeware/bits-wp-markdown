<?php
/**
 * Front-end and editor assets. KaTeX loads only when math is present.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Front-end and editor assets. KaTeX loads only when math is present.
 */
final class Assets {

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
	 * Hook asset registration and enqueueing.
	 */
	public function register(): void {
		// Registered on init so block.json can name these handles in the editor too.
		add_action( 'init', array( $this, 'register_assets' ) );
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
	 * @param string       $post_type Screen post type.
	 * @param bool         $is_block_editor Whether the screen is the block editor.
	 * @param list<string> $enabled_types Post types with whole-document Markdown.
	 */
	public static function wants_classic_list_continuation( string $post_type, bool $is_block_editor, array $enabled_types ): bool {
		return ! $is_block_editor && '' !== $post_type && in_array( $post_type, $enabled_types, true );
	}

	/**
	 * Register every style and script handle the plugin uses.
	 */
	public function register_assets(): void {
		wp_register_style(
			'bristlecone-markdown',
			BRISTLECONE_MARKDOWN_URL . 'assets/css/frontend.css',
			array(),
			BRISTLECONE_MARKDOWN_VERSION
		);
		wp_add_inline_style( 'bristlecone-markdown', self::toc_title_css() );

		wp_register_style(
			'bristlecone-markdown-editor',
			BRISTLECONE_MARKDOWN_URL . 'assets/css/editor.css',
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
	}

	/**
	 * The table of contents label, translated, as CSS.
	 */
	public static function toc_title_css(): string {
		$title = function_exists( '__' ) ? __( 'Contents', 'bristlecone-markdown' ) : 'Contents';

		return '.bristlecone-markdown-toc::before,.bits-markdown-toc::before{content:"' . self::css_string( (string) $title ) . '"}';
	}

	/**
	 * Escape text for a double-quoted CSS string inside a style element.
	 *
	 * @param string $text Text.
	 */
	public static function css_string( string $text ): string {
		$text = str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $text );
		$text = (string) preg_replace( '/[\r\n]+/', '\\A ', $text );

		return str_replace( array( '<', '>' ), array( '\\3C ', '\\3E ' ), $text );
	}

	/**
	 * Enqueue front-end assets for the posts this page shows.
	 */
	public function enqueue_frontend(): void {
		if ( is_admin() ) {
			return;
		}

		$needs = array(
			'css'       => false,
			'highlight' => false,
			'math'      => false,
		);
		foreach ( $this->displayed_posts() as $post ) {
			foreach ( $this->needs_assets( $post ) as $asset => $needed ) {
				$needs[ $asset ] = $needs[ $asset ] || $needed;
			}
		}

		$this->enqueue( $needs['css'], $needs['highlight'], $needs['math'] );
	}

	/**
	 * Enqueue front-end assets. Also called while a Markdown block renders,
	 * for content the page-level check could not see.
	 *
	 * @param bool $css Css.
	 * @param bool $highlight Highlight.
	 * @param bool $math Whether math syntax is enabled.
	 */
	public function enqueue( bool $css, bool $highlight, bool $math ): void {
		if ( $css || $highlight || $math ) {
			wp_enqueue_style( 'bristlecone-markdown' );
		}

		if ( $highlight && Settings::instance()->highlighting_enabled() ) {
			wp_enqueue_style( 'bristlecone-markdown-highlight' );
		}

		if ( $math && Settings::instance()->math_enabled() ) {
			wp_enqueue_style( 'bristlecone-markdown-katex' );
			wp_enqueue_script( 'bristlecone-markdown-math' );
		}
	}

	/**
	 * Every post the main query shows: one on a single view, all of them on
	 * the home page, archives, and search results.
	 *
	 * @return list<\WP_Post>
	 */
	private function displayed_posts(): array {
		$posts = array();
		$query = $GLOBALS['wp_query'] ?? null;
		if ( is_object( $query ) && isset( $query->posts ) && is_array( $query->posts ) ) {
			foreach ( $query->posts as $post ) {
				if ( $post instanceof \WP_Post ) {
					$posts[] = $post;
				}
			}
		}

		if ( array() === $posts ) {
			$post = get_post();
			if ( $post instanceof \WP_Post ) {
				$posts[] = $post;
			}
		}

		return $posts;
	}

	/**
	 * Enqueue the block editor's styles, highlighting, and math.
	 */
	public function enqueue_editor(): void {
		wp_enqueue_style( 'bristlecone-markdown-editor' );

		if ( Settings::instance()->highlighting_enabled() ) {
			wp_enqueue_style( 'bristlecone-markdown-highlight' );
		}

		if ( Settings::instance()->math_enabled() ) {
			wp_enqueue_style( 'bristlecone-markdown-katex' );
			wp_enqueue_script( 'bristlecone-markdown-math' );
		}

		wp_enqueue_style( 'bristlecone-markdown' );
	}

	/**
	 * Which assets a post needs, judged from the HTML the parser stored.
	 *
	 * Math and highlighting are detected by the classes the parser writes, not by
	 * "$" or "<pre" in the text, so a post that mentions two prices or shows
	 * unhighlighted code does not load KaTeX or the highlight theme. Markdown
	 * blocks store their rendered HTML in the block, so the same classes appear
	 * in post_content; Block::render() covers a block without it.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array{css: bool, highlight: bool, math: bool}
	 */
	public function needs_assets( \WP_Post $post ): array {
		$content   = (string) $post->post_content;
		$math      = str_contains( $content, 'bristlecone-markdown-math' ) || str_contains( $content, 'bits-markdown-math' );
		$highlight = str_contains( $content, 'hljs' );
		$has_block = str_contains( $content, '<!-- wp:bristlecone/markdown' ) || str_contains( $content, '<!-- wp:bits/markdown' ) || str_contains( $content, '<!-- wp:jetpack/markdown' );
		$css       = $math || $highlight || $has_block
			|| str_contains( $content, 'bristlecone-markdown' ) || str_contains( $content, 'bits-markdown' ) || str_contains( $content, 'wp-block-jetpack-markdown' )
			|| Storage::instance()->is_markdown_post( (int) $post->ID );

		return array(
			'css'       => $css,
			'highlight' => $highlight,
			'math'      => $math,
		);
	}
}
