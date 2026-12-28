<?php

declare(strict_types=1);

namespace Bristlecone\Markdown\Tests;

use Bristlecone\Markdown\Parser;
use PHPUnit\Framework\TestCase;

final class ParserTest extends TestCase {

	private Parser $parser;

	protected function setUp(): void {
		$this->parser = new Parser();
	}

	public function test_emphasis_and_highlight(): void {
		$html = $this->html( '**bold** *italic* ~~strike~~ ==mark==' );
		$this->assertStringContainsString( '<strong>bold</strong>', $html );
		$this->assertStringContainsString( '<em>italic</em>', $html );
		$this->assertStringContainsString( '<del>strike</del>', $html );
		$this->assertStringContainsString( '<mark>mark</mark>', $html );
	}

	public function test_headings_tables_and_code(): void {
		$markdown = "# Title\n\n| A | B |\n| --- | --- |\n| 1 | 2 |\n\n```php\necho \"hi\";\n```\n";
		$html     = $this->html( $markdown );
		$this->assertStringContainsString( '<h1', $html );
		$this->assertStringContainsString( '<table>', $html );
		$this->assertStringContainsString( '<pre', $html );
		$this->assertStringContainsString( 'echo', $html );
	}

	public function test_named_and_inline_footnotes(): void {
		$markdown = "Hello[^1] and more[^this is inline.]\n\n[^1]: Named footnote.\n";
		$html     = $this->html( $markdown, array( 'id' => '12' ) );
		$this->assertStringContainsString( 'bristlecone-markdown-fn-12-', $html );
		$this->assertStringContainsString( 'Named footnote', $html );
		$this->assertStringContainsString( 'this is inline', $html );
		$this->assertStringContainsString( 'bristlecone-markdown-footnotes', $html );
	}

	public function test_footnote_labels_match_regardless_of_letter_case(): void {
		$html = $this->html( "Text[^Note]\n\n[^note]: The footnote.\n", array( 'id' => '7' ) );
		$this->assertStringContainsString( 'href="#bristlecone-markdown-fn-7-note"', $html );
		$this->assertStringContainsString( 'The footnote.', $html );
		$this->assertStringNotContainsString( '[^Note]', $html );
	}

	public function test_bare_url_in_brackets_leaves_the_closing_bracket_out(): void {
		$html = $this->html( 'Text [see http://example.com/?q=1] here.' );
		$this->assertStringContainsString( '<a href="http://example.com/?q=1">http://example.com/?q=1</a>]', $html );
	}

	public function test_emphasis_around_strikethrough_touching_words(): void {
		$html = $this->html( 'foo**~~bar~~**baz' );
		$this->assertStringContainsString( 'foo<strong><del>bar</del></strong>baz', $html );
	}

	public function test_math_and_sup_sub(): void {
		$html = $this->html( 'Area is $x^2$ and 100m^2 and x~z and y^(a+b)^.' );
		$this->assertStringContainsString( 'bristlecone-markdown-math', $html );
		$this->assertStringContainsString( '<sup>2</sup>', $html );
		$this->assertStringContainsString( '<sub>z</sub>', $html );
		$this->assertStringContainsString( '<sup>a+b</sup>', $html );
	}

	public function test_display_math(): void {
		$html = $this->html( "$$\nE=mc^2\n$$" );
		$this->assertStringContainsString( 'bristlecone-markdown-math-display', $html );
		$this->assertStringContainsString( 'E=mc^2', $html );
	}

	public function test_page_break_and_writer_comment(): void {
		$html = $this->html( "Visible\n\n// secret comment\n\n+++\n\nAfter break" );
		$this->assertStringNotContainsString( 'secret comment', $html );
		$this->assertStringContainsString( 'bristlecone-markdown-page-break', $html );
		$this->assertStringContainsString( 'Visible', $html );
		$this->assertStringContainsString( 'After break', $html );
	}

