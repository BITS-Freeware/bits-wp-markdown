<?php

declare(strict_types=1);

namespace Bristlecone\Markdown\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The release build refuses a zip when any version field disagrees.
 */
final class ReleaseChecksTest extends TestCase {

	private string $root;

	protected function setUp(): void {
		require_once dirname( __DIR__ ) . '/bin/release-checks.php';

		$this->root = sys_get_temp_dir() . '/bristlecone-markdown-release-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->root );
	}

	protected function tearDown(): void {
		foreach ( array( 'bristlecone-markdown.php', 'readme.txt' ) as $file ) {
			if ( is_file( $this->root . '/' . $file ) ) {
				unlink( $this->root . '/' . $file );
			}
		}
		rmdir( $this->root );
	}

	/**
	 * Write a plugin file and readme that state the given versions.
	 *
	 * @param array<string, string> $versions header, constant, stable, changelog, notice.
	 */
	private function write( array $versions ): void {
		$v = array_merge(
			array(
				'header'    => '2.0.1',
				'constant'  => '2.0.1',
				'stable'    => '2.0.1',
				'changelog' => '2.0.1',
				'notice'    => '2.0.1',
			),
			$versions
		);

		file_put_contents(
			$this->root . '/bristlecone-markdown.php',
			"<?php\n/**\n * Plugin Name: Bristlecone Markdown\n * Version: {$v['header']}\n */\ndefine( 'BRISTLECONE_MARKDOWN_VERSION', '{$v['constant']}' );\n"
		);
		file_put_contents(
			$this->root . '/readme.txt',
			"=== Bristlecone Markdown ===\nStable tag: {$v['stable']}\n\n== Changelog ==\n\n= {$v['changelog']} =\n* Fixed: something.\n\n= 2.0.0 =\n* New.\n\n== Upgrade Notice ==\n\n= {$v['notice']} =\nA fix.\n"
		);
	}

	public function test_matching_versions_pass(): void {
		$this->write( array() );

		$this->assertSame( array(), bristlecone_markdown_release_problems( $this->root ) );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function mismatches(): array {
		return array(
			'constant'  => array( 'constant', '2.0.0', 'BRISTLECONE_MARKDOWN_VERSION says 2.0.0' ),
			'stable'    => array( 'stable', '2.0.0', 'readme.txt Stable tag says 2.0.0' ),
			'changelog' => array( 'changelog', '2.0.0', 'readme.txt latest changelog entry says 2.0.0' ),
			'notice'    => array( 'notice', '1.9.9', 'readme.txt latest upgrade notice says 1.9.9' ),
		);
	}

	#[DataProvider( 'mismatches' )]
	public function test_each_mismatch_is_reported( string $field, string $version, string $expected ): void {
		$this->write( array( $field => $version ) );

		$problems = bristlecone_markdown_release_problems( $this->root );

		$this->assertCount( 1, $problems );
		$this->assertStringStartsWith( $expected, $problems[0] );
	}

	public function test_header_must_be_a_b_c(): void {
		$this->write( array( 'header' => '2.0' ) );

		$this->assertSame(
			array( 'The plugin header has no a.b.c version.' ),
			bristlecone_markdown_release_problems( $this->root )
		);
	}
}
