<?php
/**
 * MathBlock.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\Math;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * Display math: TeX between `$$` lines.
 */
final class MathBlock extends AbstractBlock {

	/**
	 * Create a display math block.
	 *
	 * @param string $literal TeX source.
	 */
	public function __construct( private string $literal = '' ) {
		parent::__construct();
	}

	/**
	 * The TeX source.
	 */
	public function getLiteral(): string {
		return $this->literal;
	}

	/**
	 * Set the TeX source.
	 *
	 * @param string $literal TeX source.
	 */
	public function setLiteral( string $literal ): void {
		$this->literal = $literal;
	}
}
