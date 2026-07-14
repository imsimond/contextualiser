<?php
/**
 * Plugin Name:       Contextualiser
 * Plugin URI:
 * Description:       Generates a Markdown snapshot of the active WordPress codebase at /CONTEXT.md.
 * Version:           2026.07
 * Author:            Simon Dickson
 * Author URI:        https://simondickson.co.uk
 * Text Domain:       contextualiser
 *
 * @package           Contextualiser
 * License:           GPL v2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CONTEXTUALISER_VERSION', '2026.07' );

add_action( 'init', 'contextualiser_register_rewrite' );
add_filter( 'query_vars', 'contextualiser_register_query_var' );
add_action( 'template_redirect', 'contextualiser_maybe_render' );
register_activation_hook( __FILE__, 'contextualiser_activate' );
register_deactivation_hook( __FILE__, 'contextualiser_deactivate' );

/**
 * Register the endpoint before flushing rewrite rules on activation.
 */
function contextualiser_activate() {
	contextualiser_register_rewrite();
	flush_rewrite_rules();
}

/**
 * Remove the endpoint rewrite rule when the plugin is deactivated.
 */
function contextualiser_deactivate() {
	flush_rewrite_rules();
}

/**
 * Register the root CONTEXT.md rewrite rule.
 */
function contextualiser_register_rewrite() {
	add_rewrite_rule( '^CONTEXT\.md$', 'index.php?contextualiser_context=1', 'top' );
}

/**
 * Add the endpoint query variable to the public query vars.
 *
 * @param array $vars Registered query variables.
 * @return array
 */
function contextualiser_register_query_var( $vars ) {
	$vars[] = 'contextualiser_context';

	return $vars;
}

/**
 * Render the context document when the endpoint is requested.
 */
function contextualiser_maybe_render() {
	$is_context_request = '1' === get_query_var( 'contextualiser_context' );

	if ( ! $is_context_request && ! empty( $_SERVER['REQUEST_URI'] ) ) {
		$request_path       = untrailingslashit( wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) );
		$site_path          = untrailingslashit( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$is_context_request = ( $site_path ? $site_path : '' ) . '/CONTEXT.md' === $request_path;
	}

	if ( ! $is_context_request ) {
		return;
	}

	nocache_headers();
	header( 'Content-Type: text/markdown; charset=' . get_option( 'blog_charset', 'UTF-8' ) );
	header( 'X-Robots-Tag: noindex, nofollow' );

	echo wp_kses( contextualiser_render_markdown( contextualiser_collect_context() ), array() );
	exit;
}

/**
 * Collect all data used to build the Markdown context document.
 *
 * @return array
 */
function contextualiser_collect_context() {
	$theme   = wp_get_theme();
	$plugins = contextualiser_collect_plugins();

	return array(
		'core'         => array(
			'WordPress' => get_bloginfo( 'version' ),
			'PHP'       => PHP_VERSION,
		),
		'runtime'      => contextualiser_collect_runtime(),
		'wordpress'    => contextualiser_collect_wordpress(),
		'theme'        => contextualiser_collect_theme( $theme ),
		'plugins'      => $plugins,
		'dependencies' => contextualiser_collect_dependencies( $theme ),
		'tooling'      => contextualiser_collect_tooling( $theme, $plugins ),
		'database'     => contextualiser_collect_database(),
		'dropins'      => contextualiser_collect_dropins(),
		'git'          => contextualiser_collect_git(),
	);
}

/**
 * Collect PHP runtime information that affects application behavior.
 *
 * @return array
 */
