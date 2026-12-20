<?php
/**
 * Normalizes iA Writer-oriented Markdown before CommonMark parsing.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Normalizes iA Writer-oriented Markdown before CommonMark parsing.
 */
final class Preprocessor {

	/**
	 * Ids that themes and WordPress use for their own anchors and landmarks.
	 *
	 * A heading such as "Comments" would otherwise get id="comments" and take
	 * over the theme's "jump to comments" link, so these get a numeric suffix.
	 * An explicit `{#id}` is kept as written.
	 */
	public const RESERVED_IDS = array(
		'comments',
		'comment',
		'respond',
		'reply-title',
		'commentform',
		'cancel-comment-reply-link',
		'content',
		'main',
		'primary',
		'secondary',
		'page',
		'masthead',
		'colophon',
		'header',
		'footer',
		'sidebar',
		'site-navigation',
		'site-header',
		'site-footer',
		'search',
		'searchform',
		'top',
		'more',
		'wpadminbar',
	);

	/**
	 * Prepare iA Writer citations and heading references for CommonMark.
	 *
	 * @param string $markdown Markdown source.
	 * @param array  $options Options.
	 * @return array{markdown: string, citations: array<string, string>}
	 */
	public function process( string $markdown, array $options = array() ): array {
		$citations = array();
		$lines     = $this->split_lines( $markdown );
		$in_fence  = false;
		$fence     = '';
		$kept      = array();

		foreach ( $lines as $line ) {
			if ( $this->toggle_fence( $line, $in_fence, $fence ) ) {
				$kept[] = $line;
				continue;
			}

			if ( $in_fence ) {
				$kept[] = $line;
				continue;
			}

			if ( preg_match( '/^\[#([^\]]+)\]:\s*(.*)$/', $line, $match ) ) {
				$citations[ trim( $match[1] ) ] = $match[2];
				continue;
			}

			$kept[] = $line;
		}

		$body = implode( "\n", $kept );
		$body = $this->rewrite_citations( $body, $citations );
		if ( $options['heading_ids'] ?? true ) {
			$body = $this->inject_heading_references( $body );
		}

		if ( array() !== $citations ) {
			$body .= "\n\n" . $this->bibliography_html( $citations, (string) ( $options['references_title'] ?? 'References' ) );
		}

		return array(
			'markdown'  => $body,
			'citations' => $citations,
		);
	}

	/**
	 * Turn citation references into links to the bibliography.
	 *
	 * @param string $markdown Markdown source.
	 * @param array  $citations Citation keys and their text.
	 */
	private function rewrite_citations( string $markdown, array $citations ): string {
		if ( array() === $citations ) {
			return $markdown;
		}

		return $this->map_outside_fences(
			$markdown,
			static function ( string $chunk ) use ( $citations ): string {
				return (string) preg_replace_callback(
					'/\[([^\]]*)\]\[#([^\]]+)\]/',
					static function ( array $match ) use ( $citations ): string {
						$key = $match[2];
						if ( ! array_key_exists( $key, $citations ) ) {
							return $match[0];
						}
						$locator = trim( $match[1] );
						$id      = self::citation_id( $key );
						$label   = '' !== $locator ? $locator : $key;
						return '<cite class="bristlecone-markdown-citation"><a href="#' . $id . '">' . self::escape_html( $label ) . '</a></cite>';
					},
					$chunk
				);
			}
		);
	}

