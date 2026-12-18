<?php
/**
 * Settings storage and sanitising.
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the plugin settings as a single option array.
 */
class ALS_Settings {

	/**
	 * Option name holding every setting.
	 */
	const OPTION = 'als_settings';

	/**
	 * Option name for the allowed domain (when domain_allowed is enabled).
	 */
	const ALLOWED_DOMAIN_OPTION = 'als_allowed_domain';

	/**
	 * Default values.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'max_attempts'       => 5,
			'ip_max_attempts'    => 20,
			'window_minutes'     => 15,
			'lockout_minutes'    => 60,
			'log_retention'      => 30,
			'notify_admin'       => 0,
			'blocked_message'    => 'Terlalu banyak percobaan login. Akses Anda diblokir sementara.',
			'login_slug_enabled' => 0,
			'login_slug'         => '',

			// New settings
			'recaptcha_enabled'   => 0,
			'recaptcha_key'       => '',
			'recaptcha_secret'    => '',
			'notify_success_login' => 0,
			'geo_lookup'         => 0,
			'webhook_url'        => '',
			'domain_allowed'     => 0,
			'plugin_lock_enabled' => 0,
		);
	}

	/**
	 * Every setting, merged over the defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * A single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed|null
	 */
	public static function get( $key ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Validate and persist settings.
	 *
	 * @param array<string,mixed> $input Raw request data (slashed).
	 * @return array<string,mixed> Stored settings.
	 */
	public static function save( $input ) {
		$current = self::all();
		$input   = is_array( $input ) ? $input : array();

		$clean = array(
			'max_attempts'       => self::integer( $input, 'max_attempts', 1, 20, $current ),
			'ip_max_attempts'    => self::integer( $input, 'ip_max_attempts', 2, 500, $current ),
			'window_minutes'     => self::integer( $input, 'window_minutes', 1, 1440, $current ),
			'lockout_minutes'    => self::integer( $input, 'lockout_minutes', 1, 43200, $current ),
			'log_retention'      => self::integer( $input, 'log_retention', 1, 365, $current ),
			'notify_admin'       => empty( $input['notify_admin'] ) ? 0 : 1,
			'blocked_message'    => self::text( $input, 'blocked_message', $current ),
			'login_slug_enabled' => empty( $input['login_slug_enabled'] ) ? 0 : 1,
			'login_slug'         => self::login_slug( $input, $current ),

			// New settings
			'recaptcha_enabled'   => empty( $input['recaptcha_enabled'] ) ? 0 : 1,
			'recaptcha_key'       => isset( $input['recaptcha_key'] ) && is_string( $input['recaptcha_key'] ) ? $input['recaptcha_key'] : '',
			'recaptcha_secret'    => isset( $input['recaptcha_secret'] ) && is_string( $input['recaptcha_secret'] ) ? $input['recaptcha_secret'] : '',
			'notify_success_login' => empty( $input['notify_success_login'] ) ? 0 : 1,
			'geo_lookup'         => empty( $input['geo_lookup'] ) ? 0 : 1,
			'webhook_url'        => isset( $input['webhook_url'] ) && is_string( $input['webhook_url'] ) ? $input['webhook_url'] : '',
			'domain_allowed'     => empty( $input['domain_allowed'] ) ? 0 : 1,
			'plugin_lock_enabled' => empty( $input['plugin_lock_enabled'] ) ? 0 : 1,
		);

		if ( '' === $clean['blocked_message'] ) {
			$defaults                = self::defaults();
			$clean['blocked_message'] = $defaults['blocked_message'];
		}

		update_option( self::OPTION, $clean );

		if ( ! empty( $clean['domain_allowed'] ) && '' === get_option( self::ALLOWED_DOMAIN_OPTION, '' ) ) {
			$current_host = parse_url( home_url(), PHP_URL_HOST );
			if ( '' !== $current_host ) {
				self::set_allowed_domain( $current_host );
			}
		}

		return $clean;
	}

	/**
	 * Get the stored allowed domain host.
	 *
	 * @return string
	 */
	public static function get_allowed_domain() {
		return get_option( self::ALLOWED_DOMAIN_OPTION, '' );
	}

	/**
	 * Set the allowed domain host.
	 *
	 * @param string $host Host name.
	 * @return bool
	 */
	public static function set_allowed_domain( $host ) {
		if ( ! is_string( $host ) ) {
			return false;
		}
		return update_option( self::ALLOWED_DOMAIN_OPTION, trim( $host ) );
	}

	/**
	 * Read an integer field and clamp it to a range.
	 *
	 * @param array  $input   Raw input.
	 * @param string $key     Field name.
	 * @param int    $min     Lowest allowed value.
	 * @param int    $max     Highest allowed value.
	 * @param array  $current Existing settings used as fallback.
	 * @return int
	 */
	private static function integer( $input, $key, $min, $max, $current ) {
		$fallback = isset( $current[ $key ] ) && is_scalar( $current[ $key ] ) ? (int) $current[ $key ] : (int) $min;
		$value    = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (int) $input[ $key ] : $fallback;

		return max( $min, min( $max, $value ) );
	}

	/**
	 * Read a multi-line message field.
	 *
	 * @param array  $input   Raw input.
	 * @param string $key     Field name.
	 * @param array  $current Existing settings used as fallback.
	 * @return string
	 */
	private static function text( $input, $key, $current ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
			return isset( $current[ $key ] ) && is_string( $current[ $key ] ) ? $current[ $key ] : '';
		}

		return sanitize_textarea_field( wp_unslash( $input[ $key ] ) );
	}

	/**
	 * Read and normalise the custom login slug.
	 *
	 * @param array $input   Raw input.
	 * @param array $current Existing settings used as fallback.
	 * @return string
	 */
	private static function login_slug( $input, $current ) {
		if ( ! isset( $input['login_slug'] ) || ! is_string( $input['login_slug'] ) ) {
			return isset( $current['login_slug'] ) && is_string( $current['login_slug'] ) ? $current['login_slug'] : '';
		}

		return ALS_Login_Slug::normalize( wp_unslash( $input['login_slug'] ) );
	}
}