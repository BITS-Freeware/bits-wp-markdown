<?php
/**
 * Apply YAML front matter to WordPress post fields.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Apply YAML front matter to WordPress post fields.
 */
final class FrontMatterMapper {

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Shared instance.
	 */
	public static function instance(): self {
		return self::$instance ??= new self();
	}

	/**
	 * Apply front matter to the post's title, excerpt, slug, tags, and categories.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $front_matter Parsed front matter.
	 */
	public function apply( int $post_id, array $front_matter ): void {
		if ( $post_id <= 0 || array() === $front_matter ) {
			return;
		}

		$map = array();
		foreach ( $front_matter as $key => $value ) {
			$map[ strtolower( (string) $key ) ] = $value;
		}

		$update = array( 'ID' => $post_id );
		$post   = get_post( $post_id );

		// The front matter applied by the previous save, if any.
		$previous = get_post_meta( $post_id, Storage::META_FRONT_MATTER, true );
		$previous = is_array( $previous ) ? array_change_key_case( $previous, CASE_LOWER ) : array();

		// Front matter is author-controlled and is applied as whoever saves the post,
		// which may be an editor with unfiltered_html. Keep title and excerpt plain text.
		if ( ! empty( $map['title'] ) && is_scalar( $map['title'] ) ) {
			$title             = sanitize_text_field( (string) $map['title'] );
			$auto_draft_titles = array( '', 'Auto Draft' );
			$auto_draft_status = get_post_status_object( 'auto-draft' );
			if ( $auto_draft_status && is_string( $auto_draft_status->label ) && '' !== $auto_draft_status->label ) {
				$auto_draft_titles[] = $auto_draft_status->label;
			}
			if ( $post && in_array( $post->post_title, $auto_draft_titles, true ) ) {
				$update['post_title'] = $title;
			}
		}

		if ( ! empty( $map['excerpt'] ) && is_scalar( $map['excerpt'] ) && $post && '' === $post->post_excerpt ) {
			$update['post_excerpt'] = sanitize_textarea_field( (string) $map['excerpt'] );
		} elseif ( ! empty( $map['description'] ) && is_scalar( $map['description'] ) && $post && '' === $post->post_excerpt ) {
			$update['post_excerpt'] = sanitize_textarea_field( (string) $map['description'] );
		}

		// A slug is applied when the front matter's slug changes, so a slug the
		// author later edits in WordPress is not reset by every save.
		if ( ! empty( $map['slug'] ) && is_scalar( $map['slug'] ) ) {
			$slug          = sanitize_title( (string) $map['slug'] );
			$previous_slug = isset( $previous['slug'] ) && is_scalar( $previous['slug'] ) ? sanitize_title( (string) $previous['slug'] ) : '';
			if ( '' !== $slug && $slug !== $previous_slug && ( ! $post || $post->post_name !== $slug ) ) {
				$update['post_name'] = $slug;
			}
		} elseif ( ! empty( $update['post_title'] ) && $post && in_array( $post->post_name, array( '', 'auto-draft' ), true ) ) {
			$update['post_name'] = sanitize_title( $update['post_title'] );
		}

		if ( count( $update ) > 1 ) {
			remove_filter( 'wp_insert_post_data', array( Storage::instance(), 'filter_insert_post_data' ), 10 );
			wp_update_post( wp_slash( $update ) );
			add_filter( 'wp_insert_post_data', array( Storage::instance(), 'filter_insert_post_data' ), 10, 2 );
		}

		// Terms follow the same capabilities as the editor's Tags and Categories
		// boxes: assigning needs assign_terms, and a new category needs edit_terms.
		$tags = $map['tags'] ?? $map['tag'] ?? null;
		if ( null !== $tags && $this->user_can( 'post_tag', 'assign_terms' ) ) {
			wp_set_post_tags( $post_id, $this->to_list( $tags ), false );
		}

		$categories = $map['categories'] ?? $map['category'] ?? null;
		if ( null !== $categories && $this->user_can( 'category', 'assign_terms' ) ) {
			$can_create = $this->user_can( 'category', 'edit_terms' );
			$ids        = array();
			foreach ( $this->to_list( $categories ) as $name ) {
				$term = get_term_by( 'name', $name, 'category' );
				if ( $term ) {
					$ids[] = (int) $term->term_id;
				} elseif ( $can_create ) {
					$created = wp_insert_term( $name, 'category' );
					if ( ! is_wp_error( $created ) ) {
						$ids[] = (int) $created['term_id'];
					}
				}
			}
			if ( array() !== $ids ) {
				wp_set_post_categories( $post_id, $ids, false );
			}
		}
	}

	/**
	 * Whether the current user holds one of a taxonomy's capabilities.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param string $capability A key of the taxonomy's cap object, such as assign_terms.
	 */
	private function user_can( string $taxonomy, string $capability ): bool {
		$object = get_taxonomy( $taxonomy );
		if ( ! is_object( $object ) || ! isset( $object->cap->{$capability} ) ) {
			return false;
		}

		return current_user_can( (string) $object->cap->{$capability} );
	}

	/**
	 * A front matter value as a list of names.
	 *
	 * @param mixed $value Submitted value.
	 * @return list<string>
	 */
	private function to_list( $value ): array {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) && '' !== (string) $item ) {
					$out[] = (string) $item;
				}
			}
			return $out;
		}

		if ( is_string( $value ) && '' !== $value ) {
			return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
		}

		return array();
	}
}
