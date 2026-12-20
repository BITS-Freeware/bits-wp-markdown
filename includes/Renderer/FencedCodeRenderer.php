<?php
/**
 * Renders fenced code with highlight.php when a language is known.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Renderer;

use Highlight\Highlighter;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\Xml;

/**
 * Renders fenced code with highlight.php when a language is known.
 */
final class FencedCodeRenderer implements NodeRendererInterface {

	private const ALIASES = array(
		'js'        => 'javascript',
		'node'      => 'javascript',
		'ts'        => 'typescript',
		'html'      => 'xml',
		'htm'       => 'xml',
		'svg'       => 'xml',
		'yml'       => 'yaml',
		'sh'        => 'bash',
		'shell'     => 'bash',
		'zsh'       => 'bash',
		'py'        => 'python',
		'c#'        => 'cs',
		'csharp'    => 'cs',
		'c++'       => 'cpp',
		'md'        => 'markdown',
		'plaintext' => '',
		'text'      => '',
		'plain'     => '',
	);

	/**
	 * Syntax highlighter, created once.
	 *
	 * @var Highlighter
	 */
	private Highlighter $highlighter;

	/**
	 * Create the renderer with a highlighter.
	 *
	 * @param Highlighter|null $highlighter Highlighter.
	 */
	public function __construct( ?Highlighter $highlighter = null ) {
		$this->highlighter = $highlighter ?? new Highlighter();
	}

	/**
	 * Render a fenced code block, highlighted when its language is known.
	 *
	 * @param Node                       $node Node to render.
	 * @param ChildNodeRendererInterface $child_renderer Renders child nodes.
	 */
	public function render( Node $node, ChildNodeRendererInterface $child_renderer ): \Stringable {
		FencedCode::assertInstanceOf( $node );

		$attrs    = $node->data->getData( 'attributes' );
		$info     = $node->getInfoWords();
		$language = $info[0] ?? '';
		$code     = $node->getLiteral();
		$resolved = $this->resolve_language( $language );

		if ( '' !== $resolved ) {
			try {
				$highlighted = $this->highlighter->highlight( $resolved, $code );
				$attrs->append( 'class', 'hljs language-' . $highlighted->language );
				return new HtmlElement(
					'pre',
					array( 'class' => 'bristlecone-markdown-code' ),
					new HtmlElement( 'code', $attrs->export(), $highlighted->value )
				);
			} catch ( \Throwable ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// An unknown or broken grammar falls through to escaped output below.
			}
		}

		if ( '' !== $language ) {
			$class = str_starts_with( $language, 'language-' ) ? $language : 'language-' . $language;
			$attrs->append( 'class', $class );
		}

		return new HtmlElement(
			'pre',
			array( 'class' => 'bristlecone-markdown-code' ),
			new HtmlElement( 'code', $attrs->export(), Xml::escape( $code ) )
		);
	}

	/**
	 * The highlighter's name for a fence's language, or null.
	 *
	 * @param string $language Language from the fence's info string.
	 */
	private function resolve_language( string $language ): string {
		$language = strtolower( ltrim( $language, '.' ) );
		if ( str_starts_with( $language, 'language-' ) ) {
			$language = substr( $language, 9 );
		}
		if ( '' === $language ) {
			return '';
		}
		if ( array_key_exists( $language, self::ALIASES ) ) {
			return self::ALIASES[ $language ];
		}
		return $language;
	}
}
