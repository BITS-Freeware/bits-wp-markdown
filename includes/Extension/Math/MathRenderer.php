<?php
/**
 * MathRenderer.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\Math;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\Xml;

/**
 * Renders math for KaTeX to fill in on the page.
 */
final class MathRenderer implements NodeRendererInterface {

	/**
	 * Render math as a span or div that KaTeX fills in.
	 *
	 * @param Node                       $node Node to render.
	 * @param ChildNodeRendererInterface $child_renderer Renders child nodes.
	 */
	public function render( Node $node, ChildNodeRendererInterface $child_renderer ): \Stringable {
		$display = $node instanceof MathBlock;
		$literal = '';
		if ( $node instanceof MathBlock || $node instanceof MathInline ) {
			$literal = $node->getLiteral();
		}

		return new HtmlElement(
			$display ? 'div' : 'span',
			array(
				'class'        => $display ? 'bristlecone-markdown-math bristlecone-markdown-math-display' : 'bristlecone-markdown-math bristlecone-markdown-math-inline',
				'data-display' => $display ? 'true' : 'false',
			),
			Xml::escape( $literal )
		);
	}
}
