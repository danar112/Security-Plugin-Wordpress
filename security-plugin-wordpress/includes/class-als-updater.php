<?php
/**
 * GitHub release update checker for the plugin.
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrates GitHub Releases with the native WordPress update screen.
 */
class ALS_Updater {

	/**
	 * GitHub repository in "owner/repo" format.
	 */
	const REPO = 'danar112/Security-Plugin-Wordpress';

	/**
	 * Plugin slug.
	 */
	const SLUG = 'security-plugin-wordpress';

	/**
	 * Transient key holding the cached release data.
	 */
	const CACHE_KEY = 'als_github_release';

	/**
	 * How long a successful GitHub response is cached.
	 */
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * How long a failed GitHub response is cached.
	 */
	const ERROR_TTL = 30 * MINUTE_IN_SECONDS;

	/**
	 * In-request cache of the release data.
	 *
	 * @var array<string,mixed>|null|false
	 */
	private static $release_cache = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 10, 3 );
	}

	/**
	 * Latest release data from GitHub (cached).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get_release() {
		if ( false !== self::$release_cache ) {
			return is_array( self::$release_cache ) ? self::$release_cache : null;
		}

		$cached = get_site_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && array_key_exists( 'release', $cached ) ) {
			self::$release_cache = is_array( $cached['release'] ) ? $cached['release'] : null;
			return self::$release_cache;
		}

		$url      = 'https://api.github.com/repos/' . self::REPO . '/releases/latest';
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 6,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Security-Plugin-Wordpress/' . ALS_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			self::$release_cache = null;
			set_site_transient(
				self::CACHE_KEY,
				array( 'release' => null ),
				self::ERROR_TTL
			);
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
			self::$release_cache = null;
			set_site_transient(
				self::CACHE_KEY,
				array( 'release' => null ),
				self::ERROR_TTL
			);
			return null;
		}

		$assets = array();
		if ( isset( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				if ( ! is_array( $asset ) || empty( $asset['name'] ) || empty( $asset['browser_download_url'] ) ) {
					continue;
				}

				$assets[] = array(
					'name'                 => sanitize_file_name( (string) $asset['name'] ),
					'browser_download_url' => esc_url_raw( (string) $asset['browser_download_url'] ),
				);
			}
		}

		$release = array(
			'tag_name'     => sanitize_text_field( (string) $data['tag_name'] ),
			'html_url'     => isset( $data['html_url'] ) ? esc_url_raw( (string) $data['html_url'] ) : '',
			'body'         => isset( $data['body'] ) ? wp_kses_post( (string) $data['body'] ) : '',
			'published_at' => isset( $data['published_at'] ) ? sanitize_text_field( (string) $data['published_at'] ) : '',
			'assets'       => $assets,
		);

		self::$release_cache = $release;
		set_site_transient(
			self::CACHE_KEY,
			array( 'release' => $release ),
			self::CACHE_TTL
		);

		return $release;
	}

	/**
	 * Convert the release tag into a plain version number.
	 *
	 * @param array<string,mixed> $release Release data.
	 * @return string
	 */
	private static function release_version( $release ) {
		if ( empty( $release['tag_name'] ) || ! is_string( $release['tag_name'] ) ) {
			return '';
		}

		$version = ltrim( $release['tag_name'], 'vV' );

		return preg_match( '/^\d+(?:\.\d+){1,2}(?:[-+][0-9A-Za-z.-]+)?$/', $version ) ? $version : '';
	}

	/**
	 * Download URL for the plugin ZIP asset.
	 *
	 * @param array<string,mixed> $release Release data.
	 * @return string
	 */
	private static function package_url( $release ) {
		if ( empty( $release['assets'] ) || ! is_array( $release['assets'] ) ) {
			return '';
		}

		$prefix = 'https://github.com/' . self::REPO . '/releases/download/';

		foreach ( $release['assets'] as $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['name'] ) || empty( $asset['browser_download_url'] ) ) {
				continue;
			}

			if ( ! preg_match( '/^security-plugin-wordpress.*\.zip$/i', (string) $asset['name'] ) ) {
				continue;
			}

			$url = (string) $asset['browser_download_url'];

			if ( 0 === strpos( $url, $prefix ) ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * Available update details, if the latest release is newer.
	 *
	 * @return array<string,mixed>|false
	 */
	public static function available_update() {
		$release = self::get_release();

		if ( ! $release ) {
			return false;
		}

		$version = self::release_version( $release );
		$package = self::package_url( $release );

		if ( '' === $version || '' === $package || version_compare( $version, ALS_VERSION, '<=' ) ) {
			return false;
		}

		return array(
			'version'  => $version,
			'package'  => $package,
			'url'      => isset( $release['html_url'] ) ? $release['html_url'] : '',
			'changelog' => isset( $release['body'] ) ? $release['body'] : '',
		);
	}

	/**
	 * Inject the update into WordPress' update transient.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function check_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			$transient = new stdClass();
		}

		if ( empty( $transient->checked ) || ! is_array( $transient->checked ) ) {
			return $transient;
		}

		$update = self::available_update();

		if ( ! $update ) {
			return $transient;
		}

		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}

		$transient->response[ ALS_BASENAME ] = (object) array(
			'slug'         => self::SLUG,
			'plugin'       => ALS_BASENAME,
			'new_version'  => $update['version'],
			'url'          => 'https://github.com/' . self::REPO,
			'package'      => $update['package'],
			'icons'        => array(),
			'banners'      => array(),
			'requires'     => '6.0',
			'requires_php' => '7.4',
		);

		return $transient;
	}

	/**
	 * Populate the "View details" modal on the Plugins screen.
	 *
	 * @param false|object|array $result Result from other providers.
	 * @param string             $action API action.
	 * @param object             $args   API arguments.
	 * @return false|object|array
	 */
	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}

		$release = self::get_release();

		if ( ! $release ) {
			return $result;
		}

		$version = self::release_version( $release );

		if ( '' === $version ) {
			return $result;
		}

		$package = self::package_url( $release );
		$body    = isset( $release['body'] ) ? (string) $release['body'] : '';

		if ( '' === $package ) {
			return $result;
		}

		return (object) array(
			'name'           => 'Security Plugin WordPress',
			'slug'           => self::SLUG,
			'version'        => $version,
			'author'         => '<a href="https://danar.id" target="_blank" rel="noopener noreferrer">Danar Mubarak</a>',
			'homepage'       => 'https://github.com/' . self::REPO,
			'requires'       => '6.0',
			'requires_php'   => '7.4',
			'download_link'  => $package,
			'last_updated'   => isset( $release['published_at'] ) ? $release['published_at'] : '',
			'sections'       => array(
				'description' => '<p>Perlindungan login berlapis: pembatas percobaan, lockout otomatis, blacklist &amp; whitelist IP, URL login kustom, dan log aktivitas dengan dasbor yang rapi.</p>',
				'changelog'   => '' !== $body ? wpautop( $body ) : '<p>Lihat catatan rilis di repositori GitHub.</p>',
			),
		);
	}
}
