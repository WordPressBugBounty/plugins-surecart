<?php

namespace SureCart\MCP;

/**
 * A one-click Claude Desktop extension (.mcpb) for this store.
 *
 * The bundle is built per site so the store address and username arrive filled in; Claude Desktop
 * asks only for the application password and keeps it in the system keychain. Its server is a
 * dependency-free relay that runs on Claude Desktop's own Node.js, so nothing else is installed.
 */
class DesktopExtension {
	/**
	 * The admin-post action.
	 *
	 * @var string
	 */
	const ACTION = 'sc_download_mcp_extension';

	/**
	 * Register the download handler.
	 *
	 * @return void
	 */
	public function bootstrap(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'download' ) );
	}

	/**
	 * Where the shipped relay and icon live.
	 *
	 * @return string
	 */
	public function directory(): string {
		return trailingslashit( plugin_dir_path( SURECART_PLUGIN_FILE ) ) . 'mcp-extension';
	}

	/**
	 * Whether this server can build the bundle.
	 *
	 * @return bool
	 */
	public function available(): bool {
		return class_exists( '\ZipArchive' )
			&& is_readable( $this->directory() . '/server/index.js' )
			&& is_readable( $this->directory() . '/server/relay.js' );
	}

	/**
	 * A nonce'd link to the download.
	 *
	 * @return string
	 */
	public function url(): string {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * The bundle's file name, unique per store so two stores can be installed side by side.
	 *
	 * @return string
	 */
	public function filename(): string {
		return 'surecart-' . sanitize_title( $this->host() ) . '.mcpb';
	}

	/**
	 * The store's domain, which tells two installed stores apart where their names may not.
	 *
	 * @return string
	 */
	protected function host(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * The MCPB manifest for this store and user.
	 *
	 * @param \WP_User $user The user the extension signs in as.
	 * @return array
	 */
	public function manifest( \WP_User $user ): array {
		return array(
			'manifest_version' => '0.3',
			'name'             => basename( $this->filename(), '.mcpb' ),
			/* translators: %s: store domain, e.g. "example.com". */
			'display_name'     => sprintf( __( 'SureCart (%s)', 'surecart' ), $this->host() ),
			'version'          => (string) \SureCart::plugin()->version(),
			/* translators: %s: store domain, e.g. "example.com". */
			'description'      => sprintf( __( 'Ask about and manage your store at %s: products, orders, customers, subscriptions and pages.', 'surecart' ), $this->host() ),
			'author'           => array(
				'name' => 'SureCart',
				'url'  => 'https://surecart.com',
			),
			'homepage'         => home_url(),
			'icon'             => 'icon.png',
			'server'           => array(
				'type'        => 'node',
				'entry_point' => 'server/index.js',
				'mcp_config'  => array(
					'command' => 'node',
					'args'    => array( '${__dirname}/server/index.js' ),
					'env'     => array(
						'SURECART_MCP_URL'      => '${user_config.store_url}',
						'SURECART_USERNAME'     => '${user_config.username}',
						'SURECART_APP_PASSWORD' => '${user_config.app_password}',
					),
				),
			),
			'tools_generated'  => true,
			'compatibility'    => array(
				'platforms' => array( 'darwin', 'win32', 'linux' ),
				'runtimes'  => array( 'node' => '>=18.0.0' ),
			),
			'user_config'      => array(
				'app_password' => array(
					'type'        => 'string',
					'title'       => __( 'Application password', 'surecart' ),
					'description' => __( 'The password you created in SureCart → Settings → AI Assistants.', 'surecart' ),
					'sensitive'   => true,
					'required'    => true,
				),
				'username'     => array(
					'type'        => 'string',
					'title'       => __( 'WordPress username', 'surecart' ),
					'description' => __( 'The user the application password belongs to.', 'surecart' ),
					'default'     => $user->user_login,
					'required'    => true,
				),
				'store_url'    => array(
					'type'        => 'string',
					'title'       => __( 'Store connection address', 'surecart' ),
					'description' => __( 'Filled in for your store. Change it only if your site address changes.', 'surecart' ),
					'default'     => rest_url( 'mcp/mcp-adapter-default-server' ),
					'required'    => true,
				),
			),
		);
	}

	/**
	 * Build the bundle for a user.
	 *
	 * @param \WP_User $user The user the extension signs in as.
	 * @return string|\WP_Error The bundle's path.
	 */
	public function build( \WP_User $user ) {
		$file  = wp_tempnam( $this->filename() );
		$zip   = new \ZipArchive();
		$error = new \WP_Error( 'mcp_extension_failed', __( 'Could not create the Claude Desktop extension.', 'surecart' ) );

		if ( true !== $zip->open( $file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $file );
			return $error;
		}

		$added = $zip->addFromString( 'manifest.json', wp_json_encode( $this->manifest( $user ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) )
			&& $zip->addFile( $this->directory() . '/server/index.js', 'server/index.js' )
			&& $zip->addFile( $this->directory() . '/server/relay.js', 'server/relay.js' )
			&& $zip->addFile( $this->directory() . '/icon.png', 'icon.png' );

		// The archive is only written on close, so that is where a full disk or unreadable file surfaces.
		if ( ! $added || ! $zip->close() ) {
			wp_delete_file( $file );
			return $error;
		}

		return $file;
	}

	/**
	 * Stream the bundle for the current user.
	 *
	 * @return void
	 */
	public function download() {
		check_admin_referer( self::ACTION );

		if ( ! current_user_can( 'manage_sc_account_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to download this extension.', 'surecart' ), '', array( 'response' => 403 ) );
		}

		if ( ! $this->available() ) {
			wp_die( esc_html__( 'The extension cannot be packaged on this server. The PHP zip extension is required.', 'surecart' ), '', array( 'response' => 500 ) );
		}

		$file = $this->build( wp_get_current_user() );

		if ( is_wp_error( $file ) ) {
			wp_die( esc_html( $file->get_error_message() ), '', array( 'response' => 500 ) );
		}

		// A download cancelled mid-stream ends the request before the line after readfile() runs.
		register_shutdown_function( 'wp_delete_file', $file );

		// Buffered output (notices, compression) would corrupt the binary and its Content-Length.
		while ( ob_get_level() ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $this->filename() . '"' );
		header( 'Content-Length: ' . filesize( $file ) );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
