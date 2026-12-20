<?php
/**
 * Converts Markdown to HTML using a CommonMark environment with iA Writer-aligned extras.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

use Bristlecone\Markdown\Extension\MarkdownExtension;
use Bristlecone\Markdown\Renderer\FencedCodeRenderer;
use Bristlecone\Markdown\Extension\Autolink\BareUrlProcessor;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\DescriptionList\DescriptionListExtension;
use League\CommonMark\Extension\DisallowedRawHtml\DisallowedRawHtmlExtension;
use League\CommonMark\Extension\Footnote\FootnoteExtension;
use League\CommonMark\Extension\FrontMatter\Data\SymfonyYamlFrontMatterParser;
use League\CommonMark\Extension\FrontMatter\Exception\InvalidFrontMatterException;
use League\CommonMark\Extension\FrontMatter\FrontMatterParser;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkProcessor;
use League\CommonMark\Extension\Highlight\HighlightExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TableOfContents\TableOfContentsExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Converts Markdown to HTML using a CommonMark environment with iA Writer-aligned extras.
 */
final class Parser {

	/**
	 * Preprocessor for iA Writer syntax.
	 *
	 * @var Preprocessor
	 */
	private Preprocessor $preprocessor;

	/**
	 * Create a parser.
	 *
	 * @param Preprocessor|null $preprocessor Preprocessor to use.
	 */
	public function __construct( ?Preprocessor $preprocessor = null ) {
		$this->preprocessor = $preprocessor ?? new Preprocessor();
	}

