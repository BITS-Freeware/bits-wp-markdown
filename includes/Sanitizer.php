<?php
/**
 * HTML sanitization for posts (safe subset) and comments (strict).
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * HTML sanitization for posts (safe subset) and comments (strict).
 */
final class Sanitizer {

	/**
	 * Prefix of every id the parser generates in a comment (footnotes, citations).
	 */
	public const ID_PREFIX = 'bristlecone-markdown-';

	/**
	 * WordPress core's default comment tags ($allowedtags in kses.php).
	 */
	private const CORE_COMMENT_TAGS = array(
		'a'          => array(
			'href'  => true,
			'title' => true,
		),
		'abbr'       => array( 'title' => true ),
		'acronym'    => array( 'title' => true ),
		'b'          => array(),
		'blockquote' => array( 'cite' => true ),
		'cite'       => array(),
		'code'       => array(),
		'del'        => array( 'datetime' => true ),
		'em'         => array(),
		'i'          => array(),
		'q'          => array( 'cite' => true ),
		's'          => array(),
		'strike'     => array(),
		'strong'     => array(),
	);

	/**
	 * Sanitize post HTML with the Markdown allowlist.
	 *
	 * @param string $html HTML.
	 */
	public function sanitize_post( string $html ): string {
		if ( function_exists( 'wp_kses' ) ) {
			return wp_kses( $html, $this->expand_allowed_html( $this->base_post_allowed_html() ) );
		}

		return $html;
	}

	/**
	 * Sanitize comment HTML with the comment allowlist.
	 *
	 * @param string $html HTML.
	 */
	public function sanitize_comment( string $html ): string {
		if ( function_exists( 'wp_kses' ) ) {
			$html = wp_kses( $html, $this->comment_allowed_html() );
		} else {
			$html = strip_tags( $html, '<' . implode( '><', array_keys( $this->comment_allowed_html() ) ) . '>' );
		}

		return self::strip_foreign_ids( $html );
	}

	/**
	 * Drop every id that this plugin did not generate.
	 *
	 * Comment footnotes and citations need their prefixed ids. Any other id, such
	 * as id="respond" typed by a visitor, could take over a theme's anchor.
	 *
	 * @param string $html HTML.
	 */
	public static function strip_foreign_ids( string $html ): string {
		return (string) preg_replace_callback(
			'/<[a-z][a-z0-9]*\b[^>]*>/i',
			static function ( array $tag ): string {
				return (string) preg_replace_callback(
					'/\s+id\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i',
					static function ( array $attr ): string {
						$value = (string) ( $attr[1] ?? '' ) . (string) ( $attr[2] ?? '' ) . (string) ( $attr[3] ?? '' );
						return str_starts_with( $value, self::ID_PREFIX ) ? $attr[0] : '';
					},
					$tag[0]
				);
			},
			$html
		);
	}

	/**
	 * Expand an existing KSES allowlist with Markdown output tags.
	 *
	 * This must not call wp_kses_allowed_html(), which would recurse through Storage::allow_html().
	 *
	 * @param array $allowed Allowed tags and attributes.
	 * @return array<string, mixed>
	 */
	public function expand_allowed_html( array $allowed ): array {
		$extra_tags = array( 'mark', 'cite', 'colgroup', 'col', 'section', 'aside', 'figure', 'figcaption' );
		foreach ( $extra_tags as $tag ) {
			if ( ! isset( $allowed[ $tag ] ) ) {
				$allowed[ $tag ] = array();
			}
		}

		$global = array(
			'id'              => true,
			'class'           => true,
			'role'            => true,
			'aria-hidden'     => true,
			'aria-label'      => true,
			'aria-labelledby' => true,
			'data-*'          => true,
		);

		foreach ( array_keys( $allowed ) as $tag ) {
			$existing        = is_array( $allowed[ $tag ] ) ? $allowed[ $tag ] : array();
			$allowed[ $tag ] = array_merge( $global, $existing );
		}

		$allowed['a']['href']            = true;
		$allowed['a']['rel']             = true;
		$allowed['a']['target']          = true;
		$allowed['a']['title']           = true;
		$allowed['img']['src']           = true;
		$allowed['img']['alt']           = true;
		$allowed['img']['width']         = true;
		$allowed['img']['height']        = true;
		$allowed['th']['align']          = true;
		$allowed['td']['align']          = true;
		$allowed['th']['colspan']        = true;
		$allowed['td']['colspan']        = true;
		$allowed['hr']['class']          = true;
		$allowed['div']['data-display']  = true;
		$allowed['span']['data-display'] = true;

		return $allowed;
	}

	/**
	 * Core's post allowlist with the Markdown additions.
	 *
	 * @return array<string, mixed>
	 */
	public function post_allowed_html(): array {
		return $this->expand_allowed_html( $this->base_post_allowed_html() );
	}

	/**
	 * Core's post allowlist, read without this plugin's filter.
	 *
	 * @return array<string, mixed>
	 */
	private function base_post_allowed_html(): array {
		if ( ! function_exists( 'wp_kses_allowed_html' ) ) {
			return array();
		}

		// Avoid recursion when this runs inside the wp_kses_allowed_html filter.
		$storage = Storage::instance();
		remove_filter( 'wp_kses_allowed_html', array( $storage, 'allow_html' ), 10 );
		$allowed = wp_kses_allowed_html( 'post' );
		add_filter( 'wp_kses_allowed_html', array( $storage, 'allow_html' ), 10, 2 );

		return is_array( $allowed ) ? $allowed : array();
	}

	/**
	 * Comment allowlist: core's comment tags plus the tags Markdown produces.
	 *
	 * No class, role, or style attributes, and ids only where footnotes and
	 * citations need them (strip_foreign_ids() keeps only this plugin's ids).
	 *
	 * @param array|null $base Comment tags as filtered so far, or null for core's list.
	 * @return array<string, mixed>
	 */
	public function comment_allowed_html( ?array $base = null ): array {
		$allowed = $base ?? ( isset( $GLOBALS['allowedtags'] ) && is_array( $GLOBALS['allowedtags'] ) ? $GLOBALS['allowedtags'] : self::CORE_COMMENT_TAGS );

		$markdown = array(
			'p'      => array(),
			'br'     => array(),
			'pre'    => array(),
			'ul'     => array(),
			'ol'     => array( 'start' => true ),
			'li'     => array( 'id' => true ),
			'h1'     => array(),
			'h2'     => array(),
			'h3'     => array(),
			'h4'     => array(),
			'h5'     => array(),
			'h6'     => array(),
			'hr'     => array(),
			'mark'   => array(),
			'sup'    => array( 'id' => true ),
			'sub'    => array(),
			'dl'     => array(),
			'dt'     => array(),
			'dd'     => array(),
			'table'  => array(),
			'thead'  => array(),
			'tbody'  => array(),
			'tr'     => array(),
			'th'     => array(
				'align'   => true,
				'colspan' => true,
			),
			'td'     => array(
				'align'   => true,
				'colspan' => true,
			),
			'a'      => array(
				'href'  => true,
				'title' => true,
				'rel'   => true,
			),
			'cite'   => array(),
			'code'   => array(),
			'em'     => array(),
			'strong' => array(),
			'del'    => array( 'datetime' => true ),
		);

		foreach ( $markdown as $tag => $attributes ) {
			$existing        = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] ) ? $allowed[ $tag ] : array();
			$allowed[ $tag ] = array_merge( $existing, $attributes );
		}

		return $allowed;
	}
}
