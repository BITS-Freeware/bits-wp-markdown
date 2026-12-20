<?php
/**
 * One Gutenberg block name that Bristlecone can alias or convert.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * One Gutenberg block name that Bristlecone can alias or convert.
 */
final class BlockAlias {

	public const ORIGIN_BUILTIN = 'builtin';
	public const ORIGIN_CUSTOM  = 'custom';

	/**
	 * Describe a block name that is adopted as a Markdown block.
	 *
	 * @param string      $name Block name.
	 * @param string|null $attribute Source attribute name, or null for the fallbacks.
	 * @param string      $origin Where the alias came from.
	 */
	public function __construct(
		public readonly string $name,
		public readonly ?string $attribute,
		public readonly string $origin = self::ORIGIN_CUSTOM,
	) {}

	/**
	 * The alias as one settings line, `namespace/block-name|attribute`.
	 */
	public function line(): string {
		return null !== $this->attribute && '' !== $this->attribute
			? $this->name . '|' . $this->attribute
			: $this->name;
	}
}
