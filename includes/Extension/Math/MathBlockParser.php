<?php
/**
 * MathBlockParser.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\Math;

use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

/**
 * Collects the lines of a display math block.
 */
final class MathBlockParser extends AbstractBlockContinueParser {

	/**
	 * The block being parsed.
	 *
	 * @var MathBlock
	 */
	private MathBlock $block;

	/**
	 * Collected TeX lines.
	 *
	 * @var list<string>
	 */
	private array $lines = array();

	/**
	 * Start a display math block.
	 *
	 * @param string $literal TeX source.
	 * @param bool   $closed Closed.
	 */
	public function __construct( string $literal, private bool $closed ) {
		$this->block = new MathBlock( $literal );
	}

	/**
	 * The block being parsed.
	 */
	public function getBlock(): MathBlock {
		return $this->block;
	}

	/**
	 * Continue until the closing `$$`.
	 *
	 * @param Cursor                       $cursor Line cursor.
	 * @param BlockContinueParserInterface $active_block_parser Parser of the block being continued.
	 */
	public function tryContinue( Cursor $cursor, BlockContinueParserInterface $active_block_parser ): ?BlockContinue {
		if ( $this->closed ) {
			return BlockContinue::none();
		}

		$line = ltrim( $cursor->getLine() );
		if ( preg_match( '/^\$\$\s*$/', $line ) ) {
			$cursor->advanceToEnd();
			return BlockContinue::finished();
		}

		return BlockContinue::at( $cursor );
	}

	/**
	 * Add a line of TeX.
	 *
	 * @param string $line One line.
	 */
	public function addLine( string $line ): void {
		if ( $this->closed ) {
			return;
		}
		$this->lines[] = $line;
	}

	/**
	 * Store the collected TeX on the block.
	 */
	public function closeBlock(): void {
		if ( '' === $this->block->getLiteral() && array() !== $this->lines ) {
			$this->block->setLiteral( implode( "\n", $this->lines ) );
		}
	}
}
