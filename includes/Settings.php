<?php
/**
 * Plugin settings stored in bristlecone_markdown_settings.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Plugin settings stored in bristlecone_markdown_settings.
 */
final class Settings {

	public const OPTION        = 'bristlecone_markdown_settings';
	public const LEGACY_OPTION = 'bits_markdown_settings';
	public const PARENT_SLUG   = 'bristlecone';
	public const PAGE_SLUG     = 'bristlecone-markdown';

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
	 * Every setting, with defaults filled in.
	 *
	 * @return array{
	 *   post_types: array<string, bool>,
	 *   comments: bool,
	 *   syntax_highlighting: bool,
	 *   math: bool,
	 *   default_to_markdown: bool,
	 *   jetpack_block_converter: bool,
	 *   custom_block_aliases: string
	 * }
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, false );
		if ( ! is_array( $stored ) ) {
			$legacy = get_option( self::LEGACY_OPTION, false );
			$stored = is_array( $legacy ) ? $legacy : array();
		}
		return wp_parse_args( $stored, $this->defaults() );
	}

	/**
	 * Default settings.
	 *
	 * @return array{
	 *   post_types: array<string, bool>,
	 *   comments: bool,
	 *   syntax_highlighting: bool,
	 *   math: bool,
	 *   default_to_markdown: bool,
	 *   jetpack_block_converter: bool,
	 *   custom_block_aliases: string
	 * }
	 */
	public function defaults(): array {
		return array(
			'post_types'              => array(
				'post' => true,
				'page' => true,
			),
			'comments'                => true,
			'syntax_highlighting'     => true,
			'math'                    => true,
			'default_to_markdown'     => false,
			'jetpack_block_converter' => false,
			'custom_block_aliases'    => '',
		);
	}

	/**
	 * Store default settings, or migrate the legacy option, if none exist.
	 */
	public function ensure_defaults(): void {
		if ( false !== get_option( self::OPTION, false ) ) {
			return;
		}

		$legacy = get_option( self::LEGACY_OPTION, false );
		if ( is_array( $legacy ) ) {
			add_option( self::OPTION, wp_parse_args( $legacy, $this->defaults() ) );
			return;
		}

		add_option( self::OPTION, $this->defaults() );
	}

	/**
	 * Whether comments are converted.
	 */
	public function comments_enabled(): bool {
		return (bool) $this->all()['comments'];
	}

	/**
	 * Whether fenced code is highlighted.
	 */
	public function highlighting_enabled(): bool {
		return (bool) $this->all()['syntax_highlighting'];
	}

	/**
	 * Whether math is rendered.
	 */
	public function math_enabled(): bool {
		return (bool) $this->all()['math'];
	}

	/**
	 * Whether new block-editor posts start with a Markdown block.
	 */
	public function default_to_markdown_enabled(): bool {
		return ! empty( $this->all()['default_to_markdown'] );
	}

	/**
	 * Whether the Tools converter is unlocked.
	 */
	public function jetpack_block_converter_enabled(): bool {
		return ! empty( $this->all()['jetpack_block_converter'] );
	}

	/**
	 * Same settings unlock as the Jetpack Tools converter.
	 */
	public function block_converter_enabled(): bool {
		return $this->jetpack_block_converter_enabled();
	}

	/**
	 * The custom identifiers setting as typed.
	 */
	public function custom_block_aliases_text(): string {
		return (string) ( $this->all()['custom_block_aliases'] ?? '' );
	}

	/**
	 * The custom identifiers setting as aliases.
	 *
	 * @return list<BlockAlias>
	 */
	public function custom_block_alias_objects(): array {
		return BlockAliasRegistry::parse_custom_text( $this->custom_block_aliases_text() );
	}

	/**
	 * Sanitize the custom identifiers setting.
	 *
	 * @param mixed $value Submitted value.
	 */
	public static function sanitize_custom_block_aliases( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return BlockAliasRegistry::format_lines( BlockAliasRegistry::parse_custom_text( $value ) );
	}

	/**
	 * Persist user-selected scanner identifiers. Regex hits are never added here.
	 *
	 * @param list<string> $lines Settings lines.
	 */
	public function append_custom_aliases( array $lines ): void {
		$merged = $this->custom_block_alias_objects();
		$seen   = array();
		foreach ( $merged as $alias ) {
			$seen[ $alias->name ] = true;
		}

		foreach ( $lines as $line ) {
			$alias = BlockAliasRegistry::parse_custom_line( (string) $line );
			if ( null === $alias || isset( $seen[ $alias->name ] ) ) {
				continue;
			}
			$seen[ $alias->name ] = true;
			$merged[]             = $alias;
		}

		$current                         = $this->all();
		$current['custom_block_aliases'] = BlockAliasRegistry::format_lines( $merged );
		update_option( self::OPTION, $current );
	}

	/**
	 * Post types with whole-document Markdown.
	 *
	 * @return list<string>
	 */
	public function enabled_post_types(): array {
		$types = array();
		foreach ( $this->all()['post_types'] as $type => $enabled ) {
			if ( $enabled ) {
				$types[] = (string) $type;
			}
		}
		return $types;
	}

	/**
	 * Whether a post type has whole-document Markdown.
	 *
	 * @param string $post_type Post type name.
	 */
	public function is_post_type_enabled( string $post_type ): bool {
		return in_array( $post_type, $this->enabled_post_types(), true );
	}

	/**
	 * Hook the setting, the menu, and the legacy redirect.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		// Redirect old Settings bookmarks before WP 403s an unregistered options page.
		add_action( 'admin_menu', array( $this, 'redirect_legacy_settings_url' ), 1 );
		// Priority 10: Admin Styles creates the shared Bristlecone parent at 9.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 10 );
	}

	/**
	 * Admin URL for Bristlecone → Markdown.
	 */
	public static function settings_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Screen id for add_submenu_page( 'bristlecone', …, 'bristlecone-markdown', … ).
	 */
	public static function screen_id(): string {
		return self::PARENT_SLUG . '_page_' . self::PAGE_SLUG;
	}

	/**
	 * Register the settings option.
	 */
	public function register_setting(): void {
		register_setting(
			'bristlecone_markdown',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => $this->defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Register Markdown under the shared Bristlecone menu.
	 *
	 * Parent-guard: create slug `bristlecone` only when missing so this plugin
	 * can stand alone, or attach when Admin Styles already created the parent.
	 */
	public function register_menu(): void {
		$parent_slug    = self::PARENT_SLUG;
		$created_parent = false;

		if ( empty( $GLOBALS['admin_page_hooks'][ $parent_slug ] ) ) {
			// The brand name is not translated: WordPress builds this menu's
			// screen ids (bristlecone_page_…) from the title, and every
			// Bristlecone plugin must get the same ones.
			add_menu_page(
				'Bristlecone',
				'Bristlecone',
				'manage_options',
				$parent_slug,
				// Page callbacks run after admin chrome is printed, so a
				// redirect here would be too late. Render Markdown so
				// ?page=bristlecone is usable if this plugin created the parent.
				array( $this, 'render_page' ),
				$this->menu_icon(),
				58
			);
			$created_parent = true;
		}

		add_submenu_page(
			$parent_slug,
			__( 'Bristlecone Markdown', 'bristlecone-markdown' ),
			__( 'Markdown', 'bristlecone-markdown' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);

		// WP copies the parent slug as the first submenu item. Remove that
		// duplicate “Bristlecone / Bristlecone” row when we created the parent.
		if ( $created_parent ) {
			remove_submenu_page( $parent_slug, $parent_slug );
		}
	}

	/**
	 * Bold letter “B” as a custom SVG menu icon (not a Dashicon).
	 * Same data URI as Bristlecone Admin Styles. WordPress recolors
	 * fill="black" via admin menu CSS filters.
	 */
	private function menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" aria-hidden="true"><path fill="black" fill-rule="evenodd" d="M3.75 2.25h7.4c2.72 0 4.7 1.52 4.7 3.92 0 1.42-.74 2.52-1.96 3.12 1.5.62 2.46 1.9 2.46 3.62 0 2.68-2.22 4.34-5.42 4.34H3.75V2.25Zm3.2 2.15v3.15h3.7c1.22 0 1.98-.64 1.98-1.6 0-.94-.76-1.55-1.98-1.55H6.95Zm0 5.3v3.9h4.15c1.42 0 2.28-.76 2.28-1.92 0-1.18-.86-1.98-2.28-1.98H6.95Z"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress requires a data URI for an SVG menu icon.
	}

	/**
	 * Send options-general.php?page=bristlecone-markdown to the new admin URL.
	 *
	 * Runs on admin_menu (before user_can_access_admin_page) so WordPress does
	 * not 403 the unregistered Settings child.
	 */
	public function redirect_legacy_settings_url(): void {
		global $pagenow;

		if ( ! is_string( $pagenow ) || 'options-general.php' !== $pagenow ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_safe_redirect( self::settings_url() );
		exit;
	}

	/**
	 * Sanitize the settings form.
	 *
	 * @param mixed $value Submitted value.
	 * @return array<string, mixed>
	 */
	public function sanitize( $value ): array {
		$defaults = $this->defaults();
		if ( ! is_array( $value ) ) {
			return $defaults;
		}

		$post_types = array();
		foreach ( $this->available_post_types() as $type => $object ) {
			$post_types[ $type ] = ! empty( $value['post_types'][ $type ] );
		}

		return array(
			'post_types'              => array() !== $post_types ? $post_types : $defaults['post_types'],
			'comments'                => ! empty( $value['comments'] ),
			'syntax_highlighting'     => ! empty( $value['syntax_highlighting'] ),
			'math'                    => ! empty( $value['math'] ),
			'default_to_markdown'     => ! empty( $value['default_to_markdown'] ),
			'jetpack_block_converter' => ! empty( $value['jetpack_block_converter'] ),
			'custom_block_aliases'    => self::sanitize_custom_block_aliases( $value['custom_block_aliases'] ?? '' ),
		);
	}

	/**
	 * Public post types that can use Markdown.
	 *
	 * @return array<string, \WP_Post_Type>
	 */
	public function available_post_types(): array {
		$types = get_post_types(
			array(
				'public' => true,
			),
			'objects'
		);
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Print the settings page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = $this->all();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Bristlecone Markdown', 'bristlecone-markdown' ); ?></h1>
			<?php settings_errors(); ?>
			<p><?php echo esc_html__( 'Write posts, pages, and comments in Markdown. Syntax is aligned with zFolio. HTML is stored on save so content still displays if the plugin is deactivated.', 'bristlecone-markdown' ); ?></p>

			<?php JetpackCompat::instance()->render_settings_notice(); ?>

			<form action="options.php" method="post">
				<?php settings_fields( 'bristlecone_markdown' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Post types', 'bristlecone-markdown' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php echo esc_html__( 'Enable Markdown for these post types', 'bristlecone-markdown' ); ?></legend>
								<?php foreach ( $this->available_post_types() as $type => $object ) : ?>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[post_types][<?php echo esc_attr( $type ); ?>]" value="1" <?php checked( ! empty( $settings['post_types'][ $type ] ) ); ?> />
										<?php echo esc_html( $object->labels->name ); ?>
										<code><?php echo esc_html( $type ); ?></code>
									</label>
									<br />
								<?php endforeach; ?>
								<p class="description"><?php echo esc_html__( 'Whole-document Markdown (Classic Editor, REST API, and iA Writer) is enabled for the selected types. The Markdown block is always available in the block editor.', 'bristlecone-markdown' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Block editor', 'bristlecone-markdown' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[default_to_markdown]" value="1" <?php checked( ! empty( $settings['default_to_markdown'] ) ); ?> />
								<?php echo esc_html__( 'Default to Markdown for new posts and pages', 'bristlecone-markdown' ); ?>
							</label>
							<p class="description"><?php echo esc_html__( 'When enabled, new posts of the types above that use the block editor start with an empty Markdown block, and inserting a new block prefers Markdown instead of a paragraph. Existing content is not changed. The Classic Editor and whole-document Markdown are unaffected. Off by default.', 'bristlecone-markdown' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Comments', 'bristlecone-markdown' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[comments]" value="1" <?php checked( $settings['comments'] ); ?> />
								<?php echo esc_html__( 'Allow visitors to write comments in Markdown', 'bristlecone-markdown' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Code highlighting', 'bristlecone-markdown' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[syntax_highlighting]" value="1" <?php checked( $settings['syntax_highlighting'] ); ?> />
								<?php echo esc_html__( 'Highlight fenced code blocks on the front end (server-side, no extra JavaScript)', 'bristlecone-markdown' ); ?>
							</label>
							<p class="description"><?php echo esc_html__( 'Highlighted output uses the hljs CSS classes. Theme developers can override .hljs rules or dequeue bristlecone-markdown-highlight.', 'bristlecone-markdown' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Mathematics', 'bristlecone-markdown' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[math]" value="1" <?php checked( $settings['math'] ); ?> />
								<?php echo esc_html__( 'Render $inline$ and $$block$$ TeX with KaTeX when a post contains math', 'bristlecone-markdown' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Jetpack Markdown blocks', 'bristlecone-markdown' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[jetpack_block_converter]" value="1" <?php checked( ! empty( $settings['jetpack_block_converter'] ) ); ?> />
								<?php echo esc_html__( 'Enable Jetpack Markdown block converter under Tools', 'bristlecone-markdown' ); ?>
							</label>
							<p class="description">
								<?php echo esc_html__( 'Existing Jetpack Markdown blocks are already editable and convert to Bristlecone Markdown when you save a post. Turn this on only if you want a Tools page that can rewrite matching posts at once, scan for other unregistered blocks whose names contain “markdown”, or convert Simple Markdown and custom identifiers. Off by default to avoid accidents. This does not replace other Markdown plugins.', 'bristlecone-markdown' ); ?>
							</p>
							<?php if ( ! empty( $settings['jetpack_block_converter'] ) ) : ?>
								<p>
									<a href="<?php echo esc_url( admin_url( 'tools.php?page=' . JetpackMarkdownBlock::TOOLS_SLUG ) ); ?>">
										<?php echo esc_html__( 'Open Tools → Bristlecone Markdown Converter', 'bristlecone-markdown' ); ?>
									</a>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Other Markdown blocks', 'bristlecone-markdown' ); ?></th>
						<td>
							<p class="description">
								<?php echo esc_html__( 'simple-markdown/markdown-block is built in (attribute content). Jetpack’s jetpack/markdown (attribute source) stays first-class. Custom names below are optional.', 'bristlecone-markdown' ); ?>
							</p>
							<details>
								<summary><?php echo esc_html__( 'Advanced: custom block identifiers', 'bristlecone-markdown' ); ?></summary>
								<p>
									<label for="bristlecone-markdown-custom-aliases">
										<?php echo esc_html__( 'Custom block names, one per line', 'bristlecone-markdown' ); ?>
									</label>
								</p>
								<textarea
									id="bristlecone-markdown-custom-aliases"
									name="<?php echo esc_attr( self::OPTION ); ?>[custom_block_aliases]"
									rows="5"
									cols="50"
									class="large-text code"
								><?php echo esc_textarea( (string) ( $settings['custom_block_aliases'] ?? '' ) ); ?></textarea>
								<p class="description">
									<?php echo esc_html__( 'Prefer namespace/block-name|attribute (for example acme/markdown|content). If |attribute is omitted, Bristlecone tries source, then content, then markdown when reading the block. Aliases are registered only when that block name is not already registered by another plugin. A Tools scan never adds names here by itself.', 'bristlecone-markdown' ); ?>
								</p>
							</details>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