	/**
	 * Give every heading an id and make `[Heading][]` references resolve.
	 *
	 * @param string $markdown Markdown source.
	 */
	private function inject_heading_references( string $markdown ): string {
		$lines    = $this->split_lines( $markdown );
		$in_fence = false;
		$fence    = '';
		$used     = array_fill_keys( self::RESERVED_IDS, 1 );
		$refs     = array();
		$out      = array();

		foreach ( $lines as $line ) {
			if ( $this->toggle_fence( $line, $in_fence, $fence ) ) {
				$out[] = $line;
				continue;
			}

			if ( ! $in_fence && preg_match( '/^(#{1,6})\s+(.+?)\s*$/', $line, $match ) ) {
				$hashes = $match[1];
				$rest   = rtrim( $match[2], " \t" );
				$label  = null;
				$attr   = '';

				if ( preg_match( '/^(.*)\s+\{([^}]*)\}\s*$/', $rest, $attr_match ) ) {
					$rest = rtrim( $attr_match[1], " \t" );
					$attr = '{' . $attr_match[2] . '}';
				}

				if ( preg_match( '/^(.*)\s+\[([^\]]+)\]\s*$/', $rest, $label_match ) ) {
					$rest  = rtrim( $label_match[1], " \t" );
					$label = $label_match[2];
				}

				// CommonMark only treats trailing hashes as a closing sequence when
				// they are preceded by whitespace, or when the content is only hashes.
				if ( preg_match( '/^(.*?)\s+#+$/', $rest, $close ) ) {
					$rest = rtrim( $close[1], " \t" );
				} elseif ( preg_match( '/^#+$/', $rest ) ) {
					$rest = '';
				}

				$explicit_id = null;
				if ( '' !== $attr && preg_match( '/#([^\s}.]+)/', $attr, $id_match ) ) {
					$explicit_id = $id_match[1];
				}

				$slug = is_string( $explicit_id ) ? $explicit_id : $this->unique_slug( $rest, $used );
				if ( is_string( $explicit_id ) ) {
					$used[ $explicit_id ] = 1;
				}
				if ( '' === $attr ) {
					$attr = '{#' . $slug . '}';
				}

				$line = $hashes . ' ' . $rest . ' ' . $attr;
				if ( '' !== $rest ) {
					$refs[ $rest ] = $slug;
				}
				if ( is_string( $label ) && '' !== $label ) {
					$refs[ $label ] = $slug;
				}
			}

			$out[] = $line;
		}

		$body = implode( "\n", $out );
		if ( array() === $refs ) {
			return $body;
		}

		$existing = array();
		if ( preg_match_all( '/^\[([^\]]+)\]:/m', $body, $found ) ) {
			foreach ( $found[1] as $label ) {
				$existing[ mb_strtolower( $label, 'UTF-8' ) ] = true;
			}
		}

		$appendix = array();
		foreach ( $refs as $label => $slug ) {
			$key = mb_strtolower( $label, 'UTF-8' );
			if ( isset( $existing[ $key ] ) ) {
				continue;
			}
			$appendix[]       = '[' . $label . ']: #' . $slug;
			$existing[ $key ] = true;
		}

		if ( array() === $appendix ) {
			return $body;
		}

		return $body . "\n\n" . implode( "\n", $appendix ) . "\n";
	}

	/**
	 * The bibliography for a document's citations.
	 *
	 * @param array  $citations Citation keys and their text.
	 * @param string $title Heading text.
	 */
	private function bibliography_html( array $citations, string $title ): string {
		$items = array();
		foreach ( $citations as $key => $text ) {
			$id      = self::citation_id( $key );
			$encoded = self::escape_html( $text );
			// The empty span keeps links to the 1.6.0 and earlier id working.
			$items[] = '<li id="' . $id . '"><span id="' . self::legacy_citation_id( $key ) . '"></span>' . $encoded . '</li>';
		}

		return '<div class="bristlecone-markdown-bibliography" role="doc-bibliography"><h2 class="bristlecone-markdown-bibliography-title">' . self::escape_html( $title ) . '</h2><ol>' . implode( '', $items ) . '</ol></div>';
	}

