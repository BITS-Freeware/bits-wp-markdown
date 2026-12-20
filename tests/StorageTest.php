<?php

declare(strict_types=1);

namespace Bristlecone\Markdown {

	/**
	 * @param mixed $post_id
	 * @param mixed $key
	 * @param mixed $single
	 * @return mixed
	 */
	function get_post_meta( $post_id, $key = '', $single = false ) {
		$value = \Bristlecone\Markdown\Tests\StorageWpState::$meta[ (int) $post_id ][ (string) $key ] ?? '';
		return $single ? $value : array( $value );
	}

	/**
	 * @param mixed $post
	 * @return object|null
	 */
	function get_post( $post = null ) {
		return \Bristlecone\Markdown\Tests\StorageWpState::$posts[ (int) $post ] ?? null;
	}

	/**
	 * @param mixed $post_id
	 * @param mixed $key
	 * @param mixed $value
	 */
	function update_post_meta( $post_id, $key, $value ): bool {
		\Bristlecone\Markdown\Tests\StorageWpState::$meta[ (int) $post_id ][ (string) $key ] = $value;
		return true;
	}

	/**
	 * Records what WordPress would receive; wp_update_post() expects slashed data.
	 *
	 * @param array<string, mixed> $postarr
	 */
	function wp_update_post( $postarr = array() ): int {
		\Bristlecone\Markdown\Tests\StorageWpState::$updates[] = $postarr;
		return (int) ( $postarr['ID'] ?? 0 );
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	function wp_slash( $value ) {
		return is_array( $value ) ? array_map( __NAMESPACE__ . '\\wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return is_array( $value ) ? array_map( __NAMESPACE__ . '\\wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
	}

	function add_filter( ...$args ): bool {
		return true;
	}

	function remove_filter( ...$args ): bool {
		return true;
	}

	/**
	 * @param mixed $name
	 */
	function get_post_status_object( $name ): ?object {
		return null;
	}

	/**
	 * @param mixed $title
	 */
	function sanitize_title( $title ): string {
		return strtolower( trim( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', (string) $title ), '-' ) );
	}

	/**
	 * Approximates core: strips all tags and collapses whitespace.
	 *
	 * @param mixed $str
	 */
	function sanitize_text_field( $str ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $str ) ) );
	}

	/**
	 * Approximates core: strips all tags and keeps line breaks.
	 *
	 * @param mixed $str
	 */
	function sanitize_textarea_field( $str ): string {
		return trim( strip_tags( (string) $str ) );
	}

	/**
	 * @param mixed $name
	 * @param mixed $default_value
	 * @return mixed
	 */
	function get_option( $name, $default_value = false ) {
		return $default_value;
	}

	/**
	 * @param mixed $args
	 * @param mixed $defaults
	 * @return array<string, mixed>
	 */
	function wp_parse_args( $args, $defaults = array() ): array {
		return array_merge( (array) $defaults, is_array( $args ) ? $args : array() );
	}

	/**
	 * @param mixed $post
	 */
	function has_blocks( $post = null ): bool {
		return is_string( $post ) && str_contains( $post, '<!-- wp:' );
	}

	/**
	 * Core's category and tag capabilities.
	 *
	 * @param mixed $taxonomy
	 */
	function get_taxonomy( $taxonomy ): ?object {
		$caps = array(
			'category' => array(
				'assign_terms' => 'edit_posts',
				'edit_terms'   => 'manage_categories',
			),
			'post_tag' => array(
				'assign_terms' => 'edit_posts',
				'edit_terms'   => 'manage_categories',
			),
		);
		return isset( $caps[ $taxonomy ] ) ? (object) array( 'cap' => (object) $caps[ $taxonomy ] ) : null;
	}

	/**
	 * @param mixed $capability
	 */
	function current_user_can( $capability ): bool {
		return in_array( $capability, \Bristlecone\Markdown\Tests\StorageWpState::$caps, true );
	}

	/**
	 * @param mixed $post_id
	 * @param mixed $tags
	 */
	function wp_set_post_tags( $post_id, $tags = '', $append = false ): array {
		\Bristlecone\Markdown\Tests\StorageWpState::$tags[ (int) $post_id ] = $tags;
		return array();
	}

	/**
	 * @param mixed $field
	 * @param mixed $value
	 * @param mixed $taxonomy
	 */
	function get_term_by( $field, $value, $taxonomy = '' ): ?object {
		$id = \Bristlecone\Markdown\Tests\StorageWpState::$terms[ (string) $value ] ?? null;
		return null === $id ? null : (object) array( 'term_id' => $id );
	}

	/**
	 * @param mixed $term
	 * @param mixed $taxonomy
	 * @return array{term_id: int}
	 */
	function wp_insert_term( $term, $taxonomy ): array {
		$id = 100 + count( \Bristlecone\Markdown\Tests\StorageWpState::$terms );
		\Bristlecone\Markdown\Tests\StorageWpState::$terms[ (string) $term ]   = $id;
		\Bristlecone\Markdown\Tests\StorageWpState::$created_terms[]           = (string) $term;
		return array( 'term_id' => $id );
	}

	/**
	 * @param mixed $post_id
	 * @param mixed $ids
	 */
	function wp_set_post_categories( $post_id, $ids = array(), $append = false ): bool {
		\Bristlecone\Markdown\Tests\StorageWpState::$categories[ (int) $post_id ] = $ids;
		return true;
	}

	/**
	 * @param mixed $thing
	 */
	function is_wp_error( $thing ): bool {
		return false;
	}
}

namespace Bristlecone\Markdown\Tests {

