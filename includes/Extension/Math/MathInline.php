<?php
/**
 * MathInline.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\Math;

use League\CommonMark\Node\Inline\AbstractInline;

/**
 * Inline math: TeX between single dollar signs.
 */
final class MathInline extends AbstractInline {

	/**
	 * Create inline math.
	 *
	 * @param string $literal TeX source.
	 */
	public function __construct( private string $literal ) {
		parent::__construct();
	}

	/**
	 * The TeX source.
	 */
	public function getLiteral(): string {
		return $this->literal;
	}
}