function contextualiser_collect_runtime() {
	$extension_names = array( 'curl', 'gd', 'imagick', 'intl', 'mbstring', 'mysqli', 'openssl', 'pdo', 'zip', 'zlib' );
	$extensions      = array();

	foreach ( $extension_names as $extension_name ) {
		$extensions[] = $extension_name . ( extension_loaded( $extension_name ) ? ': loaded' : ': unavailable' );
	}

	$disabled_functions = array_filter( array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) ) );
	$process_functions  = array();

	foreach ( array( 'exec', 'proc_open', 'shell_exec' ) as $function_name ) {
		$process_functions[] = $function_name . ( function_exists( $function_name ) && ! in_array( $function_name, $disabled_functions, true ) ? ': available' : ': unavailable' );
	}

	return array(
		'PHP SAPI'           => PHP_SAPI,
		'Operating system'   => PHP_OS_FAMILY,
		'Server software'    => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'Unavailable',
		'PHP memory limit'   => ini_get( 'memory_limit' ),
		'Max execution time' => ini_get( 'max_execution_time' ) . ' seconds',
		'Upload limit'       => ini_get( 'upload_max_filesize' ),
		'POST limit'         => ini_get( 'post_max_size' ),
		'Extensions'         => implode( ', ', $extensions ),
		'Process functions'  => implode( ', ', $process_functions ),
	);
}

/**
 * Collect safe WordPress configuration indicators.
 *
 * @return array
 */
function contextualiser_collect_wordpress() {
	$permalink_structure = get_option( 'permalink_structure' );
	$environment_type    = defined( 'WP_ENVIRONMENT_TYPE' ) ? WP_ENVIRONMENT_TYPE : 'Unavailable';
	$timezone            = wp_timezone_string();

	if ( ! $timezone ) {
		$timezone = 'UTC';
	}

	return array(
		'Site URL'            => home_url( '/' ),
		'WordPress URL'       => site_url( '/' ),
		'Locale'              => get_locale(),
		'Timezone'            => $timezone,
		'Permalinks'          => $permalink_structure ? $permalink_structure : 'Plain',
		'Multisite'           => is_multisite() ? 'Yes' : 'No',
		'HTTPS'               => is_ssl() ? 'Yes' : 'No',
		'Environment'         => $environment_type,
		'WP_DEBUG'            => defined( 'WP_DEBUG' ) && WP_DEBUG ? 'Enabled' : 'Disabled',
		'WP_DEBUG_LOG'        => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ? 'Enabled' : 'Disabled',
		'WP_DEBUG_DISPLAY'    => defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ? 'Enabled' : 'Disabled',
		'SCRIPT_DEBUG'        => defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? 'Enabled' : 'Disabled',
		'WP_MEMORY_LIMIT'     => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : 'Unavailable',
		'WP_MAX_MEMORY_LIMIT' => defined( 'WP_MAX_MEMORY_LIMIT' ) ? WP_MAX_MEMORY_LIMIT : 'Unavailable',
		'DISABLE_WP_CRON'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'Enabled' : 'Disabled',
	);
}

/**
 * Collect metadata for the active theme.
 *
 * @param WP_Theme $theme Active theme object.
 * @return array
 */
function contextualiser_collect_theme( $theme ) {
	$theme_directory = $theme->get_stylesheet_directory();
	$template_files  = array();

	foreach ( array( 'front-page.php', 'home.php', 'single.php', 'page.php', 'archive.php', '404.php', 'functions.php' ) as $template_file ) {
		if ( is_file( trailingslashit( $theme_directory ) . $template_file ) ) {
			$template_files[] = $template_file;
		}
	}

	$theme_data = array(
		'Name'       => $theme->get( 'Name' ),
		'Version'    => $theme->get( 'Version' ),
		'Theme URI'  => $theme->get( 'ThemeURI' ),
		'Slug'       => $theme->get_stylesheet(),
		'Type'       => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? 'Block theme' : 'Classic or hybrid theme',
		'theme.json' => is_file( trailingslashit( $theme_directory ) . 'theme.json' ) ? 'Present' : 'Absent',
		'Templates'  => $template_files ? implode( ', ', $template_files ) : 'None detected',
	);

	if ( $theme->parent() ) {
		$parent               = $theme->parent();
		$theme_data['Parent'] = $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' );
	}

	return $theme_data;
}

/**
 * Collect common development and build files for active code folders.
 *
 * @param WP_Theme $theme Active theme object.
 * @param array    $plugins Active plugin metadata.
 * @return array
 */