	use Bristlecone\Markdown\FrontMatterMapper;
	use Bristlecone\Markdown\Storage;
	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;

	final class StorageWpState {
		/** @var array<int, array<string, mixed>> */
		public static array $meta = array();

		/** @var array<int, object> */
		public static array $posts = array();

		/** @var list<array<string, mixed>> */
		public static array $updates = array();

		/** @var list<string> */
		public static array $caps = array();

		/** @var array<string, int> */
		public static array $terms = array();

		/** @var list<string> */
		public static array $created_terms = array();

		/** @var array<int, mixed> */
		public static array $tags = array();

		/** @var array<int, mixed> */
		public static array $categories = array();
	}

	final class StorageTest extends TestCase {

		protected function setUp(): void {
			StorageWpState::$meta          = array();
			StorageWpState::$posts         = array();
			StorageWpState::$updates       = array();
			StorageWpState::$caps          = array();
			StorageWpState::$terms         = array();
			StorageWpState::$created_terms = array();
			StorageWpState::$tags          = array();
			StorageWpState::$categories    = array();
		}

		public function test_markdown_flag_keys_include_jetpack_and_native(): void {
			$keys = Storage::markdown_flag_keys();

			$this->assertContains( Storage::META_KEY, $keys );
			$this->assertContains( Storage::META_LEGACY_KEY, $keys );
			$this->assertContains( Storage::META_WPCOM_IS_MARKDOWN_KEY, $keys );
			$this->assertContains( Storage::META_WPCOM_KEY, $keys );
			$this->assertSame( '_wpcom_is_markdown', Storage::META_WPCOM_IS_MARKDOWN_KEY );
			$this->assertSame( '_wpcom_markdown', Storage::META_WPCOM_KEY );
		}

		/**
		 * @return \Generator<string, array{string, mixed}>
		 */
		public static function markdown_flag_provider(): \Generator {
			yield 'native bristlecone flag' => array( Storage::META_KEY, '1' );
			yield 'legacy bits flag' => array( Storage::META_LEGACY_KEY, '1' );
			yield 'jetpack _wpcom_is_markdown alone' => array( Storage::META_WPCOM_IS_MARKDOWN_KEY, '1' );
			yield 'jetpack _wpcom_markdown alone' => array( Storage::META_WPCOM_KEY, '1' );
			yield 'jetpack _wpcom_is_markdown integer' => array( Storage::META_WPCOM_IS_MARKDOWN_KEY, 1 );
		}