	/**
	 * Apply a callback to the text outside fenced code.
	 *
	 * @param string   $markdown Markdown source.
	 * @param callable $callback Callback for text outside fences.
	 */
	private function map_outside_fences( string $markdown, callable $callback ): string {
		$parts  = preg_split( '/(^ {0,3}(?:`{3,}|~{3,}).*$)/m', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out    = '';
		$inside = false;
		if ( ! is_array( $parts ) ) {
			return $callback( $markdown );
		}
		foreach ( $parts as $part ) {
			if ( preg_match( '/^ {0,3}(?:`{3,}|~{3,})/', $part ) ) {
				$inside = ! $inside;
				$out   .= $part;
				continue;
			}
			$out .= $inside ? $part : $callback( $part );
		}
		return $out;
	}

	/**
	 * Split on CommonMark line endings only (CR, LF, CRLF).
	 *
	 * PCRE `\R` also matches NEL (U+0085) as a raw 0x85 byte when the
	 * pattern is not UTF-8 mode, which splits characters such as "Å" (C3 85)
	 * and Greek "υ" (CF 85).
	 *
	 * @param string $markdown Markdown source.
	 * @return list<string>
	 */
	private function split_lines( string $markdown ): array {
		$markdown = str_replace( array( "\r\n", "\r" ), "\n", $markdown );
		return explode( "\n", $markdown );
	}

	/**
	 * Track whether a line opens or closes fenced code.
	 *
	 * @param string $line One line.
	 * @param bool   $in_fence Whether the current line is inside fenced code.
	 * @param string $fence The open fence's character.
	 */
	private function toggle_fence( string $line, bool &$in_fence, string &$fence ): bool {
		if ( preg_match( '/^ {0,3}(`{3,}|~{3,})/', $line, $match ) ) {
			$marker = $match[1];
			if ( ! $in_fence ) {
				$in_fence = true;
				$fence    = $marker[0];
				return true;
			}
			if ( isset( $marker[0] ) && $marker[0] === $fence ) {
				$in_fence = false;
				$fence    = '';
				return true;
			}
		}
		return false;
	}

	/**
	 * A heading id not used earlier in the document and not reserved.
	 *
	 * @param string $text Text.
	 * @param array  $used Ids already used.
	 */
	private function unique_slug( string $text, array &$used ): string {
		$slug = $this->slug( $text );
		if ( '' === $slug ) {
			$slug = 'section';
		}
		if ( ! isset( $used[ $slug ] ) ) {
			$used[ $slug ] = 1;
			return $slug;
		}
		$suffix = $used[ $slug ];
		while ( isset( $used[ $slug . '-' . $suffix ] ) ) {
			++$suffix;
		}
		$used[ $slug ]                 = $suffix + 1;
		$used[ $slug . '-' . $suffix ] = 1;
		return $slug . '-' . $suffix;
	}

	/**
	 * A heading's id from its text.
	 *
	 * @param string $text Text.
	 */
	public function slug( string $text ): string {
		$slug = mb_strtolower( trim( $text ), 'UTF-8' );
		$slug = preg_replace( '/\s+/u', '-', $slug ) ?? $slug;
		$slug = preg_replace( '/[^\p{L}\p{Nd}\p{Nl}\p{M}-]+/u', '', $slug ) ?? $slug;
		return mb_substr( $slug, 0, 80, 'UTF-8' );
	}

	/**
	 * The anchor id of a citation.
	 *
	 * @param string $key Key.
	 */
	public static function citation_id( string $key ): string {
		return 'bristlecone-markdown-ref-' . self::citation_slug( $key );
	}

	/**
	 * The id citations had through 1.6.0.
	 *
	 * @param string $key Key.
	 */
	public static function legacy_citation_id( string $key ): string {
		return 'bits-ref-' . self::citation_slug( $key );
	}

	/**
	 * A citation key as an id fragment.
	 *
	 * @param string $key Key.
	 */
	private static function citation_slug( string $key ): string {
		$slug = strtolower( preg_replace( '/[^a-zA-Z0-9]+/', '-', $key ) ?? $key );
		return trim( $slug, '-' );
	}

	/**
	 * Escape text for HTML.
	 *
	 * @param string $text Text.
	 */
	public static function escape_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}
