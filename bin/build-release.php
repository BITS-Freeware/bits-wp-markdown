<?php
/**
 * Build a WordPress.org production zip: dist/bristlecone-markdown-{version}.zip
 *
 * Refuses to build unless every version field agrees (bin/release-checks.php).
 * Copies the files Git tracks, minus .distignore, so untracked files never
 * ship; runs `composer install --no-dev`; and zips a single root folder named
 * bristlecone-markdown.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

// A command-line build script: it runs without WordPress, writes to the terminal, and calls Composer and zip.
// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions, WordPress.NamingConventions.PrefixAllGlobals, WordPress.Security.EscapeOutput

require __DIR__ . '/release-checks.php';

$root        = dirname( __DIR__ );
$plugin_file = $root . '/bristlecone-markdown.php';

if ( ! is_readable( $plugin_file ) ) {
	fwrite( STDERR, "Missing bristlecone-markdown.php\n" );
	exit( 1 );
}

$problems = bristlecone_markdown_release_problems( $root );
if ( array() !== $problems ) {
	fwrite( STDERR, "Version fields disagree. Bump them together:\n- " . implode( "\n- ", $problems ) . "\n" );
	exit( 1 );
}

$version = (string) bristlecone_markdown_release_versions( $root )['plugin header'];
$slug    = 'bristlecone-markdown';

$tracked = array();
exec( 'git -C ' . escapeshellarg( $root ) . ' ls-files -z 2>/dev/null', $git_output, $git_status );
if ( 0 !== $git_status ) {
	fwrite( STDERR, "Run the release build from a Git checkout; it packages only tracked files.\n" );
	exit( 1 );
}
foreach ( explode( "\0", implode( "\n", $git_output ) ) as $tracked_path ) {
	if ( '' !== $tracked_path ) {
		$tracked[ $tracked_path ] = true;
	}
}

$patterns   = array( '.git', 'vendor' );
$distignore = $root . '/.distignore';
if ( is_readable( $distignore ) ) {
	foreach ( file( $distignore, FILE_IGNORE_NEW_LINES ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || str_starts_with( $line, '#' ) ) {
			continue;
		}
		$patterns[] = $line;
	}
	$patterns = array_values( array_unique( $patterns ) );
}

$stage = sys_get_temp_dir() . '/bristlecone-markdown-release-' . bin2hex( random_bytes( 4 ) );
$dest  = $stage . '/' . $slug;
if ( ! mkdir( $dest, 0755, true ) && ! is_dir( $dest ) ) {
	fwrite( STDERR, "Could not create staging directory\n" );
	exit( 1 );
}

$cleanup = static function () use ( $stage ): void {
	if ( ! is_dir( $stage ) ) {
		return;
	}
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $stage, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $files as $file ) {
		// A symbolic link to a directory is removed as a link, not descended into.
		( $file->isDir() && ! $file->isLink() ) ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
	}
	rmdir( $stage );
};

register_shutdown_function( $cleanup );

foreach ( array_keys( $tracked ) as $relative ) {
	if ( should_exclude( $relative, $patterns ) ) {
		continue;
	}

	$absolute = $root . '/' . $relative;
	if ( ! is_file( $absolute ) ) {
		// Tracked but deleted in the working tree.
		continue;
	}

	$target = $dest . '/' . $relative;

	$dir = dirname( $target );
	if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) ) {
		fwrite( STDERR, "Could not create $dir\n" );
		exit( 1 );
	}

	if ( ! copy( $absolute, $target ) ) {
		fwrite( STDERR, "Could not copy $relative\n" );
		exit( 1 );
	}
}

if ( ! is_readable( $dest . '/bristlecone-markdown.php' ) || ! is_readable( $dest . '/composer.lock' ) ) {
	fwrite( STDERR, "Staging copy is missing bristlecone-markdown.php or composer.lock\n" );
	exit( 1 );
}

$composer = 'composer';
$cmd      = sprintf(
	'cd %s && %s install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress',
	escapeshellarg( $dest ),
	escapeshellarg( $composer )
);

passthru( $cmd, $composer_status );
if ( 0 !== $composer_status ) {
	fwrite( STDERR, "composer install --no-dev failed\n" );
	exit( $composer_status );
}

$vendor_bin = $dest . '/vendor/bin';
if ( is_dir( $vendor_bin ) ) {
	$bins = glob( $vendor_bin . '/*' );
	foreach ( is_array( $bins ) ? $bins : array() as $bin ) {
		unlink( $bin );
	}
	rmdir( $vendor_bin );
}

$dist = $root . '/dist';
if ( ! is_dir( $dist ) && ! mkdir( $dist, 0755, true ) ) {
	fwrite( STDERR, "Could not create dist/\n" );
	exit( 1 );
}

$zip_name = $slug . '-' . $version . '.zip';
$zip_path = $dist . '/' . $zip_name;
if ( is_file( $zip_path ) ) {
	unlink( $zip_path );
}

// Composer leaves a .git directory in a package it had to install from source.
$zip_cmd = sprintf(
	'cd %s && zip -r -q %s %s -x \'*/.git/*\'',
	escapeshellarg( $stage ),
	escapeshellarg( $zip_path ),
	escapeshellarg( $slug )
);
passthru( $zip_cmd, $zip_status );
if ( 0 !== $zip_status ) {
	fwrite( STDERR, "zip failed\n" );
	exit( $zip_status );
}

$bytes = filesize( $zip_path );
$hash  = hash_file( 'sha256', $zip_path );
echo $zip_path . "\n";
echo 'size: ' . $bytes . " bytes\n";
echo 'sha256: ' . $hash . "\n";

/**
 * Whether a path matches a .distignore pattern.
 *
 * @param string       $relative Path relative to the plugin root.
 * @param list<string> $patterns .distignore patterns.
 */
function should_exclude( string $relative, array $patterns ): bool {
	foreach ( $patterns as $pattern ) {
		$pattern = trim( $pattern, '/' );
		if ( '' === $pattern ) {
			continue;
		}
		if ( str_contains( $pattern, '*' ) || str_contains( $pattern, '?' ) ) {
			if ( fnmatch( $pattern, $relative ) || fnmatch( $pattern, basename( $relative ) ) ) {
				return true;
			}
			continue;
		}
		if ( $relative === $pattern || str_starts_with( $relative, $pattern . '/' ) ) {
			return true;
		}
	}

	return false;
}
