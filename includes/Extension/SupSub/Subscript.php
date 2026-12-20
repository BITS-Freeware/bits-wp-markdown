<?php
/**
 * Subscript.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\SupSub;

use League\CommonMark\Node\Inline\AbstractInline;

/**
 * Subscript text (`x~z`).
 */
final class Subscript extends AbstractInline {

	/**
	 * Create a subscript.
	 *
	 * @param string $literal TeX source.
	 */
	public function __construct( private string $literal ) {
		parent::__construct();
	}

	/**
	 * The subscript text.
	 */
	public function getLiteral(): string {
		return $this->literal;
	}
}
