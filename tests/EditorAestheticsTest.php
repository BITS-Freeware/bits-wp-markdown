<?php

declare(strict_types=1);

namespace Bristlecone\Markdown\Tests;

use Bristlecone\Markdown\Assets;
use PHPUnit\Framework\TestCase;

/**
 * Editor writing-surface contracts for 1.2.0 (no WordPress runtime).
 */
final class EditorAestheticsTest extends TestCase {

	private function plugin_root(): string {
		return dirname( __DIR__ );
	}

	public function test_version_is_feature_bump(): void {
		$plugin = file_get_contents( $this->plugin_root() . '/bristlecone-markdown.php' );
		$readme = file_get_contents( $this->plugin_root() . '/readme.txt' );

		$this->assertIsString( $plugin );
		$this->assertIsString( $readme );
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Version:\s*1\.6\.0$/m', $plugin );
		$this->assertStringContainsString( "define( 'BRISTLECONE_MARKDOWN_VERSION', '1.6.0' );", $plugin );
		$this->assertMatchesRegularExpression( '/^Stable tag:\s*1\.6\.0$/m', $readme );
		$this->assertStringContainsString( '= 1.6.0 =', $readme );
	}

	public function test_initial_slash_opens_block_search(): void {
		$js = file_get_contents( $this->plugin_root() . '/assets/js/block.js' );
		$this->assertIsString( $js );
		$this->assertStringContainsString( "value === '/' && openSlashInserter( props.clientId )", $js );
		$this->assertStringContainsString( '__experimentalSlashInserter: true', $js );
		$this->assertStringContainsString( "createBlock( 'core/paragraph' )", $js );
	}

	public function test_return_continues_lists_in_the_source_field(): void {
		$js     = file_get_contents( $this->plugin_root() . '/assets/js/block.js' );
		$lists  = file_get_contents( $this->plugin_root() . '/assets/js/list-continuation.js' );
		$php    = file_get_contents( $this->plugin_root() . '/includes/Block.php' );
		$readme = file_get_contents( $this->plugin_root() . '/readme.txt' );
		$this->assertIsString( $js );
		$this->assertIsString( $lists );
		$this->assertIsString( $php );
		$this->assertIsString( $readme );

		// The source field hands Return to the list helper, which the tests in tests/js cover.
		$this->assertStringContainsString( 'onKeyDown: handleSourceKeyDown', $js );
		$this->assertStringContainsString( 'window.bristleconeMarkdownListContinuation', $js );
		$this->assertStringContainsString( 'lists.isPlainReturn( event )', $js );
		$this->assertStringContainsString( 'root.bristleconeMarkdownListContinuation = api', $lists );

		// The helper loads before the block script.
		$this->assertStringContainsString( "'bristlecone-markdown-list-continuation',\n\t\t\tBRISTLECONE_MARKDOWN_URL . 'assets/js/list-continuation.js'", $php );
		$this->assertMatchesRegularExpression( "/'wp-dom-ready',\\s*'bristlecone-markdown-list-continuation',\\s*\\)/", $php );

		$this->assertStringContainsString( 'Pressing Return in a list starts the next bullet or number', $readme );
	}