	/**
	 * Convert Markdown to HTML.
	 *
	 * Context keys:
	 * - id: a per-document key that keeps footnote ids unique on archive pages.
	 * - highlight, math: the site's syntax highlighting and math settings.
	 * - interpolate: replace `[%key]` with front matter values.
	 * - comment: a visitor's comment. No front matter, interpolation, `{.class #id}`
	 *   attributes, heading ids, permalinks, table of contents, or shortcodes.
	 * - shortcodes: keep registered shortcodes intact (default: on, except comments).
	 * - embeds: leave a paragraph that is only a URL unlinked so WordPress can embed
	 *   it. Only whole-document posts get WordPress's auto-embed pass.
	 *
	 * @param string $markdown Markdown source.
	 * @param array  $context Conversion context.
	 */
	public function convert( string $markdown, array $context = array() ): ConversionResult {
		$id      = $this->sanitize_id( (string) ( $context['id'] ?? 'p' ) );
		$comment = (bool) ( $context['comment'] ?? false );

		$front_matter = array();
		if ( ! $comment ) {
			try {
				$fm_parser = new FrontMatterParser( new SymfonyYamlFrontMatterParser() );
				$parsed    = $fm_parser->parse( $markdown );
				$raw_fm    = $parsed->getFrontMatter();
				if ( is_array( $raw_fm ) ) {
					$front_matter = $raw_fm;
				}
				$markdown = $parsed->getContent();
			} catch ( InvalidFrontMatterException ) {
				// Keep the original document if YAML is not actually front matter.
				$front_matter = array();
			}
		}

		if ( ! $comment && ( $context['interpolate'] ?? true ) && array() !== $front_matter ) {
			$markdown = $this->interpolate( $markdown, $front_matter );
		}

		$guard = ( $context['shortcodes'] ?? ! $comment ) ? new ShortcodeGuard() : null;
		if ( null !== $guard ) {
			$markdown = $guard->protect( $markdown );
		}

		$preprocessed = $this->preprocessor->process(
			$markdown,
			array(
				'heading_ids'      => ! $comment,
				'references_title' => function_exists( '__' ) ? __( 'References', 'bristlecone-markdown' ) : 'References',
			)
		);
		$markdown     = $preprocessed['markdown'];

		$config = array(
			'html_input'          => 'allow',
			'allow_unsafe_links'  => false,
			'max_nesting_level'   => 100,
			'heading_permalink'   => array(
				'min_heading_level'   => 1,
				'max_heading_level'   => 6,
				'insert'              => HeadingPermalinkProcessor::INSERT_BEFORE,
				'id_prefix'           => '',
				'fragment_prefix'     => '',
				'apply_id_to_heading' => true,
				'html_class'          => 'bristlecone-markdown-heading-permalink',
				'symbol'              => '',
				'title'               => function_exists( '__' ) ? __( 'Permalink', 'bristlecone-markdown' ) : 'Permalink',
				'aria_hidden'         => true,
			),
			'table_of_contents'   => array(
				'position'          => 'placeholder',
				'placeholder'       => '{{TOC}}',
				'html_class'        => 'bristlecone-markdown-toc',
				'min_heading_level' => 1,
				'max_heading_level' => 6,
				'style'             => 'bullet',
				'normalize'         => 'relative',
			),
			'footnote'            => array(
				'backref_class'           => 'bristlecone-markdown-footnote-backref',
				'container_class'         => 'bristlecone-markdown-footnotes',
				'ref_class'               => 'bristlecone-markdown-footnote-ref',
				'footnote_class'          => 'bristlecone-markdown-footnote',
				'ref_id_prefix'           => 'bristlecone-markdown-fnref-' . $id . '-',
				'footnote_id_prefix'      => 'bristlecone-markdown-fn-' . $id . '-',
				'enable_inline_footnotes' => true,
			),
			'disallowed_raw_html' => array(
				'disallowed_tags' => array(
					'title',
					'textarea',
					'style',
					'xmp',
					'iframe',
					'noembed',
					'noframes',
					'script',
					'plaintext',
					'form',
					'input',
					'button',
					'select',
					'option',
					'object',
					'embed',
					'link',
					'meta',
					'base',
				),
			),
			'slug_normalizer'     => array(
				'max_length' => 80,
			),
		);

		$environment = new Environment( $config );
		$environment->addExtension( new CommonMarkCoreExtension() );
		$environment->addExtension( new AutolinkExtension() );
		$environment->addExtension( new DisallowedRawHtmlExtension() );
		$environment->addExtension( new StrikethroughExtension() );
		$environment->addExtension( new TableExtension() );
		$environment->addExtension( new HighlightExtension() );
		$environment->addExtension( new DescriptionListExtension() );
		$environment->addExtension( new FootnoteExtension() );
		if ( ! $comment ) {
			// In comments these would let a visitor set ids and classes, such as
			// id="respond", that collide with the theme's own anchors and styles.
			$environment->addExtension( new AttributesExtension() );
			$environment->addExtension( new HeadingPermalinkExtension() );
			$environment->addExtension( new TableOfContentsExtension() );
		}
		$environment->addExtension( new MarkdownExtension( (bool) ( $context['math'] ?? true ), ! $comment ) );

		if ( $context['embeds'] ?? false ) {
			$environment->addEventListener( DocumentParsedEvent::class, array( new BareUrlProcessor(), 'unlink' ), -200 );
		}

		if ( $context['highlight'] ?? true ) {
			$environment->addRenderer( FencedCode::class, new FencedCodeRenderer() );
		}

		$converter = new MarkdownConverter( $environment );
		$html      = trim( (string) $converter->convert( $markdown ) );
		if ( null !== $guard ) {
			$html = $guard->restore( $html );
		}

		return new ConversionResult(
			$html,
			$front_matter,
			str_contains( $html, 'bristlecone-markdown-math' ),
			str_contains( $html, 'hljs' ) || str_contains( $html, '<pre>' ),
		);
	}

	/**
	 * Replace `[%key]` with front matter values.
	 *
	 * @param string $markdown Markdown source.
	 * @param array  $front_matter Parsed front matter.
	 */
	public function interpolate( string $markdown, array $front_matter ): string {
		$map = array();
		foreach ( $front_matter as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$map[ mb_strtolower( (string) $key, 'UTF-8' ) ] = (string) $value;
		}

		return (string) preg_replace_callback(
			'/\[%([A-Za-z0-9 _-]+)\]/',
			static function ( array $match ) use ( $map ): string {
				$lookup = mb_strtolower( trim( $match[1] ), 'UTF-8' );
				return $map[ $lookup ] ?? $match[0];
			},
			$markdown
		);
	}

	/**
	 * A footnote id key with only safe characters.
	 *
	 * @param string $id Document key.
	 */
	private function sanitize_id( string $id ): string {
		$clean = preg_replace( '/[^a-zA-Z0-9_-]/', '', $id ) ?? '';
		return '' !== $clean ? $clean : 'p';
	}
}
