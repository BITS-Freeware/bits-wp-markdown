<?php
/**
 * Result of converting Markdown to HTML.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Result of converting Markdown to HTML.
 */
final class ConversionResult {

	/**
	 * Hold the HTML and what the parser found while converting.
	 *
	 * @param string $html HTML.
	 * @param array  $front_matter Parsed front matter.
	 * @param bool   $has_math Has math.
	 * @param bool   $has_code Has code.
	 */
	public function __construct(
		public readonly string $html,
		public readonly array $front_matter = array(),
		public readonly bool $has_math = false,
		public readonly bool $has_code = false,
	) {}
}
