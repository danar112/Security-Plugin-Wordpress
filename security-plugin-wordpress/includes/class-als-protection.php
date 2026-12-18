<?php
/**
 * Login protection hooks.
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blocks authentication for blacklisted or locked visitors and keeps the
 * attempt counters up to date.
 */
class ALS_Protection {

	/**
	 * Register the WordPress hooks.
	 */
	public function __construct() {
		// Run late so a lockout always wins over core's username/password
		// check, even when the submitted credentials are valid.
		add_filter( 'authenticate', array( $this, 'block_if_locked' ), 100, 3 );
		add_action( 'wp_login_failed', array( $this, 'on_failed_login' ), 10, 2 );
		add_action( 'wp_login', array( $this, 'on_successful_login' ), 10, 2 );
		add_action( 'als_daily_cleanup', array( $this, 'cleanup' ) );
	}

	/**
	 * The visitor IP.
	 *
	 * REMOTE_ADDR is the only value a client cannot forge. Sites behind a
	 * proxy can override it with the `als_client_ip` filter once they have
	 * confirmed which header the proxy sets.
	 *
	 * @return string Valid IP or an empty string.
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';

		/**
		 * Filter the detected client IP.
		 *
		 * @param string $ip Raw remote address.
		 */
		$ip = apply_filters( 'als_client_ip', $ip );

		if ( ! is_string( $ip ) ) {
			return '';
		}

		$ip = trim( $ip );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Normalise a submitted login to the stored user_login when it exists.
	 *
	 * This keeps per-account counters shared between a username and the
	 * matching email address, so switching aliases cannot dodge a lock.
	 *
	 * @param string $username Submitted login.
	 * @return string Canonical login, or the sanitised input.
	 */
	public static function canonical_login( $username ) {
		$username = sanitize_user( (string) $username, true );
		$username = substr( $username, 0, 100 );

		if ( '' === $username ) {
			return '';
		}

		$user = get_user_by( 'login', $username );

		if ( ! $user && is_email( $username ) ) {
			$user = get_user_by( 'email', $username );
		}

		return $user ? $user->user_login : $username;
	}

	/**
	 * Short, human readable remaining time.
	 *
	 * @param int $seconds Seconds left.
	 * @return string
	 */
	public static function human_left( $seconds ) {
		$seconds = max( 1, (int) $seconds );
		$total   = (int) ceil( $seconds / MINUTE_IN_SECONDS );
		$hours   = (int) floor( $total / 60 );
		$minutes = $total % 60;

		if ( $hours > 0 && 0 === $minutes ) {
			return sprintf( '%d jam', $hours );
		}

		if ( $hours > 0 ) {
			return sprintf( '%d jam %d menit', $hours, $minutes );
		}

		return sprintf( '%d menit', $minutes );
	}

	/**
	 * Stop the login when the visitor is blacklisted or locked out.
	 *
	 * Runs last on the `authenticate` chain so an active lockout is honoured
	 * even if the submitted credentials happen to be valid.
	 *
	 * @param WP_User|WP_Error|null $user     Current authentication result.
	 * @param string                $username Submitted username.
	 * @param string                $password Submitted password.
	 * @return WP_User|WP_Error|null
	 */
	public function block_if_locked( $user, $username, $password ) {
		$ip = self::client_ip();

		if ( '' === $ip ) {
			return $user;
		}

		if ( ALS_DB::is_whitelisted( $ip ) ) {
			return $user;
		}

		if ( ALS_DB::is_blacklisted( $ip ) ) {
			return new WP_Error( 'als_blacklisted', esc_html( 'Alamat IP Anda diblokir. Hubungi administrator situs.' ) );
		}

		$username = self::canonical_login( $username );
		$lock     = ALS_DB::active_lock( $ip, $username );

		if ( ! $lock ) {
			return $user;
		}

		$settings = ALS_Settings::all();
		$message  = (string) $settings['blocked_message'];

		if ( '' === $message ) {
			$message = 'Terlalu banyak percobaan login. Akses Anda diblokir sementara.';
		}

		$message .= ' ' . sprintf( 'Coba lagi dalam %s.', self::human_left( $lock->seconds_left ) );

		return new WP_Error( 'als_locked', esc_html( $message ) );
	}

	/**
	 * Count a failed attempt and lock when a threshold is reached.
	 *
	 * @param string        $username Submitted username.
	 * @param WP_Error|null $error    Authentication error, when available.
	 * @return void
	 */
	public function on_failed_login( $username, $error = null ) {
		// A rejected attempt must not extend its own lockout.
		if ( $error instanceof WP_Error && in_array( $error->get_error_code(), array( 'als_locked', 'als_blacklisted' ), true ) ) {
			return;
		}

		$ip = self::client_ip();

		if ( '' === $ip ) {
			return;
		}

		$username = self::canonical_login( $username );

		// Whitelisted visitors are never counted or blocked.
		if ( ALS_DB::is_whitelisted( $ip ) ) {
			return;
		}

		$settings = ALS_Settings::all();
		$window   = (int) $settings['window_minutes'];

		ALS_DB::record_attempt( $ip, $username, 'failed' );
		ALS_DB::log(
			'login_failed',
			$ip,
			$username,
			'Percobaan login gagal.',
			'warning'
		);

		/*
		 * An account lock is only meaningful for a concrete username. An
		 * empty value would store a lock that active_lock() can never match
		 * and whose failure count covers every username on the IP.
		 */
		if ( '' === $username ) {
			$this->maybe_block_ip( $ip, $settings, $window );

			return;
		}

		// Per account, per IP.
		$pair_attempts = ALS_DB::count_failures( $ip, $username, $window );

		if ( $pair_attempts >= (int) $settings['max_attempts'] ) {
			$until = ALS_DB::create_lock( $ip, $username, (int) $settings['lockout_minutes'], 'user' );

			ALS_DB::log(
				'lockout',
				$ip,
				$username,
				sprintf(
					'Akun dikunci selama %d menit setelah %d percobaan gagal.',
					(int) $settings['lockout_minutes'],
					$pair_attempts
				),
				'critical'
			);

			$this->notify_admin( $ip, $username, $until );
		}

		// Whole IP across every username.
		$this->maybe_block_ip( $ip, $settings, $window );
	}