		#[DataProvider( 'markdown_flag_provider' )]
		public function test_is_markdown_post_true_for_each_flag_alone( string $key, mixed $value ): void {
			$post_id = 13;
			StorageWpState::$meta[ $post_id ] = array( $key => $value );

			$this->assertTrue( Storage::instance()->is_markdown_post( $post_id ) );
		}

		public function test_is_markdown_post_false_without_flags(): void {
			StorageWpState::$meta[ 13 ] = array();

			$this->assertFalse( Storage::instance()->is_markdown_post( 13 ) );
			$this->assertFalse( Storage::instance()->is_markdown_post( 0 ) );
			$this->assertFalse( Storage::instance()->is_markdown_post( -1 ) );
		}

		public function test_is_markdown_post_false_for_empty_jetpack_flags(): void {
			StorageWpState::$meta[ 13 ] = array(
				Storage::META_WPCOM_IS_MARKDOWN_KEY => '',
				Storage::META_WPCOM_KEY             => '',
			);

			$this->assertFalse( Storage::instance()->is_markdown_post( 13 ) );
		}

		public function test_edit_filter_returns_markdown_for_wpcom_is_markdown_only(): void {
			$post_id = 42;
			$html    = '<p>Hello</p>';
			$source  = "# Hello\n";

			StorageWpState::$meta[ $post_id ]  = array( Storage::META_WPCOM_IS_MARKDOWN_KEY => '1' );
			StorageWpState::$posts[ $post_id ] = (object) array(
				'ID'                    => $post_id,
				'post_content'          => $html,
				'post_content_filtered' => $source,
			);

			$this->assertSame(
				$source,
				Storage::instance()->filter_edit_post_content( $html, $post_id )
			);
		}

		public function test_edit_filter_returns_markdown_for_wpcom_markdown_only(): void {
			$post_id = 43;
			$html    = '<p>Legacy</p>';
			$source  = 'Legacy source';

			StorageWpState::$meta[ $post_id ]  = array( Storage::META_WPCOM_KEY => '1' );
			StorageWpState::$posts[ $post_id ] = (object) array(
				'ID'                    => $post_id,
				'post_content'          => $html,
				'post_content_filtered' => $source,
			);

			$this->assertSame(
				$source,
				Storage::instance()->filter_edit_post_content( $html, $post_id )
			);
		}

		public function test_edit_filter_leaves_html_when_not_markdown(): void {
			$html = '<p>Plain</p>';
			StorageWpState::$posts[ 7 ] = (object) array(
				'ID'                    => 7,
				'post_content'          => $html,
				'post_content_filtered' => '# Not used',
			);

			$this->assertSame( $html, Storage::instance()->filter_edit_post_content( $html, 7 ) );
		}

		public function test_successful_edit_stamps_native_markdown_flag(): void {
			$post_id = 44;
			StorageWpState::$meta[ $post_id ]  = array( Storage::META_WPCOM_IS_MARKDOWN_KEY => '1' );
			StorageWpState::$posts[ $post_id ] = (object) array(
				'ID'                    => $post_id,
				'post_content'          => '<p>Hi</p>',
				'post_content_filtered' => 'Hi',
			);

			Storage::instance()->filter_edit_post_content( '<p>Hi</p>', $post_id );

			$this->assertSame( 1, StorageWpState::$meta[ $post_id ][ Storage::META_KEY ] );
			$this->assertTrue( Storage::instance()->is_markdown_post( $post_id ) );
		}

		public function test_ensure_native_flag_does_not_mark_non_markdown_posts(): void {
			Storage::instance()->ensure_native_markdown_flag( 99 );

			$this->assertArrayNotHasKey( Storage::META_KEY, StorageWpState::$meta[ 99 ] ?? array() );
			$this->assertFalse( Storage::instance()->is_markdown_post( 99 ) );
		}

