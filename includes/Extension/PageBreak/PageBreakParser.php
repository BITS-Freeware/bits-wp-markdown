<?php
/**
 * PageBreakParser.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\PageBreak;

use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

/**
 * Parses a page break line.
 */
final class PageBreakParser extends AbstractBlockContinueParser {

	/**
	 * The block being parsed.
	 *
	 * @var PageBreak
	 */
	private PageBreak $block;

	/**
	 * Start a page break block.
	 */
	public function __construct() {
		$this->block = new PageBreak();
	}

	/**
	 * The block being parsed.
	 */
	public function getBlock(): PageBreak {
		return $this->block;
	}

	/**
	 * A page break is one line.
	 *
	 * @param Cursor                       $cursor Line cursor.
	 * @param BlockContinueParserInterface $active_block_parser Parser of the block being continued.
	 */
	public function tryContinue( Cursor $cursor, BlockContinueParserInterface $active_block_parser ): ?BlockContinue {
		return BlockContinue::none();
	}
}