	public function test_front_matter_interpolation_and_toc(): void {
		$markdown = "---\nMe: Bob Loblaw\ntitle: Hello\n---\n\nSincerely, [%me]\n\n{{TOC}}\n\n## One\n\n## Two\n";
		$result   = $this->parser->convert( $markdown );
		$this->assertSame( 'Hello', $result->front_matter['title'] ?? null );
		$this->assertStringContainsString( 'Bob Loblaw', $result->html );
		$this->assertStringContainsString( 'bristlecone-markdown-toc', $result->html );
		$this->assertStringContainsString( '#one', $result->html );
	}

	public function test_heading_cross_reference_and_label(): void {
		$markdown = "# My Level 1 Header [My Label]\n\nSee [My Level 1 Header][] and [My Label][].\n";
		$html     = $this->html( $markdown );
		$this->assertStringContainsString( 'href="#my-level-1-header"', $html );
		$this->assertStringNotContainsString( '[My Label]', $html );
	}

	public function test_citations(): void {
		$markdown = "A claim[p. 23][#Doe:2006].\n\n[#Doe:2006]: John Doe. Some Big Fancy Book. Vanity Press, 2006.\n";
		$html     = $this->html( $markdown );
		$this->assertStringContainsString( 'bristlecone-markdown-citation', $html );
		$this->assertStringContainsString( 'p. 23', $html );
		$this->assertStringContainsString( 'bristlecone-markdown-bibliography', $html );
		$this->assertStringContainsString( 'John Doe', $html );
	}