function contextualiser_collect_tooling( $theme, $plugins ) {
	$directories = array( $theme->get_stylesheet_directory() );

	if ( $theme->parent() ) {
		$directories[] = $theme->parent()->get_stylesheet_directory();
	}

	foreach ( $plugins as $plugin ) {
		$directories[] = $plugin['Path'];
	}

	$tooling_files = array( 'composer.json', 'package.json', 'phpunit.xml', 'phpunit.xml.dist', 'phpcs.xml', 'phpcs.xml.dist', 'phpstan.neon', 'phpstan.neon.dist', 'webpack.config.js', 'vite.config.js' );
	$tooling       = array();

	foreach ( array_unique( $directories ) as $directory ) {
		foreach ( $tooling_files as $tooling_file ) {
			$tooling[] = array(
				'Folder'  => contextualiser_display_folder( $directory ),
				'File'    => $tooling_file,
				'Present' => is_file( trailingslashit( $directory ) . $tooling_file ) ? 'Yes' : 'No',
			);
		}

		foreach ( array( 'src', 'build', 'dist' ) as $directory_name ) {
			$tooling[] = array(
				'Folder'  => contextualiser_display_folder( $directory ),
				'File'    => $directory_name . '/',
				'Present' => is_dir( trailingslashit( $directory ) . $directory_name ) ? 'Yes' : 'No',
			);
		}
	}

	return array_values(
		array_filter(
			$tooling,
			static function ( $item ) {
				return 'Yes' === $item['Present'];
			}
		)
	);
}

/**
 * Collect database and object-cache indicators without connection details.
 *
 * @return array
 */
function contextualiser_collect_database() {
	global $wpdb;

	$database_server  = 'Unavailable';
	$database_version = 'Unavailable';
	if ( is_object( $wpdb ) && method_exists( $wpdb, 'db_server_info' ) ) {
		$database_server = $wpdb->db_server_info();
	}
	if ( is_object( $wpdb ) && method_exists( $wpdb, 'db_version' ) ) {
		$database_version = $wpdb->db_version();
	}

	return array(
		'Database server'       => $database_server,
		'Database version'      => $database_version,
		'Character set'         => is_object( $wpdb ) && ! empty( $wpdb->charset ) ? $wpdb->charset : 'Unavailable',
		'Collation'             => is_object( $wpdb ) && ! empty( $wpdb->collate ) ? $wpdb->collate : 'Unavailable',
		'External object cache' => function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ? 'Enabled' : 'Disabled',
	);
}

/**
 * Collect active drop-ins and must-use plugins.
 *
 * @return array
 */
function contextualiser_collect_dropins() {
	$dropins = array();

	foreach ( array( 'advanced-cache.php', 'db.php', 'maintenance.php', 'object-cache.php', 'sunrise.php' ) as $dropin ) {
		$dropin_path = trailingslashit( WP_CONTENT_DIR ) . $dropin;

		if ( is_file( $dropin_path ) ) {
			$dropins[] = array(
				'Type' => 'Drop-in',
				'File' => 'wp-content/' . $dropin,
			);
		}
	}

	if ( function_exists( 'wp_get_mu_plugins' ) ) {
		foreach ( wp_get_mu_plugins() as $mu_plugin ) {
			$dropins[] = array(
				'Type' => 'MU plugin',
				'File' => contextualiser_display_folder( $mu_plugin ),
			);
		}
	}

	return $dropins;
}

/**
 * Collect metadata for plugins listed in the active_plugins option.
 *
 * @return array
 */
