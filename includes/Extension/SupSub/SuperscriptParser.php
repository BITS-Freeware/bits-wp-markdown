<?php
/**
 * SuperscriptParser.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\SupSub;

use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * Parses superscripts.
 */
final class SuperscriptParser implements InlineParserInterface {

	/**
	 * Match a caret.
	 */
	public function getMatchDefinition(): InlineParserMatch {
		return InlineParserMatch::string( '^' )->caseSensitive();
	}

	/**
	 * Parse `x^2` and `y^(a+b)^` as superscripts.
	 *
	 * @param InlineParserContext $inline_context Inline parsing state.
	 */
	public function parse( InlineParserContext $inline_context ): bool {
		$cursor = $inline_context->getCursor();

		if ( $cursor->peek() === '[' ) {
			return false;
		}

		$matched = $cursor->match( '/^\^(?:([A-Za-z0-9]+(?!\^))|\(([^)]+)\)\^)/' );
		if ( null === $matched ) {
			return false;
		}

		if ( str_starts_with( $matched, '^(' ) && str_ends_with( $matched, ')^' ) ) {
			$literal = substr( $matched, 2, -2 );
		} else {
			$literal = substr( $matched, 1 );
		}

		$inline_context->getContainer()->appendChild( new Superscript( $literal ) );

		return true;
	}
}
