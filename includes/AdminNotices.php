<?php
/**
 * Warn when another Markdown plugin is active.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown;

/**
 * Warn when another Markdown plugin is active.
 */
final class AdminNotices {

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	private const KNOWN = array(
		'wp-githuber-md/githuber-md.php',
		'githuber-md/githuber-md.php',
		'wp-editormd/wp-editormd.php',
		'wp-editormd/wp-editor.md.php',
		'ultimate-markdown/ultimate-markdown.php',
		'kototsugi/kototsugi.php',
		'wp-markdown/wp-markdown.php',
		'easy-markdown/easy-markdown.php',
	);

	/**
	 * Shared instance.
	 */
	public static function instance(): self {
		return self::$instance ??= new self();
	}

	/**
	 * Hook the conflict notice into the admin.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'conflict_notice' ) );
	}

	/**
	 * Warn when another Markdown plugin is active, which would convert content twice.
	 */
	public function conflict_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! Plugin::is_plugin_admin_screen() ) {
			return;
		}

		$conflicts = $this->active_conflicts();
		if ( array() === $conflicts ) {
			return;
		}

		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Bristlecone Markdown detected another Markdown-related plugin. Disable the extra Markdown conversion to avoid double-processing:', 'bristlecone-markdown' );
		echo ' <strong>' . esc_html( implode( ', ', $conflicts ) ) . '</strong>';
		echo '</p></div>';
	}

	/**
	 * Names of active plugins that also convert Markdown.
	 *
	 * @return list<string>
	 */
	private function active_conflicts(): array {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$found = array();
		foreach ( self::KNOWN as $file ) {
			if ( is_plugin_active( $file ) ) {
				$found[] = $file;
			}
		}

		return $found;
	}
}