function contextualiser_collect_plugins() {
	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$plugins = array();

	foreach ( (array) get_option( 'active_plugins', array() ) as $plugin_file ) {
		$absolute_file = trailingslashit( WP_PLUGIN_DIR ) . ltrim( $plugin_file, '/\\' );

		if ( ! is_file( $absolute_file ) ) {
			$plugins[] = array(
				'Name'       => $plugin_file,
				'Version'    => 'Unavailable',
				'Plugin URI' => '',
				'Path'       => dirname( $absolute_file ),
				'Folder'     => contextualiser_display_folder( dirname( $absolute_file ) ),
			);
			continue;
		}

		$data = get_plugin_data( $absolute_file, false, false );

		$data['Path']    = dirname( $absolute_file );
		$data['Folder']  = contextualiser_display_folder( dirname( $absolute_file ) );
		$data['Symlink'] = is_link( dirname( $absolute_file ) ) ? 'Yes' : 'No';

		$plugins[] = $data;
	}

	usort(
		$plugins,
		static function ( $left, $right ) {
			return strcasecmp( $left['Name'], $right['Name'] );
		}
	);

	return $plugins;
}

/**
 * Collect direct dependencies declared by active themes and plugins.
 *
 * @param WP_Theme $theme Active theme object.
 * @return array
 */
function contextualiser_collect_dependencies( $theme ) {
	$directories       = array( $theme->get_stylesheet_directory() );
	$theme_directories = $directories;

	if ( $theme->parent() ) {
		$directories[]       = $theme->parent()->get_stylesheet_directory();
		$theme_directories[] = $theme->parent()->get_stylesheet_directory();
	}

	foreach ( contextualiser_collect_plugins() as $plugin ) {
		$directories[] = $plugin['Path'];
	}

	$dependencies = array();

	foreach ( array_unique( $directories ) as $directory ) {
		foreach ( array( 'package.json', 'composer.json' ) as $manifest_name ) {
			$manifest_file = trailingslashit( $directory ) . $manifest_name;

			if ( ! is_file( $manifest_file ) ) {
				continue;
			}

			$data = wp_json_file_decode( $manifest_file, array( 'associative' => true ) );

			if ( ! is_array( $data ) ) {
				$dependencies[] = array(
					'Folder'     => contextualiser_dependency_folder( $directory, $theme_directories ),
					'File'       => $manifest_name,
					'Package'    => 'Invalid JSON',
					'Constraint' => '',
				);
				continue;
			}

			$sections = 'package.json' === $manifest_name
				? array( 'dependencies', 'devDependencies' )
				: array( 'require', 'require-dev' );

			foreach ( $sections as $section ) {
				foreach ( (array) ( $data[ $section ] ?? array() ) as $package => $constraint ) {
					$dependencies[] = array(
						'Folder'     => contextualiser_dependency_folder( $directory, $theme_directories ),
						'File'       => $manifest_name,
						'Package'    => $package,
						'Constraint' => is_scalar( $constraint ) ? (string) $constraint : 'Declared',
					);
				}
			}
		}
	}

	usort(
		$dependencies,
		static function ( $left, $right ) {
			return strcasecmp( $left['Package'] . $left['File'], $right['Package'] . $right['File'] );
		}
	);

	return $dependencies;
}

/**
 * Convert a dependency directory to its stable site-relative display value.
 *
 * @param string $directory Directory containing the manifest.
 * @param array  $theme_directories Active theme directories.
 * @return string
 */
function contextualiser_dependency_folder( $directory, $theme_directories ) {
	if ( in_array( $directory, $theme_directories, true ) ) {
		return 'wp-content/themes/' . basename( untrailingslashit( $directory ) );
	}

	return contextualiser_display_folder( $directory );
}

/**
 * Collect the latest Git commit for each relevant managed folder.
 *
 * @return array
 */
