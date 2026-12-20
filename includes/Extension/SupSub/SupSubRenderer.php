<?php
/**
 * SupSubRenderer.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\SupSub;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\Xml;

/**
 * Renders superscripts and subscripts.
 */
final class SupSubRenderer implements NodeRendererInterface {

	/**
	 * Create a renderer for one tag.
	 *
	 * @param string $tag Tag name.
	 */
	public function __construct( private string $tag ) {}

	/**
	 * Render a superscript or subscript.
	 *
	 * @param Node                       $node Node to render.
	 * @param ChildNodeRendererInterface $child_renderer Renders child nodes.
	 */
	public function render( Node $node, ChildNodeRendererInterface $child_renderer ): \Stringable {
		$literal = '';
		if ( $node instanceof Superscript || $node instanceof Subscript ) {
			$literal = $node->getLiteral();
		}

		return new HtmlElement( $this->tag, $node->data->get( 'attributes' ), Xml::escape( $literal ) );
	}
}