		public function test_restore_revision_keeps_backslashes_in_markdown(): void {
			$source = 'Inline math $\\frac{a}{b}$ and \\*literal\\* \\n';

			StorageWpState::$meta[ 50 ]  = array( Storage::META_KEY => 1 );
			StorageWpState::$posts[ 51 ] = (object) array(
				'ID'                    => 51,
				'post_content'          => '<p>old</p>',
				'post_content_filtered' => $source,
			);

			Storage::instance()->restore_revision( 50, 51 );

			$this->assertCount( 1, StorageWpState::$updates );
			// WordPress unslashes wp_update_post() input once; that must yield the original source.
			$this->assertSame( $source, \Bristlecone\Markdown\wp_unslash( StorageWpState::$updates[0]['post_content'] ) );
		}

		public function test_resaving_stored_html_keeps_markdown_source(): void {
			$post_id = 60;
			$html    = '<p>Back\\slash <em>x</em></p>';
			$source  = 'Back\\\\slash _x_';

			StorageWpState::$meta[ $post_id ]  = array( Storage::META_KEY => 1 );
			StorageWpState::$posts[ $post_id ] = (object) array(
				'ID'                    => $post_id,
				'post_content'          => $html,
				'post_content_filtered' => $source,
			);

			$data = array(
				'post_type'             => 'post',
				'post_content'          => addslashes( $html ),
				'post_content_filtered' => addslashes( $source ),
			);

			$this->assertSame(
				$data,
				Storage::instance()->filter_insert_post_data( $data, array( 'ID' => $post_id ) )
			);
		}

		public function test_front_matter_title_and_excerpt_are_plain_text(): void {
			StorageWpState::$posts[ 70 ] = (object) array(
				'ID'           => 70,
				'post_title'   => '',
				'post_excerpt' => '',
				'post_name'    => '',
			);

			FrontMatterMapper::instance()->apply(
				70,
				array(
					'title'   => 'Hello <img src=x onerror=alert(1)>World',
					'excerpt' => '<script>alert(1)</script>Short \\ note',
				)
			);

			$this->assertCount( 1, StorageWpState::$updates );
			$update = \Bristlecone\Markdown\wp_unslash( StorageWpState::$updates[0] );
			$this->assertSame( 'Hello World', $update['post_title'] );
			$this->assertStringNotContainsString( '<', $update['post_excerpt'] );
			$this->assertStringContainsString( 'Short \\ note', $update['post_excerpt'] );
		}

		/**
		 * A new post's save that never reaches wp_insert_post (a failed insert)
		 * must not hand its front matter to the next new post.
		 */
		public function test_front_matter_from_a_failed_insert_does_not_reach_another_post(): void {
			$storage = Storage::instance();

			$storage->filter_insert_post_data(
				array(
					'post_type'    => 'post',
					'post_content' => addslashes( "---\ntitle: Secret\nslug: secret\n---\nFirst" ),
				),
				array( 'ID' => 0 )
			);

			// The next post WordPress inserts is unrelated: a menu item, an
			// attachment, or a post type without whole-document Markdown.
			StorageWpState::$posts[ 81 ] = (object) array(
				'ID'                    => 81,
				'post_title'            => '',
				'post_excerpt'          => '',
				'post_name'             => '',
				'post_content'          => '',
				'post_content_filtered' => '',
			);
			$storage->on_insert_post( 81, StorageWpState::$posts[ 81 ] );

			$this->assertSame( array(), StorageWpState::$updates );
			$this->assertArrayNotHasKey( 81, StorageWpState::$meta );
		}

		public function test_front_matter_reaches_the_new_post_it_came_from(): void {
			$storage = Storage::instance();
			$source  = "---\ntitle: Hello There\n---\nBody";

			$storage->filter_insert_post_data(
				array(
					'post_type'    => 'post',
					'post_content' => addslashes( $source ),
				),
				array( 'ID' => 0 )
			);

			StorageWpState::$posts[ 82 ] = (object) array(
				'ID'                    => 82,
				'post_title'            => '',
				'post_excerpt'          => '',
				'post_name'             => '',
				'post_content'          => '<p>Body</p>',
				'post_content_filtered' => $source,
			);
			$storage->on_insert_post( 82, StorageWpState::$posts[ 82 ] );

			$titles = array_column( array_map( '\\Bristlecone\\Markdown\\wp_unslash', StorageWpState::$updates ), 'post_title' );
			$this->assertContains( 'Hello There', $titles );
			$this->assertSame( array( 'title' => 'Hello There' ), StorageWpState::$meta[ 82 ][ Storage::META_FRONT_MATTER ] );
		}