function contextualiser_collect_git() {
	$theme       = wp_get_theme();
	$directories = array( ABSPATH, $theme->get_stylesheet_directory() );

	foreach ( contextualiser_collect_plugins() as $plugin ) {
		$directories[] = $plugin['Path'];
	}

	$repositories = array();

	foreach ( array_unique( $directories ) as $directory ) {
		if ( ! function_exists( 'exec' ) ) {
			$git_result = contextualiser_execute_git_command( $directory );

			if ( false === $git_result ) {
				$git_result = contextualiser_read_git_head( $directory );

				if ( false === $git_result ) {
					continue;
				}
			}

			$output = $git_result['output'];
			$status = $git_result['status'];
		} else {
			$command = 'git -C ' . escapeshellarg( $directory ) . ' log -1 --format=%H%x1f%aI%x1f%an%x1f%s 2>/dev/null';
			$output  = array();
			$status  = 1;
			$execute = 'exec';
			$execute( $command, $output, $status );
		}

		if ( 0 !== $status || empty( $output[0] ) ) {
			$git_result = contextualiser_read_git_head( $directory );

			if ( false === $git_result ) {
				continue;
			}

			$output = $git_result['output'];
			$status = $git_result['status'];
		}

		$parts = explode( "\x1f", $output[0], 4 );
		if ( 4 !== count( $parts ) ) {
			continue;
		}

		$repositories[ realpath( $directory ) ] = array(
			'Folder'        => contextualiser_display_folder( $directory ),
			'Latest commit' => $parts[1],
			'Author'        => $parts[2],
			'Message'       => $parts[3],
			'Hash'          => $parts[0],
			'Branch'        => contextualiser_git_branch( $directory ),
			'Working tree'  => contextualiser_git_working_tree( $directory ),
		);
	}

	return array_values( $repositories );
}

/**
 * Resolve the current Git branch from HEAD without invoking a process.
 *
 * @param string $directory Directory to inspect.
 * @return string
 */
function contextualiser_git_branch( $directory ) {
	$git_directory = realpath( $directory ) . '/.git';

	if ( ! is_dir( $git_directory ) ) {
		return 'Unavailable';
	}

	$read = 'file_get_contents';
	$head = $read( $git_directory . '/HEAD' );

	if ( false === $head ) {
		return 'Unavailable';
	}

	$head = trim( $head );
	if ( 0 === strpos( $head, 'ref: refs/heads/' ) ) {
		return substr( $head, strlen( 'ref: refs/heads/' ) );
	}

	return 'Detached HEAD';
}

/**
 * Report whether a Git working tree has changes when Git can be executed.
 *
 * @param string $directory Directory to inspect.
 * @return string
 */
function contextualiser_git_working_tree( $directory ) {
	if ( ! function_exists( 'exec' ) ) {
		return 'Unavailable';
	}

	$command = 'git -C ' . escapeshellarg( $directory ) . ' status --porcelain 2>/dev/null';
	$output  = array();
	$status  = 1;
	$execute = 'exec';
	$execute( $command, $output, $status );

	if ( 0 !== $status ) {
		return 'Unavailable';
	}

	return empty( $output ) ? 'Clean' : 'Changed';
}

/**
 * Execute the Git query when exec() is unavailable.
 *
 * @param string $directory Directory to inspect.
 * @return array|false
 */
