<?php
/**
 * Self-hosted updates from GitHub Releases.
 *
 * WordPress only knows how to update plugins it installed from wordpress.org.
 * This class teaches it about a GitHub repository instead: it reads the latest
 * release, compares the tag with the installed version, and hands WordPress a
 * download URL so the normal "Update now" button works.
 *
 * Switch it on by adding the repository to wp-config.php:
 *
 *     define( 'DUTYSCHED_UPDATE_REPO', 'your-name/duty-schedule-board' );
 *
 * or with a filter in a theme / mu-plugin:
 *
 *     add_filter( 'dutysched_update_repo', fn() => 'your-name/duty-schedule-board' );
 *
 * With no repository configured nothing is hooked at all.
 *
 * NOTE: if this plugin is ever published on wordpress.org, delete this file and
 * its require in duty-schedule-board.php — plugins in the directory must not
 * override their own updates.
 *
 * @package duty-schedule-board
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Duty_Sched_Updater {

	/** Cached release information. */
	const TRANSIENT = 'dutysched_release_info';

	/** How long a successful lookup is cached. */
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/** How long a failed lookup is cached, so a rate limit does not hammer the API. */
	const ERROR_TTL = 1 * HOUR_IN_SECONDS;

	/**
	 * Hook everything up, but only when a repository is configured.
	 */
	public static function init() {
		if ( '' === self::repo() ) {
			return;
		}

		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_source_dir' ), 10, 4 );
		add_filter( 'http_request_args', array( __CLASS__, 'add_auth_header' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush_after_update' ), 10, 2 );
		add_action( 'dutysched_flush_update_cache', array( __CLASS__, 'flush' ) );
	}

	/**
	 * The configured repository as "owner/name".
	 *
	 * @return string Empty string when updates are not configured.
	 */
	public static function repo() {
		$repo = defined( 'DUTYSCHED_UPDATE_REPO' ) ? DUTYSCHED_UPDATE_REPO : '';

		/**
		 * Filter the GitHub repository used for updates.
		 *
		 * @param string $repo "owner/name", or a full GitHub URL.
		 */
		$repo = (string) apply_filters( 'dutysched_update_repo', $repo );
		$repo = trim( $repo );

		if ( '' === $repo ) {
			return '';
		}

		// Accept a full URL as well as owner/name.
		if ( false !== strpos( $repo, 'github.com' ) ) {
			$path = wp_parse_url( $repo, PHP_URL_PATH );
			$repo = trim( (string) $path, '/' );
			$repo = preg_replace( '/\.git$/', '', $repo );
		}

		return preg_match( '#^[\w.-]+/[\w.-]+$#', $repo ) ? $repo : '';
	}

	/**
	 * Personal access token, for private repositories.
	 *
	 * @return string
	 */
	private static function token() {
		$token = defined( 'DUTYSCHED_UPDATE_TOKEN' ) ? DUTYSCHED_UPDATE_TOKEN : '';

		/**
		 * Filter the GitHub token used for update checks.
		 *
		 * @param string $token Personal access token.
		 */
		return (string) apply_filters( 'dutysched_update_token', $token );
	}

	/**
	 * plugin_basename() of this plugin, e.g. duty-schedule-board/duty-schedule-board.php.
	 *
	 * @return string
	 */
	private static function basename() {
		return plugin_basename( DUTYSCHED_PLUGIN_FILE );
	}

	/**
	 * Directory name of this plugin.
	 *
	 * @return string
	 */
	private static function slug() {
		return dirname( self::basename() );
	}

	/**
	 * Latest release information, cached.
	 *
	 * @param bool $force Ignore the cache.
	 * @return array|false array( version, download_url, html_url, changelog, published_at )
	 */
	public static function get_release( $force = false ) {
		if ( ! $force ) {
			$cached = get_site_transient( self::TRANSIENT );
			if ( is_array( $cached ) ) {
				return isset( $cached['version'] ) ? $cached : false;
			}
		}

		$url = sprintf( 'https://api.github.com/repos/%s/releases/latest', self::repo() );

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 12,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'DutyScheduleBoard/' . DUTYSCHED_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			// Remember the failure briefly so a rate limit does not cause a request per page load.
			set_site_transient( self::TRANSIENT, array( 'error' => 1 ), self::ERROR_TTL );
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || empty( $body['tag_name'] ) ) {
			set_site_transient( self::TRANSIENT, array( 'error' => 1 ), self::ERROR_TTL );
			return false;
		}

		// Prefer a built zip attached to the release; fall back to the source archive.
		$download = isset( $body['zipball_url'] ) ? (string) $body['zipball_url'] : '';

		if ( ! empty( $body['assets'] ) && is_array( $body['assets'] ) ) {
			foreach ( $body['assets'] as $asset ) {
				if ( isset( $asset['name'], $asset['browser_download_url'] ) && '.zip' === substr( $asset['name'], -4 ) ) {
					$download = (string) $asset['browser_download_url'];
					break;
				}
			}
		}

		$release = array(
			'version'      => ltrim( (string) $body['tag_name'], 'vV' ),
			'download_url' => $download,
			'html_url'     => isset( $body['html_url'] ) ? (string) $body['html_url'] : '',
			'changelog'    => isset( $body['body'] ) ? (string) $body['body'] : '',
			'published_at' => isset( $body['published_at'] ) ? (string) $body['published_at'] : '',
		);

		set_site_transient( self::TRANSIENT, $release, self::CACHE_TTL );

		return $release;
	}

	/**
	 * Whether a newer release exists.
	 *
	 * @param array $release Release info.
	 * @return bool
	 */
	private static function is_newer( $release ) {
		return ! empty( $release['version'] )
			&& ! empty( $release['download_url'] )
			&& version_compare( $release['version'], DUTYSCHED_VERSION, '>' );
	}

	/**
	 * Add this plugin to the list of available updates.
	 *
	 * @param object $transient The update_plugins transient.
	 * @return object
	 */
	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$release = self::get_release();
		$file    = self::basename();

		if ( ! $release || ! self::is_newer( $release ) ) {
			// Make sure a stale entry does not linger after updating.
			if ( isset( $transient->response[ $file ] ) ) {
				unset( $transient->response[ $file ] );
			}
			return $transient;
		}

		$item = array(
			'id'          => 'github.com/' . self::repo(),
			'slug'        => self::slug(),
			'plugin'      => $file,
			'new_version' => $release['version'],
			'url'         => $release['html_url'],
			'package'     => $release['download_url'],
			'icons'       => array(),
			'banners'     => array(),
			'tested'      => '',
			'requires_php' => '7.4',
		);

		$transient->response[ $file ] = (object) $item;

		return $transient;
	}

	/**
	 * Fill the "View details" modal.
	 *
	 * @param false|object|array $result The result object or array.
	 * @param string             $action The API action being performed.
	 * @param object             $args   Request arguments.
	 * @return false|object|array
	 */
	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}
		if ( ! isset( $args->slug ) || self::slug() !== $args->slug ) {
			return $result;
		}

		$release = self::get_release();
		if ( ! $release ) {
			return $result;
		}

		$changelog = trim( $release['changelog'] );

		return (object) array(
			'name'          => 'Duty Schedule Board',
			'slug'          => self::slug(),
			'version'       => $release['version'],
			'requires'      => '5.8',
			'requires_php'  => '7.4',
			'homepage'      => $release['html_url'],
			'download_link' => $release['download_url'],
			'last_updated'  => $release['published_at'],
			'sections'      => array(
				'description' => esc_html__( 'Register who is on duty each day and show it with a shortcode.', 'duty-schedule-board' ),
				'changelog'   => '' === $changelog
					? esc_html__( 'No release notes.', 'duty-schedule-board' )
					: wpautop( wp_kses_post( $changelog ) ),
			),
		);
	}

	/**
	 * GitHub archives extract as "repo-name-tag"; WordPress needs the plugin folder name.
	 *
	 * @param string      $source        Path of the extracted folder.
	 * @param string      $remote_source Path of the download.
	 * @param WP_Upgrader $upgrader      Upgrader instance.
	 * @param array       $hook_extra    Extra arguments.
	 * @return string|WP_Error
	 */
	public static function fix_source_dir( $source, $remote_source, $upgrader = null, $hook_extra = array() ) {
		global $wp_filesystem;

		if ( ! isset( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] ) {
			return $source;
		}
		if ( ! $wp_filesystem ) {
			return $source;
		}

		$desired = trailingslashit( $remote_source ) . self::slug();

		if ( untrailingslashit( $source ) === $desired ) {
			return $source;
		}

		if ( $wp_filesystem->move( $source, $desired, true ) ) {
			return trailingslashit( $desired );
		}

		return new WP_Error(
			'dutysched_rename_failed',
			esc_html__( 'Could not rename the downloaded folder.', 'duty-schedule-board' )
		);
	}

	/**
	 * Authenticate GitHub requests when a token is configured (private repositories).
	 *
	 * @param array  $args HTTP request arguments.
	 * @param string $url  Request URL.
	 * @return array
	 */
	public static function add_auth_header( $args, $url ) {
		$token = self::token();

		if ( '' === $token ) {
			return $args;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! in_array( $host, array( 'api.github.com', 'github.com', 'codeload.github.com' ), true ) ) {
			return $args;
		}

		if ( false === strpos( $url, self::repo() ) ) {
			return $args;
		}

		$args['headers'] = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
		$args['headers']['Authorization'] = 'Bearer ' . $token;

		// Release assets of a private repository are only served as raw bytes.
		if ( 'api.github.com' === $host && false !== strpos( $url, '/releases/assets/' ) ) {
			$args['headers']['Accept'] = 'application/octet-stream';
		}

		return $args;
	}

	/**
	 * Drop the cache after this plugin is updated.
	 *
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @param array       $data     Update data.
	 */
	public static function flush_after_update( $upgrader, $data ) {
		if ( ! isset( $data['action'], $data['type'] ) || 'update' !== $data['action'] || 'plugin' !== $data['type'] ) {
			return;
		}
		if ( isset( $data['plugins'] ) && ! in_array( self::basename(), (array) $data['plugins'], true ) ) {
			return;
		}

		self::flush();
	}

	/**
	 * Forget the cached release.
	 */
	public static function flush() {
		delete_site_transient( self::TRANSIENT );
	}
}
