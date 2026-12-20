<?php
/**
 * Read-only scan of Gutenberg markup for unregistered *markdown* block names.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Read-only scan of Gutenberg markup for unregistered *markdown* block names.
 *
 * Never rewrites content and never registers aliases. Tools review→convert is separate.
 */
final class MarkdownBlockScanner {

	/**
	 * Block names the scanner never reports.
	 *
	 * @return list<string>
	 */
	public static function exclude_defaults(): array {
		return array_merge(
			BlockAliasRegistry::own_block_names(),
			BlockAliasRegistry::names( BlockAliasRegistry::builtins() )
		);
	}

	/**
	 * Whether a block name contains "markdown".
	 *
	 * @param string $name Block name.
	 */
	public static function name_looks_like_markdown( string $name ): bool {
		return (bool) preg_match( '/markdown/i', $name );
	}

	/**
	 * Whether a block name only looks like a Markdown block, such as a comment block.
	 *
	 * @param string $name Block name.
	 */
	public static function is_false_friend( string $name ): bool {
		return (bool) preg_match( '/markdown[-_]?comment/i', $name );
	}

	/**
	 * The attribute most likely to hold the Markdown source.
	 *
	 * @param array $attribute_counts How often each attribute appears.
	 */
	public static function suggested_attribute( array $attribute_counts ): string {
		foreach ( BlockAliasRegistry::fallback_attributes() as $key ) {
			if ( ( $attribute_counts[ $key ] ?? 0 ) > 0 ) {
				return $key;
			}
		}

		if ( array() === $attribute_counts ) {
			return '';
		}

		arsort( $attribute_counts );
		$first = array_key_first( $attribute_counts );

		return is_string( $first ) ? $first : '';
	}

	/**
	 * Count Markdown-like blocks and their attributes in post content.
	 *
	 * @param string       $content Content.
	 * @param list<string> $exclude_names Block names to skip.
	 * @return array<string, array{count: int, posts: int, attributes: array<string, int>, false_friend: bool, suggested_attribute: string}>
	 */
	public static function summarize( string $content, array $exclude_names = array() ): array {
		$exclude = array();
		foreach ( $exclude_names as $name ) {
			$exclude[ strtolower( $name ) ] = true;
		}

		$out = array();
		foreach ( BlockMarkup::find_all_blocks( $content ) as $block ) {
			$name = $block['name'];
			if ( ! self::name_looks_like_markdown( $name ) ) {
				continue;
			}
			if ( isset( $exclude[ strtolower( $name ) ] ) ) {
				continue;
			}

			if ( ! isset( $out[ $name ] ) ) {
				$out[ $name ] = array(
					'count'               => 0,
					'posts'               => 1,
					'attributes'          => array(),
					'false_friend'        => self::is_false_friend( $name ),
					'suggested_attribute' => '',
				);
			}

			++$out[ $name ]['count'];
			foreach ( $block['attrs'] as $key => $value ) {
				if ( ! is_string( $key ) || '' === $key ) {
					continue;
				}
				$out[ $name ]['attributes'][ $key ] = ( $out[ $name ]['attributes'][ $key ] ?? 0 ) + 1;
			}
		}

		foreach ( $out as $name => $row ) {
			$out[ $name ]['suggested_attribute'] = self::suggested_attribute( $row['attributes'] );
		}

		return $out;
	}

	/**
	 * Merge two summarize() maps (used when scanning posts in batches).
	 *
	 * @param array $into Summaries so far.
	 * @param array $add Summaries to add.
	 * @param bool  $counts_as_post Whether the added summaries come from one more post.
	 * @return array<string, array{count: int, posts: int, attributes: array<string, int>, false_friend: bool, suggested_attribute: string}>
	 */
	public static function merge_summaries( array $into, array $add, bool $counts_as_post = true ): array {
		foreach ( $add as $name => $row ) {
			if ( ! isset( $into[ $name ] ) ) {
				$into[ $name ] = $row;
				if ( $counts_as_post && (int) $into[ $name ]['posts'] < 1 ) {
					$into[ $name ]['posts'] = 1;
				}
				continue;
			}

			$into[ $name ]['count'] += (int) $row['count'];
			if ( $counts_as_post ) {
				++$into[ $name ]['posts'];
			} else {
				$into[ $name ]['posts'] += (int) ( $row['posts'] ?? 0 );
			}
			foreach ( $row['attributes'] as $key => $count ) {
				$into[ $name ]['attributes'][ $key ] = ( $into[ $name ]['attributes'][ $key ] ?? 0 ) + (int) $count;
			}
			$into[ $name ]['false_friend']        = $into[ $name ]['false_friend'] || ! empty( $row['false_friend'] );
			$into[ $name ]['suggested_attribute'] = self::suggested_attribute( $into[ $name ]['attributes'] );
		}

		return $into;
	}

	/**
	 * Rebuild scan results that came back from the browser between batches.
	 *
	 * Only valid block names and attribute keys are kept, and every count is an
	 * integer, so a tampered form cannot carry markup or other data into the
	 * results page.
	 *
	 * @param mixed $decoded Decoded JSON from the scan form.
	 * @return array<string, array{count: int, posts: int, attributes: array<string, int>, false_friend: bool, suggested_attribute: string}>
	 */
	public static function sanitize_summaries( $decoded ): array {
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$out = array();
		foreach ( $decoded as $raw_name => $row ) {
			$name = BlockAliasRegistry::sanitize_block_name( (string) $raw_name );
			if ( null === $name || ! is_array( $row ) ) {
				continue;
			}

			$attributes = array();
			foreach ( is_array( $row['attributes'] ?? null ) ? $row['attributes'] : array() as $raw_key => $count ) {
				$key = BlockAliasRegistry::sanitize_attribute_key( (string) $raw_key );
				if ( null !== $key ) {
					$attributes[ $key ] = max( 0, (int) $count );
				}
			}

			$out[ $name ] = array(
				'count'               => max( 0, (int) ( $row['count'] ?? 0 ) ),
				'posts'               => max( 0, (int) ( $row['posts'] ?? 0 ) ),
				'attributes'          => $attributes,
				'false_friend'        => self::is_false_friend( $name ),
				'suggested_attribute' => self::suggested_attribute( $attributes ),
			);
		}

		return $out;
	}
}
