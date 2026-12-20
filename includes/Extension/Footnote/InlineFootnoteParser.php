<?php
/**
 * Inline footnotes in the iA Writer style: [^The footnote itself.].
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\Footnote;

use League\CommonMark\Extension\Footnote\Node\FootnoteRef;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Reference\Reference;
use League\Config\ConfigurationAwareInterface;
use League\Config\ConfigurationInterface;

/**
 * Inline footnotes in the iA Writer style: [^The footnote itself.]
 *
 * Named markers such as [^1] are left to the stock footnote parser.
 */
final class InlineFootnoteParser implements InlineParserInterface, ConfigurationAwareInterface {

	/**
	 * CommonMark configuration.
	 *
	 * @var ConfigurationInterface
	 */
	private ConfigurationInterface $config;

	/**
	 * Match `[^` followed by text with a space.
	 */
	public function getMatchDefinition(): InlineParserMatch {
		return InlineParserMatch::regex( '\[\^([^\]]+?)\]' );
	}

	/**
	 * Turn an inline footnote into a footnote reference and its note.
	 *
	 * @param InlineParserContext $inline_context Inline parsing state.
	 */
	public function parse( InlineParserContext $inline_context ): bool {
		[ $label ] = $inline_context->getSubMatches();

		if ( ! preg_match( '/\s/', $label ) ) {
			return false;
		}

		$inline_context->getCursor()->advanceBy( $inline_context->getFullMatchLength() );

		$slug      = strtolower( preg_replace( '/[^a-zA-Z0-9]+/', '-', $label ) ?? $label );
		$slug      = trim( $slug, '-' );
		$slug      = '' !== $slug ? substr( $slug, 0, 24 ) : 'note';
		$reference = new Reference(
			$slug,
			'#' . $this->config->get( 'footnote/footnote_id_prefix' ) . $slug,
			$label
		);

		$inline_context->getContainer()->appendChild( new FootnoteRef( $reference, $label ) );

		return true;
	}

	/**
	 * Receive the environment's configuration.
	 *
	 * @param ConfigurationInterface $configuration Environment configuration.
	 */
	public function setConfiguration( ConfigurationInterface $configuration ): void {
		$this->config = $configuration;
	}
}
