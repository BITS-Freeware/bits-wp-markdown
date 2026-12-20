<?php
/**
 * REST API: iA Writer publish, Gutenberg document wrapping, live preview.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * REST API: iA Writer publish, Gutenberg document wrapping, live preview.
 */
final class Rest {

	/**
	 * Largest Markdown source the preview endpoint converts, in bytes.
	 */
	public const PREVIEW_MAX_BYTES = 2 * 1024 * 1024;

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
	 * Hook the REST routes and filters.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this, 'register_type_filters' ) );
	}

	/**
	 * Return Markdown source to editors for each enabled post type.
	 */
	public function register_type_filters(): void {
		foreach ( Settings::instance()->enabled_post_types() as $type ) {
			add_filter( "rest_prepare_{$type}", array( $this, 'filter_prepare' ), 10, 3 );
		}
	}

	/**
	 * Register the preview route.
	 */
	public function register_routes(): void {
		register_rest_route(
			'bristlecone-markdown/v1',
			'/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => static function ( $request ) {
					if ( ! current_user_can( 'edit_posts' ) ) {
						return false;
					}
					$post_id = (int) $request->get_param( 'post_id' );
					if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
						return false;
					}
					return true;
				},
				'args'                => array(
					'markdown' => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( self::class, 'validate_preview_source' ),
					),
					'post_id'  => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * Refuse a preview source too large to convert in one request.
	 *
	 * @param mixed $value Submitted value.
	 * @return true|\WP_Error
	 */
	public static function validate_preview_source( $value ) {
		if ( ! is_string( $value ) ) {
			return new \WP_Error( 'rest_invalid_type', __( 'The Markdown source must be text.', 'bristlecone-markdown' ), array( 'status' => 400 ) );
		}

		if ( strlen( $value ) > self::PREVIEW_MAX_BYTES ) {
			return new \WP_Error( 'bristlecone_markdown_preview_too_large', __( 'The Markdown source is too large to preview.', 'bristlecone-markdown' ), array( 'status' => 413 ) );
		}

		return true;
	}

	/**
	 * Convert Markdown for the block editor's preview.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public function preview( $request ) {
		$markdown = (string) $request->get_param( 'markdown' );
		$post_id  = (int) $request->get_param( 'post_id' );
		$result   = Storage::instance()->convert(
			$markdown,
			array(
				'id' => $post_id > 0 ? (string) $post_id : 'preview',
			)
		);

		return rest_ensure_response(
			array(
				'html'     => $result->html,
				'has_math' => $result->has_math,
				'has_code' => $result->has_code,
			)
		);
	}

	/**
	 * Return Markdown source instead of HTML to clients that edit the post.
	 *
	 * @param \WP_REST_Response $response REST response.
	 * @param \WP_Post          $post Post object.
	 * @param \WP_REST_Request  $request REST request.
	 * @return \WP_REST_Response
	 */
	public function filter_prepare( $response, $post, $request ) {
		if ( 'edit' !== $request->get_param( 'context' ) ) {
			return $response;
		}

		if ( ! $post instanceof \WP_Post || ! Storage::instance()->is_markdown_post( (int) $post->ID ) ) {
			return $response;
		}

		$source = is_string( $post->post_content_filtered ) ? $post->post_content_filtered : '';
		if ( '' === $source ) {
			return $response;
		}

		Storage::instance()->ensure_native_markdown_flag( (int) $post->ID );

		$data = $response->get_data();
		if ( ! is_array( $data ) || empty( $data['content'] ) || ! is_array( $data['content'] ) ) {
			return $response;
		}

		if ( $this->is_block_editor_request( $request ) ) {
			if ( ! has_blocks( $post->post_content ) ) {
				$data['content']['raw'] = $this->wrap_markdown_block( $source );
				$response->set_data( $data );
			}
			return $response;
		}

		$data['content']['raw'] = $source;
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Whether a REST request comes from the block editor.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	private function is_block_editor_request( $request ): bool {
		$locale = $request->get_param( '_locale' );
		if ( is_string( $locale ) && '' !== $locale ) {
			return true;
		}

		$referer = $request->get_header( 'referer' );
		if ( is_string( $referer ) && ( str_contains( $referer, 'post.php' ) || str_contains( $referer, 'post-new.php' ) ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Wrap Markdown source in a Markdown block.
	 *
	 * @param string $markdown Markdown source.
	 */
	private function wrap_markdown_block( string $markdown ): string {
		return Block::serialize_source( $markdown );
	}
}
