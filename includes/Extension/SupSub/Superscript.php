<?php
/**
 * Superscript.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\SupSub;

use League\CommonMark\Node\Inline\AbstractInline;

/**
 * Superscript text (`x^2`).
 */
final class Superscript extends AbstractInline {

	/**
	 * Create a superscript.
	 *
	 * @param string $literal TeX source.
	 */
	public function __construct( private string $literal ) {
		parent::__construct();
	}

	/**
	 * The superscript text.
	 */
	public function getLiteral(): string {
		return $this->literal;
	}
}
