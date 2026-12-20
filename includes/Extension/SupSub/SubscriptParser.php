<?php
/**
 * SubscriptParser.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\SupSub;

use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * Parses subscripts.
 */
final class SubscriptParser implements InlineParserInterface {

	/**
	 * Match a tilde.
	 */
	public function getMatchDefinition(): InlineParserMatch {
		return InlineParserMatch::string( '~' )->caseSensitive();
	}

	/**
	 * Parse `x~z` as a subscript.
	 *
	 * @param InlineParserContext $inline_context Inline parsing state.
	 */
	public function parse( InlineParserContext $inline_context ): bool {
		$cursor = $inline_context->getCursor();

		if ( $cursor->peek() === '~' ) {
			return false;
		}

		$matched = $cursor->match( '/^~([A-Za-z0-9]+)(?:~|(?![A-Za-z0-9]))/' );
		if ( null === $matched ) {
			$matched = $cursor->match( '/^~([^~\n]+)~/' );
		}
		if ( null === $matched ) {
			return false;
		}

		$literal = substr( $matched, 1 );
		if ( str_ends_with( $literal, '~' ) ) {
			$literal = substr( $literal, 0, -1 );
		}

		$inline_context->getContainer()->appendChild( new Subscript( $literal ) );

		return true;
	}
}
