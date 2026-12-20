<?php
/**
 * WriterCommentRenderer.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\WriterComment;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Renders unpublished comments as nothing.
 */
final class WriterCommentRenderer implements NodeRendererInterface {

	/**
	 * Render nothing: unpublished comments stay out of the page.
	 *
	 * @param Node                       $node Node to render.
	 * @param ChildNodeRendererInterface $child_renderer Renders child nodes.
	 */
	public function render( Node $node, ChildNodeRendererInterface $child_renderer ): string {
		return '';
	}
}