	public function test_classic_editor_text_box_continues_lists(): void {
		$classic = file_get_contents( $this->plugin_root() . '/assets/js/classic-editor.js' );
		$assets  = file_get_contents( $this->plugin_root() . '/includes/Assets.php' );
		$readme  = file_get_contents( $this->plugin_root() . '/readme.txt' );
		$this->assertIsString( $classic );
		$this->assertIsString( $assets );
		$this->assertIsString( $readme );

		$this->assertStringContainsString( "lists.attach( document.getElementById( 'content' ) )", $classic );
		$this->assertStringContainsString( 'add_action( \'admin_enqueue_scripts\', array( $this, \'enqueue_classic_editor\' ) );', $assets );
		$this->assertMatchesRegularExpression( "/'bristlecone-markdown-classic-editor',\\s*BRISTLECONE_MARKDOWN_URL \\. 'assets\\/js\\/classic-editor\\.js',\\s*array\\( 'bristlecone-markdown-list-continuation' \\)/", $assets );
		$this->assertStringContainsString( 'The Classic Editor’s text box continues lists on Return', $readme );

		// Only Classic Editor screens of post types with whole-document Markdown.
		$this->assertTrue( Assets::wants_classic_list_continuation( 'post', false, array( 'post', 'page' ) ) );
		$this->assertFalse( Assets::wants_classic_list_continuation( 'post', true, array( 'post', 'page' ) ) );
		$this->assertFalse( Assets::wants_classic_list_continuation( 'product', false, array( 'post', 'page' ) ) );
		$this->assertFalse( Assets::wants_classic_list_continuation( '', false, array( 'post', 'page' ) ) );
		$this->assertFalse( Assets::wants_classic_list_continuation( 'post', false, array() ) );
	}

	public function test_source_uses_plain_text_and_placeholder(): void {
		$js = file_get_contents( $this->plugin_root() . '/assets/js/block.js' );
		$this->assertIsString( $js );
		$this->assertStringContainsString( 'wp.blockEditor.PlainText', $js );
		$this->assertStringNotContainsString( 'TextareaControl', $js );
		$this->assertStringContainsString( 'Write your _Markdown_ **here**…', $js );
		$this->assertStringContainsString( 'showingPlaceholder', $js );
		$this->assertStringContainsString( 'showingPreview', $js );
		$this->assertStringContainsString( "path: '/bristlecone-markdown/v1/preview'", $js );
		$this->assertStringContainsString( 'renderMath', $js );
		$this->assertStringContainsString( 'persistHtml', $js );
		$this->assertStringContainsString( 'compatibility', $js );
	}

	public function test_editor_css_is_borderless_and_not_sibling_product(): void {
		$css = file_get_contents( $this->plugin_root() . '/assets/css/editor.css' );
		$this->assertIsString( $css );
		$this->assertStringContainsString( 'resize: none', $css );
		$this->assertStringContainsString( 'opacity: 0.62', $css );
		$this->assertStringContainsString( 'bristlecone-markdown-placeholder', $css );
		$this->assertStringNotContainsString( 'border: 1px solid #dcdcde', $css );
		$this->assertStringNotContainsString( 'min-height: 280px', $css );
		$this->assertStringNotContainsString( 'Newsreader', $css );
		$this->assertStringNotContainsString( '#0f5c59', $css );
		$this->assertStringNotContainsString( '#f3efe6', $css );
		$this->assertStringNotContainsString( 'jetpack', $css );
	}

	public function test_frontend_content_chrome_is_unchanged(): void {
		$css = file_get_contents( $this->plugin_root() . '/assets/css/frontend.css' );
		$this->assertIsString( $css );
		$this->assertStringContainsString( 'border: 1px solid #c3c4c7', $css );
		$this->assertStringContainsString( 'border: 1px solid #dcdcde', $css );
		$this->assertStringContainsString( '.bristlecone-markdown-toc', $css );
	}

	public function test_product_and_design_docs_are_bristlecone_owned(): void {
		$product = file_get_contents( $this->plugin_root() . '/PRODUCT.md' );
		$design  = file_get_contents( $this->plugin_root() . '/DESIGN.md' );
		$this->assertIsString( $product );
		$this->assertIsString( $design );
		$this->assertStringContainsString( 'impeccable:product-schema 1', $product );
		$this->assertStringContainsString( 'Bristlecone Markdown', $product );
		$this->assertStringContainsString( 'The Writing Canvas', $design );
		$this->assertStringContainsString( 'Do not copy sibling-product', $design );
		$this->assertStringContainsString( 'Do not load Newsreader', $design );
		$this->assertStringContainsString( 'ship Jetpack logos', $design );
		$this->assertStringContainsString( 'Must not import sibling-product', $product );
	}
}
