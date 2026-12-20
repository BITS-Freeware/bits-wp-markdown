<?php
/**
 * PageBreakStartParser.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\PageBreak;

use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

/**
 * Starts a page break at a `+++` line.
 */
final class PageBreakStartParser implements BlockStartParserInterface {

	/**
	 * Start a page break at a `+++` line.
	 *
	 * @param Cursor                       $cursor Line cursor.
	 * @param MarkdownParserStateInterface $parser_state Block parsing state.
	 */
	public function tryStart( Cursor $cursor, MarkdownParserStateInterface $parser_state ): ?BlockStart {
		if ( $cursor->isIndented() ) {
			return BlockStart::none();
		}

		$paragraph = $parser_state->getParagraphContent();
		if ( is_string( $paragraph ) && trim( $paragraph ) !== '' ) {
			return BlockStart::none();
		}

		if ( $cursor->matchInPlace( '/\G[ \t]*\+\+\+[ \t]*$/' ) === null ) {
			return BlockStart::none();
		}

		$cursor->advanceToEnd();

		return BlockStart::of( new PageBreakParser() )->at( $cursor );
	}
}
