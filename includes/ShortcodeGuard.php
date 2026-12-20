<?php
/**
 * Keeps registered shortcodes intact through Markdown conversion.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

use League\CommonMark\Util\Xml;

/**
 * Keeps registered shortcodes intact through Markdown conversion.
 *
 * CommonMark escapes quotes in text, so `[gallery ids="1,2"]` would reach
 * do_shortcode() as `[gallery ids=&quot;1,2&quot;]` and lose its attributes.
 * Before parsing, each registered shortcode (with any enclosed content) is
 * swapped for a letters-only placeholder that Markdown leaves alone. After
 * rendering, the placeholder is replaced by the original shortcode, except in
 * code, where the shortcode is escaped and its bracket encoded so it displays
 * literally and WordPress does not run it.
 */
final class ShortcodeGuard {

	/**
	 * Guarded shortcode names.
	 *
	 * @var list<string>
	 */
	private array $tags;

	/**
	 * Placeholder prefix for the current document.
	 *
	 * @var string
	 */
	private string $prefix;

	/**
	 * Original shortcodes keyed by placeholder.
	 *
	 * @var array<string, string>
	 */
	private array $saved = array();

	/**
	 * Create a guard for the given shortcodes.
	 *
	 * @param list<string>|null $tags Shortcode names; defaults to every registered shortcode.
	 */
	public function __construct( ?array $tags = null ) {
		if ( null === $tags ) {
			$registered = $GLOBALS['shortcode_tags'] ?? array();
			$tags       = is_array( $registered ) ? array_map( 'strval', array_keys( $registered ) ) : array();
		}

		$this->tags   = array_values( array_filter( $tags, static fn ( string $tag ): bool => '' !== $tag ) );
		$this->prefix = '';
	}

	/**
	 * Replace shortcodes outside fenced code with placeholders.
	 *
	 * @param string $markdown Markdown source.
	 */
	public function protect( string $markdown ): string {
		$this->saved = array();
		$pattern     = $this->pattern();
		if ( null === $pattern ) {
			return $markdown;
		}

		// Letters only, so no Markdown, math, or autolink syntax can split or alter it,
		// and derived from the input, so the same source always renders the same HTML.
		$this->prefix = 'zbcmdsc' . strtr( substr( md5( $markdown ), 0, 10 ), '0123456789', 'ghijklmnop' );

		$out   = array();
		$chunk = array();
		$fence = '';
		foreach ( explode( "\n", $markdown ) as $line ) {
			if ( preg_match( '/^ {0,3}(`{3,}|~{3,})/', $line, $match ) ) {
				if ( '' === $fence ) {
					if ( array() !== $chunk ) {
						$out[] = $this->protect_chunk( implode( "\n", $chunk ), $pattern );
						$chunk = array();
					}
					$fence = $match[1][0];
					$out[] = $line;
					continue;
				}
				if ( $match[1][0] === $fence ) {
					$fence = '';
					$out[] = $line;
					continue;
				}
			}

			if ( '' !== $fence ) {
				$out[] = $line;
				continue;
			}

			$chunk[] = $line;
		}
		if ( array() !== $chunk ) {
			$out[] = $this->protect_chunk( implode( "\n", $chunk ), $pattern );
		}

		return implode( "\n", $out );
	}

	/**
	 * Put the original shortcodes back into rendered HTML.
	 *
	 * @param string $html HTML.
	 */
	public function restore( string $html ): string {
		if ( array() === $this->saved ) {
			return $this->encode_in_code( $html );
		}

		$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html;
		}

		$in_code = 0;
		$out     = '';
		foreach ( $parts as $part ) {
			if ( '' !== $part && '<' === $part[0] ) {
				if ( preg_match( '#^<code[\s>]#i', $part ) ) {
					++$in_code;
				} elseif ( preg_match( '#^</code\s*>#i', $part ) ) {
					$in_code = max( 0, $in_code - 1 );
				}
				// A shortcode cannot live inside an attribute (a heading id, a title).
				$out .= str_replace( array_keys( $this->saved ), '', $part );
				continue;
			}

			if ( $in_code > 0 ) {
				$escaped = array_map( static fn ( string $code ): string => Xml::escape( $code ), $this->saved );
				$out    .= strtr( $part, $escaped );
				continue;
			}

			$out .= strtr( $part, $this->saved );
		}

		return $this->encode_in_code( $out );
	}

	/**
	 * Encode the opening bracket of every shortcode shown in code so WordPress
	 * displays it instead of running it.
	 *
	 * @param string $html HTML.
	 */
	private function encode_in_code( string $html ): string {
		$pattern = $this->pattern();
		if ( null === $pattern || ! str_contains( $html, '<code' ) ) {
			return $html;
		}

		return (string) preg_replace_callback(
			'#(<code\b[^>]*>)(.*?)(</code>)#is',
			static function ( array $code ) use ( $pattern ): string {
				$inner = (string) preg_replace_callback(
					'/' . $pattern . '/',
					static fn ( array $match ): string => '&#91;' . substr( $match[0], 1 ),
					$code[2]
				);
				return $code[1] . $inner . $code[3];
			},
			$html
		);
	}

	/**
	 * Replace shortcodes in text outside fenced code.
	 *
	 * @param string $text Text.
	 * @param string $pattern Pattern.
	 */
	private function protect_chunk( string $text, string $pattern ): string {
		if ( '' === $text || ! str_contains( $text, '[' ) ) {
			return $text;
		}

		return (string) preg_replace_callback(
			'/' . $pattern . '/',
			function ( array $match ) use ( $text ): string {
				$found  = $match[0][0];
				$offset = (int) $match[0][1];
				$after  = substr( $text, $offset + strlen( $found ), 1 );

				// A name followed by a link destination, a reference, or a colon at
				// the start of a line is a Markdown link, not a shortcode.
				if ( '(' === $after || '[' === $after ) {
					return $found;
				}
				if ( ':' === $after && preg_match( '/(?:^|\n) {0,3}$/', substr( $text, 0, $offset ) ) ) {
					return $found;
				}

				$token                 = $this->prefix . 'x' . strtr( (string) count( $this->saved ), '0123456789', 'abcdefghij' ) . 'y';
				$this->saved[ $token ] = $found;
				return $token;
			},
			$text,
			-1,
			$count,
			PREG_OFFSET_CAPTURE
		);
	}

	/**
	 * WordPress's shortcode pattern for the guarded tags, or null.
	 */
	private function pattern(): ?string {
		if ( array() === $this->tags || ! function_exists( 'get_shortcode_regex' ) ) {
			return null;
		}

		return get_shortcode_regex( $this->tags );
	}
}
