<?php
/**
 * WriterCommentParser.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\WriterComment;

use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

/**
 * Parses an unpublished comment line.
 */
final class WriterCommentParser extends AbstractBlockContinueParser {

	/**
	 * The block being parsed.
	 *
	 * @var WriterComment
	 */
	private WriterComment $block;

	/**
	 * Start an unpublished comment block.
	 */
	public function __construct() {
		$this->block = new WriterComment();
	}

	/**
	 * The block being parsed.
	 */
	public function getBlock(): WriterComment {
		return $this->block;
	}

	/**
	 * An unpublished comment is one line.
	 *
	 * @param Cursor                       $cursor Line cursor.
	 * @param BlockContinueParserInterface $active_block_parser Parser of the block being continued.
	 */
	public function tryContinue( Cursor $cursor, BlockContinueParserInterface $active_block_parser ): ?BlockContinue {
		return BlockContinue::none();
	}
}