		public function test_unrelated_insert_is_left_alone(): void {
			StorageWpState::$posts[ 83 ] = (object) array(
				'ID'                    => 83,
				'post_content'          => '<p>x</p>',
				'post_content_filtered' => '',
			);

			Storage::instance()->on_insert_post( 83, StorageWpState::$posts[ 83 ] );

			$this->assertArrayNotHasKey( 83, StorageWpState::$meta );
			$this->assertSame( array(), StorageWpState::$updates );
		}

		public function test_whole_document_save_keeps_shortcode_free_url_paragraph_plain(): void {
			$data = Storage::instance()->filter_insert_post_data(
				array(
					'post_type'    => 'post',
					'post_content' => addslashes( "Watch this:\n\nhttps://www.youtube.com/watch?v=abc" ),
				),
				array( 'ID' => 84 )
			);

			$this->assertStringContainsString( '<p>https://www.youtube.com/watch?v=abc</p>', stripslashes( $data['post_content'] ) );
		}

		public function test_front_matter_slug_is_applied_only_when_it_changes(): void {
			StorageWpState::$posts[ 90 ] = (object) array(
				'ID'           => 90,
				'post_title'   => 'Kept',
				'post_excerpt' => 'Kept',
				'post_name'    => 'edited-in-wordpress',
			);
			StorageWpState::$meta[ 90 ]  = array( Storage::META_FRONT_MATTER => array( 'slug' => 'from-front-matter' ) );

			FrontMatterMapper::instance()->apply( 90, array( 'slug' => 'from-front-matter' ) );
			$this->assertSame( array(), StorageWpState::$updates );

			FrontMatterMapper::instance()->apply( 90, array( 'slug' => 'a-new-slug' ) );
			$this->assertCount( 1, StorageWpState::$updates );
			$this->assertSame( 'a-new-slug', StorageWpState::$updates[0]['post_name'] );
		}

		public function test_front_matter_categories_need_capabilities(): void {
			StorageWpState::$posts[ 91 ] = (object) array(
				'ID'           => 91,
				'post_title'   => 'x',
				'post_excerpt' => 'x',
				'post_name'    => 'x',
			);
			StorageWpState::$terms['News'] = 7;
			$front_matter                  = array(
				'categories' => array( 'News', 'Brand New' ),
				'tags'       => 'a, b',
			);

			// A subscriber-level user: nothing is assigned or created.
			FrontMatterMapper::instance()->apply( 91, $front_matter );
			$this->assertArrayNotHasKey( 91, StorageWpState::$categories );
			$this->assertArrayNotHasKey( 91, StorageWpState::$tags );
			$this->assertSame( array(), StorageWpState::$created_terms );

			// An author: existing categories and tags are assigned, nothing is created.
			StorageWpState::$caps = array( 'edit_posts' );
			FrontMatterMapper::instance()->apply( 91, $front_matter );
			$this->assertSame( array( 7 ), StorageWpState::$categories[ 91 ] );
			$this->assertSame( array( 'a', 'b' ), StorageWpState::$tags[ 91 ] );
			$this->assertSame( array(), StorageWpState::$created_terms );

			// An editor may create the missing category.
			StorageWpState::$caps = array( 'edit_posts', 'manage_categories' );
			FrontMatterMapper::instance()->apply( 91, $front_matter );
			$this->assertSame( array( 'Brand New' ), StorageWpState::$created_terms );
			$this->assertCount( 2, StorageWpState::$categories[ 91 ] );
		}
	}
}