	public function test_safe_html_passes_and_script_is_disallowed(): void {
		$html = $this->html( 'Hello <span class="ok">there</span> and <script>alert(1)</script>' );
		$this->assertStringContainsString( '<span class="ok">there</span>', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_conversion_result_flags(): void {
		$result = $this->parser->convert( '$$a$$ and `code`' );
		$this->assertTrue( $result->has_math );
	}

	/**
	 * WordPress's auto-embed pattern for a URL in its own paragraph
	 * (WP_Embed::autoembed() in wp-includes/class-wp-embed.php).
	 */
	private const AUTOEMBED_PARAGRAPH = '|(<p(?: [^>]*)?>\s*)(https?://[^\s<>"]+)(\s*<\/p>)|i';

	public function test_url_alone_in_a_paragraph_stays_plain_for_wordpress_to_embed(): void {
		$html = $this->html( "Watch:\n\nhttps://www.youtube.com/watch?v=abc&t=10\n\nDone.", array( 'embeds' => true ) );

		$this->assertStringContainsString( '<p>https://www.youtube.com/watch?v=abc&amp;t=10</p>', $html );
		$this->assertMatchesRegularExpression( self::AUTOEMBED_PARAGRAPH, $html );
	}

	public function test_url_inside_a_sentence_is_still_linked(): void {
		$html = $this->html( 'See https://example.com/page for more.', array( 'embeds' => true ) );

		$this->assertStringContainsString( '<a href="https://example.com/page">https://example.com/page</a>', $html );
	}

	public function test_url_paragraph_is_linked_where_wordpress_does_not_embed(): void {
		// Blocks, comments, and previews get no auto-embed pass, so the link stays.
		$html = $this->html( 'https://www.youtube.com/watch?v=abc' );

		$this->assertStringContainsString( '<a href="https://www.youtube.com/watch?v=abc">', $html );
	}

	public function test_link_with_its_own_text_is_kept(): void {
		$html = $this->html( '[the video](https://www.youtube.com/watch?v=abc)', array( 'embeds' => true ) );

		$this->assertStringContainsString( '<a href="https://www.youtube.com/watch?v=abc">the video</a>', $html );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function price_provider(): array {
		return array(
			'range'              => array( 'Tickets cost $5-$10 at the door.' ),
			'slashes'            => array( 'Sizes are $5/$10/$20.' ),
			'parentheses'        => array( 'Prices ($5)($10) apply.' ),
			'thousands with dash' => array( 'Budget: $5k–$10k.' ),
			'cents'              => array( 'Was $5.00/$10.00 each.' ),
			'no space before'    => array( 'Either $5 and$10 works.' ),
			'spaced'             => array( 'Either $5 and $10 works.' ),
			'two amounts'        => array( 'Pay $100 or $200.' ),
			'currency prefix'    => array( 'It costs US$5 or US$10.' ),
		);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'price_provider' )]
	public function test_prices_are_not_math( string $markdown ): void {
		$html = $this->html( $markdown );

		$this->assertStringNotContainsString( 'bristlecone-markdown-math', $html );
		$this->assertStringContainsString( '$', $html );
	}

	public function test_prices_in_a_table_are_not_math(): void {
		$html = $this->html( "| Item | Price |\n| --- | --- |\n| A | $5 |\n| B | $10 |\n" );

		$this->assertStringNotContainsString( 'bristlecone-markdown-math', $html );
	}

	public function test_math_followed_by_text_still_renders(): void {
		$html = $this->html( 'Let $x^2$ be positive and $y$, then $a+b$.' );

		$this->assertSame( 3, substr_count( $html, 'bristlecone-markdown-math-inline' ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function reserved_heading_provider(): array {
		return array(
			'comments' => array( '# Comments', 'comments-1' ),
			'respond'  => array( '## Respond', 'respond-1' ),
			'content'  => array( '### Content', 'content-1' ),
		);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'reserved_heading_provider' )]
	public function test_headings_do_not_take_theme_anchors( string $markdown, string $id ): void {
		$html = $this->html( $markdown . "\n\n{{TOC}}" );

		$this->assertStringContainsString( 'id="' . $id . '"', $html );
		$this->assertStringContainsString( 'href="#' . $id . '"', $html );
		$this->assertDoesNotMatchRegularExpression( '/id="(comments|respond|content)"/', $html );
	}

	public function test_explicit_heading_id_is_kept_even_when_reserved(): void {
		$html = $this->html( '# Leave a Reply {#respond}' );

		$this->assertStringContainsString( 'id="respond"', $html );
	}

	public function test_citation_ids_use_the_plugin_prefix_and_keep_the_old_anchor(): void {
		$html = $this->html( "A claim[p. 23][#Doe:2006].\n\n[#Doe:2006]: John Doe.\n" );

		$this->assertStringContainsString( 'href="#bristlecone-markdown-ref-doe-2006"', $html );
		$this->assertStringContainsString( '<li id="bristlecone-markdown-ref-doe-2006">', $html );
		$this->assertStringContainsString( '<span id="bits-ref-doe-2006"></span>', $html );
	}

	public function test_comment_context_skips_front_matter_and_interpolation(): void {
		$markdown = "---\ntitle: Not front matter\n---\n\nHello [%title]";
		$result   = $this->parser->convert( $markdown, array( 'comment' => true ) );

		$this->assertSame( array(), $result->front_matter );
		$this->assertStringContainsString( 'title: Not front matter', $result->html );
		$this->assertStringContainsString( '[%title]', $result->html );
	}

	public function test_comment_context_has_no_attributes_heading_ids_or_toc(): void {
		$html = $this->html( "# Respond {#respond .big}\n\n{{TOC}}\n\nText {.x #y}", array( 'comment' => true ) );

		$this->assertStringNotContainsString( 'id=', $html );
		$this->assertStringNotContainsString( 'class=', $html );
		$this->assertStringNotContainsString( 'bristlecone-markdown-toc', $html );
		$this->assertStringContainsString( '{#respond .big}', $html );
	}

	public function test_comment_context_keeps_footnotes_with_prefixed_ids(): void {
		$html = $this->html( "Hi[^1]\n\n[^1]: Note.", array( 'comment' => true, 'id' => 'c-1' ) );

		$this->assertStringContainsString( 'id="bristlecone-markdown-fn-c-1-1"', $html );
		$this->assertStringContainsString( 'Note.', $html );
	}

	private function html( string $markdown, array $context = array() ): string {
		return $this->parser->convert( $markdown, $context )->html;
	}
}
