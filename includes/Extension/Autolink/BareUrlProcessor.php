<?php
/**
 * Leave a paragraph that is only a web address as plain text.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\Autolink;

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Text;

/**
 * Leave a paragraph that is only a web address as plain text.
 *
 * WordPress embeds a URL that stands alone in its own paragraph (YouTube,
 * Vimeo, and other oEmbed providers) and links any other. A Markdown autolink
 * turns that paragraph into `<p><a href="…">…</a></p>`, which WordPress no
 * longer recognizes, so the embed is lost.
 */
final class BareUrlProcessor {

	/**
	 * Turn each top-level paragraph that is only a web address back into plain text.
	 *
	 * @param DocumentParsedEvent $event Parsed document event.
	 */
	public function unlink( DocumentParsedEvent $event ): void {
		foreach ( $event->getDocument()->children() as $block ) {
			if ( ! $block instanceof Paragraph ) {
				continue;
			}

			$link = $block->firstChild();
			if ( ! $link instanceof Link || null !== $link->next() || null !== $link->getTitle() ) {
				continue;
			}

			$text = $link->firstChild();
			if ( ! $text instanceof Text || null !== $text->next() ) {
				continue;
			}

			$url = $link->getUrl();
			if ( $text->getLiteral() !== $url || ! preg_match( '#^https?://[^\s<>"]+$#i', $url ) ) {
				continue;
			}

			$link->replaceWith( new Text( $url ) );
		}
	}
}
