<?php
/**
 * Plugin bootstrap.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Plugin bootstrap.
 */
final class Plugin {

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
	 * Register every part of the plugin.
	 */
	public function init(): void {
		Settings::instance()->register();
		AdminNotices::instance()->register();
		JetpackCompat::instance()->register();
		Block::instance()->register();
		JetpackMarkdownBlock::instance()->register();
		Assets::instance()->register();

		if ( ! JetpackCompat::instance()->is_jetpack_markdown_active() ) {
			Storage::instance()->register();
			Upgrade::instance()->register();
			Rest::instance()->register();
			if ( Settings::instance()->comments_enabled() ) {
				Comments::instance()->register();
			}
		}
	}

	/**
	 * Store default settings on activation.
	 */
	public function activate(): void {
		Settings::instance()->ensure_defaults();
	}

	/**
	 * Whether the current admin screen belongs to this plugin.
	 */
	public static function is_plugin_admin_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}

		return in_array(
			$screen->id,
			array(
				'plugins',
				Settings::screen_id(),
				'toplevel_page_' . Settings::PARENT_SLUG,
				'settings_page_' . Settings::PAGE_SLUG,
				'tools_page_' . JetpackMarkdownBlock::TOOLS_SLUG,
			),
			true
		);
	}
}
