<?php
/**
 * Inline math in the iA Writer style: $tex$ with no interior edge spaces.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\Math;

use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * Inline math in the iA Writer style: $tex$ with no interior edge spaces.
 *
 * As in Pandoc, the closing `$` must not be followed by a digit, so prices
 * such as `$5-$10` and `$5/$10` stay text.
 */
final class MathInlineParser implements InlineParserInterface {

	/**
	 * Match a dollar sign.
	 */
	public function getMatchDefinition(): InlineParserMatch {
		return InlineParserMatch::string( '$' )->caseSensitive();
	}

	/**
	 * Parse `$tex$` as inline math, leaving prices as text.
	 *
	 * @param InlineParserContext $inline_context Inline parsing state.
	 */
	public function parse( InlineParserContext $inline_context ): bool {
		$cursor = $inline_context->getCursor();

		if ( $cursor->peek() === '$' ) {
			return false;
		}

		$previous = $cursor->peek( -1 );
		if ( null !== $previous && preg_match( '/[\p{L}\p{N}]/u', $previous ) ) {
			return false;
		}

		$state   = $cursor->saveState();
		$matched = $cursor->match( '/^\$([^$\s](?:[^$\n]*[^$\s])?)\$(?!\d)/' );
		if ( null === $matched ) {
			return false;
		}

		$tex = substr( $matched, 1, -1 );
		if ( preg_match( '/^[\d.,]+$/', $tex ) ) {
			$cursor->restoreState( $state );
			return false;
		}

		$inline_context->getContainer()->appendChild( new MathInline( $tex ) );

		return true;
	}
}