	/**
	 * Create an IP-wide lock when the per-IP threshold is reached.
	 *
	 * @param string $ip       Client IP.
	 * @param array  $settings Current settings.
	 * @param int    $window   Rolling window in minutes.
	 * @return void
	 */
	private function maybe_block_ip( $ip, $settings, $window ) {
		$ip_attempts = ALS_DB::count_failures( $ip, null, $window );

		if ( $ip_attempts < (int) $settings['ip_max_attempts'] ) {
			return;
		}

		ALS_DB::create_lock( $ip, '', (int) $settings['lockout_minutes'], 'ip' );

		ALS_DB::log(
			'ip_blocked',
			$ip,
			'',
			sprintf(
				'IP diblokir selama %d menit setelah %d percobaan gagal.',
				(int) $settings['lockout_minutes'],
				$ip_attempts
			),
			'critical'
		);
	}

	/**
	 * Record the successful login and clear its failure counters.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       User object.
	 * @return void
	 */
	public function on_successful_login( $user_login, $user ) {
		$ip = self::client_ip();

		if ( '' === $ip ) {
			return;
		}

		$username = sanitize_user( (string) $user_login, true );

		// Keep a history row so the dashboard can count successful logins.
		ALS_DB::record_attempt( $ip, $username, 'success' );
		ALS_DB::clear_failures( $ip, $username );
		ALS_DB::log( 'login_success', $ip, $username, 'Login berhasil.', 'info' );

		if ( ALS_Settings::get( 'notify_success_login' ) ) {
			$this->notify_success( $ip, $username );
		}
	}

	/**
	 * Email the site admin about a successful login, at most once per hour.
	 *
	 * @param string $ip       Client IP.
	 * @param string $username Username.
	 * @return void
	 */
	private function notify_success( $ip, $username ) {
		if ( get_transient( 'als_notify_success_throttle' ) ) {
			return;
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$to   = get_option( 'admin_email' );

		if ( ! is_email( $to ) ) {
			return;
		}

		set_transient( 'als_notify_success_throttle', 1, HOUR_IN_SECONDS );

		$subject = sprintf( '[%s] Login berhasil: %s', $site, $username ? $username : $ip );
		$body    = sprintf(
			"Login berhasil.\n\nIP: %s\nUsername: %s\n\nKelola percobaan di %s",
			$ip,
			$username ? $username : '-',
			admin_url( 'admin.php?page=als-dashboard&als_tab=blocks' )
		);

		wp_mail( $to, $subject, $body );
	}

	/**
	 * Send a JSON payload to the configured webhook, if any.
	 *
	 * @param string $event Event key.
	 * @param array  $data  Extra data.
	 * @return void
	 */
	public static function notify_webhook( $event, $data = array() ) {
		$webhook_url = ALS_Settings::get( 'webhook_url' );

		if ( empty( $webhook_url ) || ! is_string( $webhook_url ) ) {
			return;
		}

		$payload = array(
			'timestamp' => gmdate( 'c' ),
			'event'     => $event,
			'data'      => $data,
		);

		$args = array(
			'timeout' => 5,
			'headers' => array(
				'Content-Type' => 'application/json',
			),
		);

		$response = wp_remote_post(
			$webhook_url,
			array_merge( $args, array( 'body' => wp_json_encode( $payload ) ) )
		);

		if ( is_wp_error( $response ) ) {
			return;
		}
	}

	/**
	 * Email the site admin about a fresh lock, at most once per hour.
	 *
	 * @param string $ip       Client IP.
	 * @param string $username Username.
	 * @param string $until    UTC expiry.
	 * @return void
	 */
	private function notify_admin( $ip, $username, $until ) {
		if ( ! ALS_Settings::get( 'notify_admin' ) ) {
			return;
		}

		if ( get_transient( 'als_notify_throttle' ) ) {
			return;
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$to   = get_option( 'admin_email' );

		if ( ! is_email( $to ) ) {
			return;
		}

		set_transient( 'als_notify_throttle', 1, HOUR_IN_SECONDS );

		$subject = sprintf( '[%s] Login diblokir: %s', $site, $ip );
		$body    = sprintf(
			"Percobaan login berulang terdeteksi.\n\nIP: %s\nUsername: %s\nDiblokir sampai (UTC): %s\n\nKelola blokir di %s",
			$ip,
			$username ? $username : '-',
			$until,
			admin_url( 'admin.php?page=als-dashboard&als_tab=blocks' )
		);

		wp_mail( $to, $subject, $body );
	}

	/**
	 * Daily maintenance: purge old data.
	 *
	 * @return void
	 */
	public function cleanup() {
		ALS_DB::purge( (int) ALS_Settings::get( 'log_retention' ) );
	}
}
