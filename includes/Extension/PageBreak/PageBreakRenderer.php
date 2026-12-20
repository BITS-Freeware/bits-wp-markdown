<?php
/**
 * PageBreakRenderer.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\PageBreak;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * Renders a page break.
 */
final class PageBreakRenderer implements NodeRendererInterface {

	/**
	 * Render a page break.
	 *
	 * @param Node                       $node Node to render.
	 * @param ChildNodeRendererInterface $child_renderer Renders child nodes.
	 */
	public function render( Node $node, ChildNodeRendererInterface $child_renderer ): \Stringable {
		PageBreak::assertInstanceOf( $node );

		return new HtmlElement(
			'hr',
			array(
				'class' => 'bristlecone-markdown-page-break',
			),
			'',
			true
		);
	}
}
