<?php
/**
 * Release checks shared by bin/build-release.php and the test suite.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

// Runs without WordPress, from the build script and the tests, on local files only.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

/**
 * Every place that states the plugin version, and the version each states.
 *
 * @param string $root Plugin root.
 * @return array<string, string|null> Label => version found (null when missing).
 */
function bristlecone_markdown_release_versions( string $root ): array {
	$plugin = (string) file_get_contents( $root . '/bristlecone-markdown.php' );
	$readme = (string) file_get_contents( $root . '/readme.txt' );

	$found = array(
		'plugin header'                     => null,
		'BRISTLECONE_MARKDOWN_VERSION'      => null,
		'readme.txt Stable tag'             => null,
		'readme.txt latest changelog entry' => null,
		'readme.txt latest upgrade notice'  => null,
	);

	if ( preg_match( '/^\s*\*\s*Version:\s*(\S+)\s*$/m', $plugin, $match ) ) {
		$found['plugin header'] = $match[1];
	}
	if ( preg_match( "/define\(\s*'BRISTLECONE_MARKDOWN_VERSION',\s*'([^']+)'\s*\)/", $plugin, $match ) ) {
		$found['BRISTLECONE_MARKDOWN_VERSION'] = $match[1];
	}
	if ( preg_match( '/^Stable tag:\s*(\S+)\s*$/m', $readme, $match ) ) {
		$found['readme.txt Stable tag'] = $match[1];
	}
	foreach ( array(
		'readme.txt latest changelog entry' => '== Changelog ==',
		'readme.txt latest upgrade notice'  => '== Upgrade Notice ==',
	) as $label => $section ) {
		$start = strpos( $readme, $section );
		if ( false !== $start && preg_match( '/^= (\S+) =\s*$/m', substr( $readme, $start ), $match ) ) {
			$found[ $label ] = $match[1];
		}
	}

	return $found;
}

/**
 * Problems that must stop a release. Empty when every version field agrees
 * and is an a.b.c version.
 *
 * @param string $root Plugin root.
 * @return list<string>
 */
function bristlecone_markdown_release_problems( string $root ): array {
	$versions = bristlecone_markdown_release_versions( $root );
	$header   = $versions['plugin header'];
	$problems = array();

	if ( null === $header || ! preg_match( '/^\d+\.\d+\.\d+$/', $header ) ) {
		$problems[] = 'The plugin header has no a.b.c version.';
		return $problems;
	}

	foreach ( $versions as $label => $version ) {
		if ( $version !== $header ) {
			$problems[] = sprintf( '%s says %s, but the plugin header says %s.', $label, $version ?? 'nothing', $header );
		}
	}

	return $problems;
}
