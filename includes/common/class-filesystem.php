<?php
namespace jb\common;

use WP_Filesystem_Direct;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'jb\common\Filesystem' ) ) {

	/**
	 * Class Filesystem
	 *
	 * @package jb\common
	 */
	class Filesystem {

		/**
		 * @var array
		 *
		 * @since 1.0
		 */
		public $upload_dir = array();

		/**
		 * @var array
		 *
		 * @since 1.0
		 */
		public $upload_url = array();

		/**
		 * @var string
		 *
		 * @since 1.0
		 */
		public $temp_upload_dir = '';

		/**
		 * @var string
		 *
		 * @since 1.0
		 */
		public $temp_upload_url = '';

		/**
		 * Filesystem constructor.
		 */
		public function __construct() {
			$this->init_paths();
		}

		/**
		 * Init uploading URL and directory
		 *
		 * @since 1.0
		 */
		public function init_paths() {
			$this->temp_upload_dir = $this->get_upload_dir( 'jobboardwp/temp' );
			$this->temp_upload_url = $this->get_upload_url( 'jobboardwp/temp' );
		}

		/**
		 * Get the WordPress Filesystem instance for JobBoardWP file operations.
		 *
		 * JobBoardWP works only with local files (uploads directory, templates), where PHP already writes files
		 * directly (`wp_handle_upload()`, `wp_mkdir_p()`, `copy()` don't use the FTP/SSH transports). So the
		 * `WP_Filesystem_Direct` class is always used here, regardless of the `FS_METHOD` and the site's
		 * `get_filesystem_method()` result. Using FTPext/SSH2 for front-end requests would require credentials
		 * (`request_filesystem_credentials()` prints the credentials form) and FTP-relative paths, which leads
		 * to broken uploads and fatal errors on hosts where the filesystem method is not "direct".
		 *
		 * The global `$wp_filesystem` is reused only if it is already a direct instance, and it's never replaced,
		 * so the WordPress core and other plugins keep their own filesystem method.
		 *
		 * @since 1.3.8
		 *
		 * @return WP_Filesystem_Direct
		 */
		public static function get_wp_filesystem() {
			static $filesystem = null;

			if ( null !== $filesystem ) {
				return $filesystem;
			}

			global $wp_filesystem;
			if ( $wp_filesystem instanceof WP_Filesystem_Direct ) {
				$filesystem = $wp_filesystem;
				return $filesystem;
			}

			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

			// Same defaults as in `WP_Filesystem()`. Required by `WP_Filesystem_Direct::put_contents()`, `copy()` and `mkdir()`.
			if ( ! defined( 'FS_CHMOD_DIR' ) ) {
				define( 'FS_CHMOD_DIR', ( fileperms( ABSPATH ) & 0777 | 0755 ) );
			}
			if ( ! defined( 'FS_CHMOD_FILE' ) ) {
				define( 'FS_CHMOD_FILE', ( fileperms( ABSPATH . 'index.php' ) & 0777 | 0644 ) );
			}

			$filesystem = new WP_Filesystem_Direct( null );
			return $filesystem;
		}

		/**
		 * Remove all files, which are older than 24 hours
		 *
		 * @since 1.0
		 */
		public function clear_temp_dir() {
			$filesystem = self::get_wp_filesystem();

			/**
			 * Filters the maximum file age in the temp folder. By default, it's 24 hours.
			 *
			 * @since 1.0
			 * @hook jb_filesystem_max_file_age
			 *
			 * @param {int} $file_age Temp file age in seconds.
			 *
			 * @return {int} Temp file age in seconds.
			 */
			$file_age = apply_filters( 'jb_filesystem_max_file_age', 24 * 3600 ); // Temp file age in seconds

			if ( ! $filesystem->is_dir( $this->temp_upload_dir ) ) {
				return;
			}

			// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
			$dir = @opendir( $this->temp_upload_dir );
			if ( ! $dir ) {
				return;
			}

			// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- reading folder's content here
			while ( false !== ( $file = readdir( $dir ) ) ) {
				if ( '.' === $file || '..' === $file ) {
					continue;
				}

				$filepath = wp_normalize_path( $this->temp_upload_dir . DIRECTORY_SEPARATOR . $file );

				// Remove temp file if it is older than the max age and is not the current file
				if ( $filesystem->mtime( $filepath ) < time() - $file_age ) {
					$filesystem->delete( $filepath );
				}
			}

			@closedir( $dir );
			// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged
		}

		/**
		 * Get upload dir of plugin
		 *
		 * @param string   $dir
		 * @param int|null $blog_id
		 *
		 * @return string
		 *
		 * @since 1.0
		 */
		public function get_upload_dir( $dir = '', $blog_id = null ) {
			$filesystem = self::get_wp_filesystem();

			if ( ! $blog_id ) {
				$blog_id = get_current_blog_id();
			} elseif ( is_multisite() ) {
				switch_to_blog( $blog_id );
			}

			if ( empty( $this->upload_dir[ $blog_id ] ) ) {
				$uploads = wp_upload_dir();
				if ( ! empty( $uploads['error'] ) ) {
					return '';
				}

				$this->upload_dir[ $blog_id ] = $uploads['basedir'];
			}

			$upload_dir = wp_normalize_path( trailingslashit( $this->upload_dir[ $blog_id ] ) . untrailingslashit( $dir ) );

			if ( ! $filesystem->is_dir( $upload_dir ) ) {
				wp_mkdir_p( $upload_dir );
			}

			if ( is_multisite() ) {
				restore_current_blog();
			}

			//return dir path
			return $upload_dir;
		}

		/**
		 * Get upload url of plugin
		 *
		 * @param string $url
		 * @param int|null $blog_id
		 *
		 * @return string
		 *
		 * @since 1.0
		 */
		public function get_upload_url( $url = '', $blog_id = null ) {
			if ( ! $blog_id ) {
				$blog_id = get_current_blog_id();
			} elseif ( is_multisite() ) {
				switch_to_blog( $blog_id );
			}

			if ( empty( $this->upload_url[ $blog_id ] ) ) {
				$uploads = wp_upload_dir();
				if ( ! empty( $uploads['error'] ) ) {
					return '';
				}

				$this->upload_url[ $blog_id ] = $uploads['baseurl'];
			}

			$upload_url = trailingslashit( $this->upload_url[ $blog_id ] ) . untrailingslashit( $url );

			if ( is_multisite() ) {
				restore_current_blog();
			}

			//return dir path
			return $upload_url;
		}

		/**
		 * Format Bytes
		 *
		 * @param int $size
		 * @param int $precision
		 *
		 * @return string
		 *
		 * @since 1.0
		 */
		public function format_bytes( $size, $precision = 1 ) {
			if ( is_numeric( $size ) ) {
				$base     = log( $size, 1024 );
				$suffixes = array( '', 'kb', 'MB', 'GB', 'TB' );

				$computed_size = round( 1024 ** ( $base - floor( $base ) ), $precision );
				$unit          = $suffixes[ absint( floor( $base ) ) ];

				return $computed_size . ' ' . $unit;
			}

			return '';
		}
	}
}
