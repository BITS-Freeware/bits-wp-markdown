<?php

declare(strict_types=1);

namespace Bristlecone\Markdown\Tests;

use Bristlecone\Markdown\Assets;
use Bristlecone\Markdown\Block;
use Bristlecone\Markdown\Comments;
use Bristlecone\Markdown\Rest;
use Bristlecone\Markdown\Sanitizer;
use Bristlecone\Markdown\Storage;
use Bristlecone\Markdown\Upgrade;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Behavior that depends on WordPress core's own shortcodes, kses, and hooks.
 *
 * Each test runs in its own process with core's shortcodes.php, kses.php,
 * plugin.php, and formatting.php loaded (tests/Support/wordpress.php), so the
 * results are what WordPress itself would produce. The other tests stub these
 * functions and cannot share a process with them.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class WordPressContentTest extends TestCase {

	/** @var array<string, list<array<string, string>|string>> */
	private static array $calls = array();

	protected function setUp(): void {
		require_once __DIR__ . '/Support/wordpress.php';

		self::$calls = array();
		foreach ( array( 'gallery', 'caption', 'embed', 'contact-form-7' ) as $tag ) {
			add_shortcode(
				$tag,
				static function ( $atts, $content, $name ) {
					self::$calls[ $name ][] = array(
						'atts'    => is_array( $atts ) ? $atts : array(),
						'content' => (string) $content,
					);
					return '[ran ' . $name . ']';
				}
			);
		}
	}

	private function document( string $markdown, string $id = '5' ): string {
		return Storage::instance()->convert_document( $markdown, $id )->html;
	}

	public function test_gallery_attributes_reach_the_shortcode(): void {
		$html = $this->document( "Photos:\n\n[gallery ids=\"1,2\" columns=\"3\"]\n" );

		$this->assertStringContainsString( '[gallery ids="1,2" columns="3"]', $html );
		do_shortcode( $html );
		$this->assertSame( array( 'ids' => '1,2', 'columns' => '3' ), self::$calls['gallery'][0]['atts'] );
	}

	public function test_caption_with_an_image_survives_conversion_and_kses(): void {
		$shortcode = '[caption id="attachment_5" align="alignleft" width="300"]<img class="size-medium wp-image-5" src="https://example.com/a.jpg" alt="A cat" width="300" height="200" /> A cat on a mat[/caption]';
		$html      = $this->document( "Intro.\n\n" . $shortcode . "\n\nAfter." );

		$this->assertStringContainsString( $shortcode, $html );
		do_shortcode( $html );
		$call = self::$calls['caption'][0];
		$this->assertSame( '300', $call['atts']['width'] );
		$this->assertSame( 'alignleft', $call['atts']['align'] );
		$this->assertStringContainsString( '<img class="size-medium wp-image-5"', $call['content'] );
		$this->assertStringContainsString( 'A cat on a mat', $call['content'] );
	}

	public function test_embed_shortcode_keeps_its_url(): void {
		$html = $this->document( '[embed width="640"]https://www.youtube.com/watch?v=abc&t=1[/embed]' );

		do_shortcode( $html );
		$this->assertSame( array( 'width' => '640' ), self::$calls['embed'][0]['atts'] );
		// kses writes & as &amp;, which WP_Embed::shortcode() decodes, as for any post.
		$this->assertSame( 'https://www.youtube.com/watch?v=abc&t=1', str_replace( '&amp;', '&', self::$calls['embed'][0]['content'] ) );
	}

	public function test_self_closing_third_party_shortcode_keeps_quoted_attributes(): void {
		$html = $this->document( 'Write to us: [contact-form-7 id="12" title="Contact form 1"]' );

		do_shortcode( $html );
		$this->assertSame( array( 'id' => '12', 'title' => 'Contact form 1' ), self::$calls['contact-form-7'][0]['atts'] );
	}

	public function test_shortcode_in_code_is_shown_and_not_run(): void {
		$html = $this->document( "Type `[gallery ids=\"1\"]` to add one.\n\n```\n[gallery ids=\"2\"]\n```\n\n    [gallery ids=\"3\"]\n" );

		$output = do_shortcode( $html );
		$this->assertArrayNotHasKey( 'gallery', self::$calls );
		$this->assertStringNotContainsString( '[ran gallery]', $output );
		foreach ( array( '1', '2', '3' ) as $id ) {
			$this->assertStringContainsString( 'gallery ids=&quot;' . $id . '&quot;]', $html );
		}
		$this->assertSame( 3, substr_count( html_entity_decode( $html ), '[gallery ids="' ) );
	}

	public function test_markdown_links_named_like_shortcodes_stay_links(): void {
		$html = $this->document( "See [gallery](https://example.com/g) and [caption][ref].\n\n[ref]: https://example.com/c\n" );

		$this->assertStringContainsString( '<a href="https://example.com/g">gallery</a>', $html );
		$this->assertStringContainsString( '<a href="https://example.com/c">caption</a>', $html );
	}

	public function test_escaped_shortcode_is_kept_for_wordpress_to_print(): void {
		$html = $this->document( 'Use [[gallery ids="1"]] to show a gallery.' );

		$this->assertStringContainsString( '[[gallery ids="1"]]', $html );
		$this->assertStringContainsString( '[gallery ids="1"]', do_shortcode( $html ) );
		$this->assertArrayNotHasKey( 'gallery', self::$calls );
	}

	public function test_shortcode_in_a_heading_stays_out_of_its_id(): void {
		$html = $this->document( '# Photos [gallery ids="1"]' );

		$this->assertMatchesRegularExpression( '/<h1 id="photos-?">/', $html );
		$this->assertStringContainsString( '[gallery ids="1"]</h1>', $html );
		$this->assertStringNotContainsString( 'zbcmdsc', $html );
	}

	public function test_conversion_with_shortcodes_is_repeatable(): void {
		$markdown = "[gallery ids=\"1\"]\n\nText [contact-form-7 id=\"2\"]";

		$this->assertSame( $this->document( $markdown ), $this->document( $markdown ) );
	}

	public function test_comments_do_not_protect_shortcodes(): void {
		// WordPress does not run shortcodes in comments, so they are plain text.
		$html = Storage::instance()->convert( '[gallery ids="1"]', array( 'comment' => true ) )->html;

		$this->assertStringContainsString( '[gallery ids=&quot;1&quot;]', $html );
	}

	public function test_comment_markup_keeps_core_tags_and_drops_foreign_ids_classes_and_roles(): void {
		$html = ( new Sanitizer() )->sanitize_comment(
			'<p id="respond" class="button" role="alert">Hi <b>b</b> <i>i</i> <abbr title="x">a</abbr> <q cite="https://example.com">q</q> <s>s</s> <strike>k</strike></p>'
			. '<h2 id="comments">Title</h2><sup id="bristlecone-markdown-fnref-c-1-1"><a href="#bristlecone-markdown-fn-c-1-1">1</a></sup>'
		);

		$this->assertStringContainsString( '<p>Hi <b>b</b> <i>i</i> <abbr title="x">a</abbr> <q cite="https://example.com">q</q> <s>s</s> <strike>k</strike></p>', $html );
		$this->assertStringContainsString( '<h2>Title</h2>', $html );
		$this->assertStringContainsString( '<sup id="bristlecone-markdown-fnref-c-1-1">', $html );
	}

	public function test_comment_allowlist_widens_only_while_a_markdown_comment_is_saved(): void {
		Comments::instance()->register();
		add_filter( 'pre_comment_content', 'wp_filter_kses' );

		$core = wp_kses_allowed_html( 'pre_comment_content' );
		$this->assertArrayNotHasKey( 'p', $core );
		$this->assertArrayNotHasKey( 'class', $core['a'] ?? array() );

		$saved = apply_filters( 'pre_comment_content', "Hi **there**\n\n- one\n- two\n\n<p id=\"respond\" class=\"x\">raw</p>" );
		$this->assertStringContainsString( '<strong>there</strong>', $saved );
		$this->assertStringContainsString( '<li>one</li>', $saved );
		$this->assertStringContainsString( '<p>raw</p>', $saved );

		$this->assertSame( $core, wp_kses_allowed_html( 'pre_comment_content' ) );
	}

	public function test_pingbacks_are_not_converted_or_flagged(): void {
		Comments::instance()->register();

		apply_filters( 'preprocess_comment', array( 'comment_type' => 'pingback' ) );
		$this->assertSame( '**not markdown**', apply_filters( 'pre_comment_content', '**not markdown**' ) );

		do_action( 'wp_insert_comment', 7, new \WP_Comment( (object) array( 'comment_ID' => 7, 'comment_type' => 'pingback' ) ) );
		$this->assertSame( '', get_comment_meta( 7, Comments::META_KEY, true ) );
	}

	public function test_rest_comments_are_flagged(): void {
		Comments::instance()->register();

		// The REST API filters content and inserts the comment without comment_post.
		apply_filters( 'pre_comment_content', '*hello*' );
		do_action( 'wp_insert_comment', 8, new \WP_Comment( (object) array( 'comment_ID' => 8, 'comment_type' => 'comment' ) ) );

		$this->assertSame( 1, get_comment_meta( 8, Comments::META_KEY, true ) );
	}

	public function test_comment_wpautop_is_skipped_for_markdown_comments_only(): void {
		Comments::instance()->register();
		$GLOBALS['bristlecone_markdown_test_comment_meta'][10] = array( Comments::META_KEY => 1 );

		$markdown = new \WP_Comment( (object) array( 'comment_ID' => 10 ) );
		$plain    = new \WP_Comment( (object) array( 'comment_ID' => 11 ) );

		$this->assertSame( "a\n\nb", apply_filters( 'comment_text', "a\n\nb", $markdown ) );
		$this->assertStringContainsString( '<p>a</p>', apply_filters( 'comment_text', "a\n\nb", $plain ) );
		$this->assertSame( 30, has_filter( 'comment_text', 'wpautop' ) );
	}

	public function test_comment_wpautop_removed_by_a_theme_stays_removed(): void {
		Comments::instance()->register();
		remove_filter( 'comment_text', 'wpautop', 30 );
		$GLOBALS['bristlecone_markdown_test_comment_meta'][12] = array( Comments::META_KEY => 1 );

		apply_filters( 'comment_text', 'x', new \WP_Comment( (object) array( 'comment_ID' => 12 ) ) );

		$this->assertFalse( has_filter( 'comment_text', 'wpautop' ) );
	}

	public function test_post_wpautop_is_restored_at_its_priority_and_respects_a_theme(): void {
		Storage::instance()->register();
		$GLOBALS['bristlecone_markdown_test_posts'][20] = new \WP_Post( (object) array( 'ID' => 20, 'post_content' => '<p>a</p>' ) );
		$GLOBALS['bristlecone_markdown_test_posts'][21] = new \WP_Post( (object) array( 'ID' => 21, 'post_content' => 'plain' ) );
		$GLOBALS['bristlecone_markdown_test_meta'][20]  = array( Storage::META_KEY => 1 );

		$GLOBALS['bristlecone_markdown_test_current_post'] = 20;
		$this->assertStringNotContainsString( '<p>a</p>', str_replace( '<p>a</p>', '', (string) apply_filters( 'the_content', "a\n\nb" ) ) );
		$this->assertSame( 10, has_filter( 'the_content', 'wpautop' ) );

		$GLOBALS['bristlecone_markdown_test_current_post'] = 21;
		$this->assertStringContainsString( '<p>a</p>', (string) apply_filters( 'the_content', "a\n\nb" ) );

		remove_filter( 'the_content', 'wpautop' );
		$GLOBALS['bristlecone_markdown_test_current_post'] = 20;
		apply_filters( 'the_content', 'x' );
		$this->assertFalse( has_filter( 'the_content', 'wpautop' ) );
	}

	public function test_repair_finds_both_defects(): void {
		$tags = array( 'gallery', 'caption' );

		$this->assertTrue( Upgrade::needs_reconversion( '<p>[gallery ids=&quot;1,2&quot;]</p>', $tags ) );
		$this->assertTrue( Upgrade::needs_reconversion( '<p><a href="https://youtu.be/x?a=1&amp;b=2">https://youtu.be/x?a=1&amp;b=2</a></p>', $tags ) );
		$this->assertFalse( Upgrade::needs_reconversion( '<p>[gallery ids="1,2"]</p>', $tags ) );
		$this->assertFalse( Upgrade::needs_reconversion( '<p>He said &quot;hi&quot; [unregistered a=&quot;b&quot;]</p>', $tags ) );
		$this->assertFalse( Upgrade::needs_reconversion( '<p><a href="https://example.com">our site</a></p>', $tags ) );
	}

	public function test_repair_reconverts_affected_posts_from_their_source(): void {
		$GLOBALS['wpdb'] = new FakeWpdb( array( 30, 31, 32 ) );

		$GLOBALS['bristlecone_markdown_test_posts'][30] = new \WP_Post( (object) array( 'ID' => 30, 'post_content' => '<p>[gallery ids=&quot;1&quot;]</p>', 'post_content_filtered' => '[gallery ids="1"]' ) );
		$GLOBALS['bristlecone_markdown_test_posts'][31] = new \WP_Post( (object) array( 'ID' => 31, 'post_content' => '<p><a href="https://youtu.be/x">https://youtu.be/x</a></p>', 'post_content_filtered' => 'https://youtu.be/x' ) );
		$GLOBALS['bristlecone_markdown_test_posts'][32] = new \WP_Post( (object) array( 'ID' => 32, 'post_content' => '<p>She said &quot;hi&quot;</p>', 'post_content_filtered' => 'She said "hi"' ) );

		$this->assertSame( 2, Upgrade::instance()->run_batch() );

		$updates = $GLOBALS['wpdb']->updates;
		$this->assertCount( 2, $updates );
		$this->assertSame( array( 'ID' => 30 ), $updates[0]['where'] );
		$this->assertSame( '<p>[gallery ids="1"]</p>', $updates[0]['data']['post_content'] );
		$this->assertSame( '<p>https://youtu.be/x</p>', $updates[1]['data']['post_content'] );
		$this->assertSame( array( 30, 31 ), $GLOBALS['bristlecone_markdown_test_cleaned'] );
		$this->assertSame( Upgrade::DB_VERSION, get_option( Upgrade::VERSION_OPTION ) );
		$this->assertFalse( wp_next_scheduled( Upgrade::CRON_HOOK ) );
	}

	public function test_repair_continues_in_batches(): void {
		$GLOBALS['wpdb'] = new FakeWpdb( range( 1, Upgrade::BATCH ) );

		Upgrade::instance()->run_batch();

		$this->assertSame( Upgrade::BATCH, get_option( Upgrade::CURSOR_OPTION ) );
		$this->assertNotFalse( wp_next_scheduled( Upgrade::CRON_HOOK ) );
		$this->assertFalse( get_option( Upgrade::VERSION_OPTION ) );
		$this->assertStringContainsString( 'p.ID > 0', $GLOBALS['wpdb']->queries[0] );
	}

	public function test_math_assets_load_only_for_rendered_math(): void {
		$assets = Assets::instance();
		$prices = new \WP_Post( (object) array( 'ID' => 40, 'post_content' => '<p>Pay $5 and $10.</p>' ) );
		$math   = new \WP_Post( (object) array( 'ID' => 41, 'post_content' => '<p><span class="bristlecone-markdown-math bristlecone-markdown-math-inline" data-display="false">x^2</span></p>' ) );
		$code   = new \WP_Post( (object) array( 'ID' => 42, 'post_content' => '<pre><code>plain</code></pre>' ) );

		$this->assertFalse( $assets->needs_assets( $prices )['math'] );
		$this->assertTrue( $assets->needs_assets( $math )['math'] );
		$this->assertFalse( $assets->needs_assets( $code )['highlight'] );
	}

	public function test_toc_label_is_escaped_for_css(): void {
		$this->assertSame( 'Inhalt \\"A\\" \\\\ \\3C /style\\3E ', Assets::css_string( 'Inhalt "A" \\ </style>' ) );
		$this->assertStringContainsString( 'content:"Contents"', Assets::toc_title_css() );
	}

	public function test_preview_refuses_oversized_sources(): void {
		$this->assertTrue( Rest::validate_preview_source( str_repeat( 'a', 1000 ) ) );

		$error = Rest::validate_preview_source( str_repeat( 'a', Rest::PREVIEW_MAX_BYTES + 1 ) );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 413, $error->get_error_data()['status'] );
	}

	public function test_block_render_is_cached_and_loads_math_assets(): void {
		$GLOBALS['bristlecone_markdown_test_current_post'] = 50;
		$block = Block::instance();

		$first  = $block->render( array( 'markdown' => 'Area $x^2$' ), '' );
		$second = $block->render( array( 'markdown' => 'Area $x^2$' ), '' );

		$this->assertSame( $first, $second );
		$this->assertSame( 1, $GLOBALS['bristlecone_markdown_test_transient_writes'] );
		$this->assertContains( 'bristlecone-markdown-math', $GLOBALS['bristlecone_markdown_test_enqueued'] );

		$block->render( array( 'markdown' => 'Area $y^2$' ), '' );
		$this->assertSame( 2, $GLOBALS['bristlecone_markdown_test_transient_writes'] );
	}
}

/**
 * Just enough of wpdb for the repair batch.
 */
final class FakeWpdb {

	public string $posts    = 'wp_posts';
	public string $postmeta = 'wp_postmeta';

	/** @var list<string> */
	public array $queries = array();

	/** @var list<array{data: array<string, string>, where: array<string, int>}> */
	public array $updates = array();

	/**
	 * @param list<int> $ids
	 */
	public function __construct( private array $ids ) {}

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	public function prepare( string $query, ...$args ): string {
		return vsprintf( str_replace( array( '%s', '%d' ), array( "'%s'", '%d' ), $query ), $args );
	}

	/**
	 * @return list<string>
	 */
	public function get_col( string $query ): array {
		$this->queries[] = $query;
		return array_map( 'strval', $this->ids );
	}

	/**
	 * @param array<string, string> $data
	 * @param array<string, int>    $where
	 */
	public function update( string $table, array $data, array $where ): int {
		$this->updates[] = array(
			'data'  => $data,
			'where' => $where,
		);
		return 1;
	}
}
