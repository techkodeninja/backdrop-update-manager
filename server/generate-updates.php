<?php
/**
 * Generate updates.json for Backdrop Updater.
 *
 * This script lives on the update server (e.g. uploads.luthemes.com), next
 * to two folders:
 *
 *   themes/    - theme release zips, e.g. beyond-expectations-0.0.5.zip
 *   plugins/   - plugin release zips, e.g. backdrop-custom-portfolio-1.2.0.zip
 *
 * It reads the version out of each zip (style.css for themes, the plugin
 * header for plugins), keeps the newest version of each slug, and writes
 * updates.json in the format Backdrop Updater expects. If updates.json
 * already exists, any extra fields you added by hand (url, requires,
 * tested, requires_php) are kept — only version and package are updated.
 *
 * Usage (from the folder that holds themes/ and plugins/):
 *
 *   php generate-updates.php
 *
 * The download links are built from a base URL. Set it with the
 * UPDATES_BASE_URL environment variable, or edit the default below:
 *
 *   UPDATES_BASE_URL=https://uploads.luthemes.com php generate-updates.php
 *
 * Run it whenever you drop a new zip in the folder, or put it on a cron
 * (e.g. every hour) and forget about it.
 */

$base_url = getenv( 'UPDATES_BASE_URL' );
if ( ! $base_url ) {
	$base_url = 'https://uploads.luthemes.com';
}
$base_url = rtrim( $base_url, '/' );
$root     = __DIR__;

$updates = array(
	'themes'  => array(),
	'plugins' => array(),
);

// Keep hand-added fields from an existing updates.json.
$existing_file = $root . '/updates.json';
if ( file_exists( $existing_file ) ) {
	$existing = json_decode( file_get_contents( $existing_file ), true );
	if ( is_array( $existing ) ) {
		foreach ( array( 'themes', 'plugins' ) as $type ) {
			if ( ! empty( $existing[ $type ] ) && is_array( $existing[ $type ] ) ) {
				$updates[ $type ] = $existing[ $type ];
			}
		}
	} else {
		fwrite( STDERR, "Warning: existing updates.json could not be read, starting fresh.\n" );
	}
}

foreach ( array( 'themes', 'plugins' ) as $type ) {
	$dir = $root . '/' . $type;
	if ( ! is_dir( $dir ) ) {
		continue;
	}

	foreach ( glob( $dir . '/*.zip' ) as $zip_path ) {
		$found = scan_zip( $zip_path, $type );
		if ( ! $found ) {
			fwrite( STDERR, 'Skipped ' . basename( $zip_path ) . ": no version found.\n" );
			continue;
		}

		list( $slug, $version ) = $found;
		$package = $base_url . '/' . $type . '/' . rawurlencode( basename( $zip_path ) );

		// Keep the newest version when several zips exist for one slug.
		if ( isset( $updates[ $type ][ $slug ]['version'] )
			&& version_compare( $updates[ $type ][ $slug ]['version'], $version, '>=' )
			&& isset( $updates[ $type ][ $slug ]['package'] )
		) {
			continue;
		}

		$updates[ $type ][ $slug ] = array_merge(
			isset( $updates[ $type ][ $slug ] ) ? $updates[ $type ][ $slug ] : array(),
			array(
				'version' => $version,
				'package' => $package,
			)
		);

		echo $type . '/' . $slug . ' ' . $version . ' -> ' . $package . "\n";
	}
}

file_put_contents(
	$existing_file,
	json_encode( $updates, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n"
);
echo "Wrote updates.json (" . count( $updates['themes'] ) . " themes, " . count( $updates['plugins'] ) . " plugins).\n";

/**
 * Open a zip and pull out its slug and version.
 *
 * Themes: reads Version: from style.css in the top folder.
 * Plugins: reads Version: from the PHP file carrying a Plugin Name: header.
 *
 * @param string $zip_path Full path to the zip.
 * @param string $type     'themes' or 'plugins'.
 * @return array|false [ slug, version ] or false when nothing was found.
 */
function scan_zip( $zip_path, $type ) {
	$zip = new ZipArchive();
	if ( true !== $zip->open( $zip_path ) ) {
		return false;
	}

	$top = top_folder( $zip );
	if ( ! $top ) {
		$zip->close();
		return false;
	}

	$slug = preg_replace( '/-\d+\.\d+(\.\d+)?$/', '', $top );

	if ( 'themes' === $type ) {
		$css = $zip->getFromName( $top . '/style.css' );
		$zip->close();
		if ( false === $css ) {
			return false;
		}
		$version = header_value( $css, 'Version' );
		return $version ? array( $slug, $version ) : false;
	}

	// Plugins: find the file with the Plugin Name: header.
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$name = $zip->getNameIndex( $i );
		if ( substr_count( $name, '/' ) !== 1 || substr( $name, -4 ) !== '.php' ) {
			continue;
		}
		$contents = $zip->getFromIndex( $i );
		if ( false === $contents || ! header_value( $contents, 'Plugin Name' ) ) {
			continue;
		}
		$version = header_value( $contents, 'Version' );
		$zip->close();
		return $version ? array( $slug, $version ) : false;
	}

	$zip->close();
	return false;
}

/**
 * The single top-level folder inside the zip, without the trailing slash.
 */
function top_folder( $zip ) {
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$name = $zip->getNameIndex( $i );
		if ( false !== strpos( $name, '/' ) ) {
			return rtrim( substr( $name, 0, strpos( $name, '/' ) ), '/' );
		}
	}
	return false;
}

/**
 * Read a "Header: value" line out of a file's header comment.
 */
function header_value( $contents, $header ) {
	if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':[ \t]*(.+)$/mi', $contents, $matches ) ) {
		return trim( $matches[1] );
	}
	return false;
}
