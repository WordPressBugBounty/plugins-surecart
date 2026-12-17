<?php

namespace SureCart\AIBuilder;

/**
 * The design guide shipped with the plugin, read one file at a time by the get-design-guide ability.
 *
 * It is the plugin's own copy, so the guide always matches the abilities it describes.
 */
class DesignGuide {
	/**
	 * Where the guide lives.
	 *
	 * @return string
	 */
	public function directory(): string {
		return trailingslashit( plugin_dir_path( SURECART_PLUGIN_FILE ) ) . 'skills/surecart-ai-content-builder';
	}

	/**
	 * The guide's files, relative to its folder.
	 *
	 * @return string[]
	 */
	public function files(): array {
		$root = $this->directory();

		if ( ! is_dir( $root ) ) {
			return array();
		}

		$files = array();

		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) ) as $path ) {
			if ( $path->isFile() ) {
				$files[] = ltrim( str_replace( '\\', '/', substr( $path->getPathname(), strlen( $root ) ) ), '/' );
			}
		}

		sort( $files, SORT_STRING ); // Byte order, so the uppercase SKILL.md leads.

		return $files;
	}

	/**
	 * One file of the guide. SKILL.md loses its frontmatter, which only skill loaders read.
	 *
	 * @param string $file A path from files(); anything else is refused, so no other file can be read.
	 * @return string|null
	 */
	public function read( string $file ): ?string {
		if ( ! in_array( $file, $this->files(), true ) ) {
			return null;
		}

		$contents = (string) file_get_contents( $this->directory() . '/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return 'SKILL.md' === $file ? ltrim( (string) preg_replace( '/\A---\R.*?^---\R/ms', '', $contents, 1 ) ) : $contents;
	}
}