function contextualiser_execute_git_command( $directory ) {
	if ( ! function_exists( 'proc_open' ) || ! function_exists( 'proc_close' ) ) {
		return false;
	}

	$command     = 'git -C ' . escapeshellarg( $directory ) . ' log -1 --format=%H%x1f%aI%x1f%an%x1f%s 2>/dev/null';
	$descriptors = array(
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$open        = 'proc_open';
	$process     = $open( $command, $descriptors, $pipes );

	if ( ! is_resource( $process ) ) {
		return false;
	}

	$output = array( trim( stream_get_contents( $pipes[1] ) ) );

	$close  = 'proc_close';
	$status = $close( $process );

	return array(
		'output' => $output,
		'status' => $status,
	);
}

/**
 * Read the HEAD commit directly when process execution is unavailable.
 *
 * @param string $directory Directory to inspect.
 * @return array|false
 */
function contextualiser_read_git_head( $directory ) {
	$git_directory = realpath( $directory ) . '/.git';

	if ( ! is_dir( $git_directory ) ) {
		return false;
	}

	$read = 'file_get_contents';
	$head = $read( $git_directory . '/HEAD' );

	if ( false === $head ) {
		return false;
	}

	$head = trim( $head );
	if ( 0 === strpos( $head, 'ref: ' ) ) {
		$ref       = substr( $head, 5 );
		$commit_id = $read( $git_directory . '/' . $ref );

		if ( false === $commit_id ) {
			$packed_refs = $read( $git_directory . '/packed-refs' );

			if ( false === $packed_refs ) {
				return false;
			}

			$commit_id = '';
			foreach ( explode( "\n", $packed_refs ) as $packed_ref ) {
				if ( preg_match( '/^([a-f0-9]{40}) ' . preg_quote( $ref, '/' ) . '$/', trim( $packed_ref ), $matches ) ) {
					$commit_id = $matches[1];
					break;
				}
			}
		}
	} else {
		$commit_id = $head;
	}

	$commit_id = trim( $commit_id );
	if ( ! preg_match( '/^[a-f0-9]{40}$/', $commit_id ) ) {
		return false;
	}

	$object_file = $git_directory . '/objects/' . substr( $commit_id, 0, 2 ) . '/' . substr( $commit_id, 2 );
	$object_data = $read( $object_file );

	if ( false === $object_data || ! function_exists( 'gzuncompress' ) ) {
		return false;
	}

	$commit = gzuncompress( $object_data );
	if ( false === $commit ) {
		return false;
	}

	if ( ! preg_match( '/^author (.+) <[^>]+> (\d+) ([+-]\d{4})$/m', $commit, $author_match ) ) {
		return false;
	}

	$commit_date = new DateTimeImmutable( '@' . $author_match[2] );
	$commit_date = $commit_date->setTimezone( new DateTimeZone( $author_match[3] ) );
	$message     = preg_split( '/\R\R/', $commit, 2 );
	$message     = isset( $message[1] ) ? trim( $message[1] ) : '';
	$message     = strtok( $message, "\r\n" );

	return array(
		'output' => array( $commit_id . "\x1f" . $commit_date->format( DATE_ATOM ) . "\x1f" . $author_match[1] . "\x1f" . $message ),
		'status' => 0,
	);
}

/**
 * Convert an internal path to a site-relative display value.
 *
 * @param string $directory Directory to display.
 * @return string
 */
function contextualiser_display_folder( $directory ) {
	$root = untrailingslashit( realpath( ABSPATH ) );
	$path = realpath( $directory );

	if ( $path && 0 === strpos( $path, $root ) ) {
		$relative_path = ltrim( substr( $path, strlen( $root ) ), '/\\' );

		return $relative_path ? $relative_path : '/';
	}

	return basename( $directory );
}

/**
 * Escape a value for use in a Markdown table cell.
 *
 * @param mixed $value Value to escape.
 * @return string
 */
function contextualiser_markdown_cell( $value ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	$value = str_replace( array( '|', "\r", "\n" ), array( '\\|', '', ' ' ), $value );

	return $value ? $value : 'Unavailable';
}

/**
 * Render a Markdown table.
 *
 * @param array $headers Table headings.
 * @param array $rows Table rows.
 * @return string
 */
function contextualiser_markdown_table( $headers, $rows ) {
	$markdown  = '| ' . implode( ' | ', array_map( 'contextualiser_markdown_cell', $headers ) ) . " |\n";
	$markdown .= '| ' . implode( ' | ', array_fill( 0, count( $headers ), '---' ) ) . " |\n";

	foreach ( $rows as $row ) {
		$markdown .= '| ' . implode( ' | ', array_map( 'contextualiser_markdown_cell', $row ) ) . " |\n";
	}

	return $markdown;
}

/**
 * Render the complete context snapshot as Markdown.
 *
 * @param array $context Collected context data.
 * @return string
 */
function contextualiser_render_markdown( $context ) {
	$markdown  = "# WordPress Context\n\n";
	$markdown .= "## Core\n\n" . contextualiser_markdown_table( array( 'Component', 'Version' ), array( array( 'WordPress', $context['core']['WordPress'] ), array( 'PHP', $context['core']['PHP'] ) ) ) . "\n";

	$runtime_rows = array();
	foreach ( $context['runtime'] as $component => $value ) {
		$runtime_rows[] = array( $component, $value );
	}
	$markdown .= "## Runtime\n\n" . contextualiser_markdown_table( array( 'Component', 'Value' ), $runtime_rows ) . "\n";

	$wordpress_rows = array();
	foreach ( $context['wordpress'] as $setting => $value ) {
		$wordpress_rows[] = array( $setting, $value );
	}
	$markdown .= "## WordPress\n\n" . contextualiser_markdown_table( array( 'Setting', 'Value' ), $wordpress_rows ) . "\n";

	$markdown .= "## Active Theme\n\n" . contextualiser_markdown_table( array( 'Name', 'Version', 'Theme URI', 'Slug', 'Type', 'theme.json', 'Templates', 'Parent' ), array( array( $context['theme']['Name'], $context['theme']['Version'], $context['theme']['Theme URI'], $context['theme']['Slug'], $context['theme']['Type'], $context['theme']['theme.json'], $context['theme']['Templates'], $context['theme']['Parent'] ?? '' ) ) ) . "\n";

	$plugin_rows = array();
	foreach ( $context['plugins'] as $plugin ) {
		$plugin_rows[] = array( $plugin['Name'], $plugin['Version'], $plugin['PluginURI'] ?? $plugin['Plugin URI'] ?? '', $plugin['Folder'], $plugin['Symlink'] ?? 'No', $plugin['RequiresWP'] ?? '', $plugin['RequiresPHP'] ?? '', $plugin['RequiresPlugins'] ?? '' );
	}
	$markdown .= "## Active Plugins\n\n" . ( $plugin_rows ? contextualiser_markdown_table( array( 'Name', 'Version', 'Plugin URI', 'Folder', 'Symlink', 'Requires WP', 'Requires PHP', 'Requires Plugins' ), $plugin_rows ) : "None detected.\n" ) . "\n";

	$dependency_rows = array();
	foreach ( $context['dependencies'] as $dependency ) {
		$dependency_rows[] = array( $dependency['Folder'], $dependency['File'], $dependency['Package'], $dependency['Constraint'] );
	}
	$markdown .= "## Declared Dependencies\n\n" . ( $dependency_rows ? contextualiser_markdown_table( array( 'Folder', 'Manifest', 'Package', 'Constraint' ), $dependency_rows ) : "None detected.\n" ) . "\n";

	$tooling_rows = array();
	foreach ( $context['tooling'] as $tooling ) {
		$tooling_rows[] = array( $tooling['Folder'], $tooling['File'], $tooling['Present'] );
	}
	$markdown .= "## Tooling\n\n" . ( $tooling_rows ? contextualiser_markdown_table( array( 'Folder', 'File', 'Present' ), $tooling_rows ) : "None detected.\n" ) . "\n";

	$database_rows = array();
	foreach ( $context['database'] as $setting => $value ) {
		$database_rows[] = array( $setting, $value );
	}
	$markdown .= "## Database and Cache\n\n" . contextualiser_markdown_table( array( 'Component', 'Value' ), $database_rows ) . "\n";

	$dropin_rows = array();
	foreach ( $context['dropins'] as $dropin ) {
		$dropin_rows[] = array( $dropin['Type'], $dropin['File'] );
	}
	$markdown .= "## Drop-ins and MU Plugins\n\n" . ( $dropin_rows ? contextualiser_markdown_table( array( 'Type', 'File' ), $dropin_rows ) : "None detected.\n" ) . "\n";

	$git_rows = array();
	foreach ( $context['git'] as $repository ) {
		$git_rows[] = array( $repository['Folder'], $repository['Latest commit'], $repository['Author'], $repository['Message'], $repository['Hash'], $repository['Branch'], $repository['Working tree'] );
	}
	$markdown .= "## Git\n\n" . ( $git_rows ? contextualiser_markdown_table( array( 'Folder', 'Latest commit', 'Author', 'Message', 'Hash', 'Branch', 'Working tree' ), $git_rows ) : "No Git repositories detected.\n" );

	return $markdown;
}
