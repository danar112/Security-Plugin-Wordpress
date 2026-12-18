<?php
/**
 * Custom login URL handling.
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves the login screen from a custom slug and hides wp-login.php.
 *
 * The request is intercepted on `wp_loaded`, before the main query and the
 * template loader run, so no rewrite rule is required beyond pretty
 * permalinks. Login URLs produced by WordPress are rewritten through the
 * `site_url` and `network_site_url` filters so forms, redirects and e-mails
 * keep pointing at the custom slug.
 */
class ALS_Login_Slug {

	/**
	 * Actions that stay available on wp-login.php because other parts of
	 * WordPress post to them directly.
	 *
	 * @var string[]
	 */
	const ALLOWED_ACTIONS = array( 'postpass' );

	/**
	 * Legacy actions redirected to the custom slug, so old links and e-mails
	 * written before the feature was enabled keep working.
	 *
	 * @var string[]
	 */
	const REDIRECT_ACTIONS = array( 'lostpassword', 'rp', 'resetpass', 'register', 'confirmaction' );

	/**
	 * Core admin aliases that WordPress redirects to wp-admin or the login
	 * screen. They are hidden while the custom slug is active, otherwise they
	 * would reveal the login URL to anyone who guesses them.
	 *
	 * @var string[]
	 */
	const HIDDEN_ADMIN_ALIASES = array( 'admin', 'dashboard', 'login' );

	/**
	 * Files inside wp-admin that must stay reachable without logging in,
	 * because the front end posts to them directly.
	 *
	 * @var string[]
	 */
	const PUBLIC_ADMIN_FILES = array( 'admin-ajax.php', 'admin-post.php', 'load-scripts.php', 'load-styles.php' );

	/**
	 * Register the hooks.
	 */
	public function __construct() {
		add_filter( 'site_url', array( $this, 'rewrite_url' ), 10, 4 );
		add_filter( 'network_site_url', array( $this, 'rewrite_url' ), 10, 3 );
		add_action( 'wp_loaded', array( $this, 'intercept' ), 1 );

		// reCAPTCHA pada formulir login.
		add_action( 'login_enqueue_scripts', array( $this, 'recaptcha_scripts' ) );
		add_action( 'login_form', array( $this, 'recaptcha_widget' ) );
		add_filter( 'authenticate', array( $this, 'verify_recaptcha' ), 10, 3 );
	}

	/**
	 * Whether the custom login URL should be used right now.
	 *
	 * Pretty permalinks are mandatory: the slug is resolved by index.php, and
	 * without rewrite rules the web server would answer 404 before WordPress
	 * ever runs.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$settings = ALS_Settings::all();

		if ( empty( $settings['login_slug_enabled'] ) ) {
			return false;
		}

		if ( '' === self::slug() ) {
			return false;
		}

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return false;
		}

		/**
		 * Short-circuit the custom login URL.
		 *
		 * @param bool $enabled Whether the feature is active.
		 */
		return (bool) apply_filters( 'als_login_slug_enabled', true );
	}

	/**
	 * The stored slug, normalised for URL use.
	 *
	 * @return string
	 */
	public static function slug() {
		$settings = ALS_Settings::all();

		return self::normalize( isset( $settings['login_slug'] ) ? $settings['login_slug'] : '' );
	}

	/**
	 * Full URL of the login screen (before filters).
	 *
	 * @return string
	 */
	public static function url() {
		$slug = self::slug();

		return '' === $slug ? home_url( '/' ) : home_url( $slug );
	}

	/**
	 * Turn arbitrary input into a safe slug.
	 *
	 * @param string $slug Raw slug.
	 * @return string
	 */
	public static function normalize( $slug ) {
		if ( ! is_string( $slug ) ) {
			return '';
		}

		$slug = strtolower( trim( $slug ) );
		$slug = trim( $slug, '/' );

		if ( '' === $slug ) {
			return '';
		}

		$slug = remove_accents( $slug );
		$slug = preg_replace( '/[\s_]+/', '-', $slug );
		$slug = preg_replace( '/[^a-z0-9-]+/', '', $slug );
		$slug = preg_replace( '/-{2,}/', '-', $slug );

		return trim( (string) $slug, '-' );
	}

	/**
	 * Load reCAPTCHA API on the login screen when enabled.
	 *
	 * @return void
	 */
	public function recaptcha_scripts() {
		if ( ! ALS_Settings::get( 'recaptcha_enabled' ) ) {
			return;
		}

		$key = ALS_Settings::get( 'recaptcha_key' );

		if ( '' === $key ) {
			return;
		}

		wp_enqueue_script(
			'als-recaptcha',
			'https://www.google.com/recaptcha/api.js',
			array(),
			ALS_VERSION,
			true
		);
	}

	/**
	 * Render the reCAPTCHA widget on the login form.
	 *
	 * @return void
	 */
	public function recaptcha_widget() {
		if ( ! ALS_Settings::get( 'recaptcha_enabled' ) ) {
			return;
		}

		$key = ALS_Settings::get( 'recaptcha_key' );

		if ( '' === $key ) {
			return;
		}

		echo '<div class="g-recaptcha" data-sitekey="' . esc_attr( $key ) . '"></div>' . "\n";
	}

	/**
	 * Verify the reCAPTCHA token when the login form is submitted.
	 *
	 * @param WP_User|WP_Error|null $user     Current authentication result.
	 * @param string                $username Submitted username.
	 * @param string                $password Submitted password.
	 * @return WP_User|WP_Error|null
	 */
	public function verify_recaptcha( $user, $username, $password ) {
		if ( ! ALS_Settings::get( 'recaptcha_enabled' ) ) {
			return $user;
		}

		// Already blocked by something else; don't add another error.
		if ( $user instanceof WP_Error ) {
			return $user;
		}

		$secret = ALS_Settings::get( 'recaptcha_secret' );

		if ( '' === $secret ) {
			return $user;
		}

		$token = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';

		if ( '' === $token ) {
			return new WP_Error( 'als_recaptcha', esc_html( 'Silakan selesaikan verifikasi reCAPTCHA sebelum login.' ) );
		}

		$response = wp_remote_post(
			'https://www.google.com/recaptcha/api/siteverify',
			array(
				'timeout' => 8,
				'body'    => array(
					'secret'   => $secret,
					'response' => $token,
					'remoteip' => ALS_Protection::client_ip(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'als_recaptcha', esc_html( 'Verifikasi reCAPTCHA tidak tersedia saat ini.' ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) || empty( $data['success'] ) ) {
			return new WP_Error( 'als_recaptcha', esc_html( 'Verifikasi reCAPTCHA gagal. Coba lagi.' ) );
		}

		return $user;
	}

	/**
	 * Validate a slug before it is stored.
	 *
	 * @param string $slug Raw slug from the settings form.
	 * @return string Error message, or an empty string when valid.
	 */
	public static function validate_slug( $slug ) {
		if ( ! is_string( $slug ) ) {
			return 'URL login kustom tidak valid.';
		}

		$slug = strtolower( trim( $slug ) );

		if ( '' === $slug ) {
			return 'URL login kustom tidak boleh kosong.';
		}

		if ( strlen( $slug ) < 3 ) {
			return 'URL login kustom minimal 3 karakter.';
		}

		if ( strlen( $slug ) > 60 ) {
			return 'URL login kustom maksimal 60 karakter.';
		}

		if ( ! preg_match( '/^[a-z0-9-]+$/', $slug ) ) {
			return 'Gunakan hanya huruf kecil, angka, dan tanda hubung (-).';
		}

		if ( '-' === $slug[0] || '-' === substr( $slug, -1 ) ) {
			return 'URL login tidak boleh diawali atau diakhiri tanda hubung.';
		}

		// Check the normalized value so repeated hyphens cannot bypass the
		// reserved and existing-content checks before saving.
		$slug = self::normalize( $slug );

		if ( '' === $slug || strlen( $slug ) < 3 ) {
			return 'URL login kustom minimal 3 karakter.';
		}

		if ( 0 === strpos( $slug, 'wp-' ) ) {
			return 'URL login tidak boleh diawali "wp-".';
		}

		/**
		 * Filter the list of slugs the plugin refuses to use.
		 *
		 * @param string[] $reserved Reserved slugs.
		 */
		$reserved = apply_filters( 'als_login_slug_reserved', self::reserved_slugs() );

		if ( in_array( $slug, array_map( 'strtolower', (array) $reserved ), true ) ) {
			return 'URL "' . $slug . '" dipakai sistem WordPress. Pilih URL lain.';
		}

		return self::existing_content( $slug );
	}

	/**
	 * Slugs owned by WordPress, the web server or the plugin itself.
	 *
	 * @return string[]
	 */
	public static function reserved_slugs() {
		return array(
			'admin',
			'administrator',
			'als-dashboard',
			'activate',
			'atom',
			'dashboard',
			'favicon',
			'feed',
			'home',
			'index',
			'license',
			'log-in',
			'login',
			'logout',
			'lostpassword',
			'readme',
			'register',
			'resetpass',
			'robots',
			'rp',
			'rss',
			'security-plugin-wordpress',
			'signup',
			'sitemap',
			'wp-activate',
			'wp-admin',
			'wp-content',
			'wp-cron',
			'wp-includes',
			'wp-json',
			'wp-login',
			'wp-mail',
			'wp-signup',
			'wp-trackback',
			'xmlrpc',
		);
	}

	/**
	 * Refuse slugs already used by a post, page, category or tag.
	 *
	 * @param string $slug Candidate slug.
	 * @return string Error message, or an empty string when free.
	 */
	private static function existing_content( $slug ) {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		$post = get_page_by_path( $slug, OBJECT, $post_types );

		if ( $post instanceof WP_Post ) {
			return 'URL "' . $slug . '" sudah dipakai konten yang ada. Pilih URL lain.';
		}

		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );

			if ( $term instanceof WP_Term ) {
				return 'URL "' . $slug . '" sudah dipakai kategori atau tag. Pilih URL lain.';
			}
		}

		return '';
	}

	/**
	 * Replace every wp-login.php URL with the custom slug.
	 *
	 * @param string      $url     Full URL.
	 * @param string      $path    Path passed to site_url().
	 * @param string|null $scheme  Scheme.
	 * @param int|null    $blog_id Blog ID on multisite.
	 * @return string
	 */
	public function rewrite_url( $url, $path = '', $scheme = null, $blog_id = null ) {
		if ( ! self::enabled() || ! is_string( $url ) || '' === $url ) {
			return $url;
		}

		$parts = wp_parse_url( $url );

		if ( empty( $parts['path'] ) || 'wp-login.php' !== basename( $parts['path'] ) ) {
			return $url;
		}

		$dir      = dirname( $parts['path'] );
		$new_path = ( '/' === $dir ? '' : $dir ) . '/' . self::slug();

		return self::build_url( $parts, $new_path );
	}

	/**
	 * Intercept the request: serve the login screen from the slug, hide
	 * wp-login.php from visitors, and redirect old action links.
	 *
	 * @return void
	 */
	public function intercept() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		if ( ! self::enabled() ) {
			return;
		}

		$path = self::request_path();

		if ( '' === $path ) {
			return;
		}

		if ( self::is_wp_login_request() ) {
			$this->guard_wp_login();
			return;
		}

		if ( self::is_slug_request( $path ) ) {
			$this->serve_login();
			return;
		}

		if ( ! is_user_logged_in() && self::is_hidden_admin_path( $path ) ) {
			$this->not_found();
		}
	}

	/**
	 * Current request path, decoded.
	 *
	 * @return string
	 */
	private static function request_path() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );

		return is_string( $path ) ? rawurldecode( $path ) : '';
	}

	/**
	 * Whether the current script is the real wp-login.php.
	 *
	 * @return bool
	 */
	private static function is_wp_login_request() {
		if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) ) {
			$script = realpath( wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) );
			$login  = realpath( ABSPATH . 'wp-login.php' );

			if ( false !== $script && false !== $login ) {
				return wp_normalize_path( $script ) === wp_normalize_path( $login );
			}
		}

		$name = isset( $_SERVER['SCRIPT_NAME'] ) ? wp_unslash( $_SERVER['SCRIPT_NAME'] ) : '';

		return 'wp-login.php' === basename( $name );
	}

	/**
	 * Whether the current request targets the custom slug.
	 *
	 * @param string $path Request path.
	 * @return bool
	 */
	private static function is_slug_request( $path ) {
		$relative = self::relative_path( $path );

		return null !== $relative && $relative === self::slug();
	}

	/**
	 * Whether an anonymous visitor is asking for an admin entry point that
	 * must stay hidden while the custom slug is active.
	 *
	 * @param string $path Request path.
	 * @return bool
	 */
	private static function is_hidden_admin_path( $path ) {
		$relative = self::relative_path( $path );

		if ( null === $relative ) {
			return false;
		}

		$relative = strtolower( $relative );

		if ( in_array( $relative, self::HIDDEN_ADMIN_ALIASES, true ) ) {
			// Let a published page, post or term keep its own URL.
			return '' === self::existing_content( $relative );
		}

		if ( 'wp-admin' !== $relative && 0 !== strpos( $relative, 'wp-admin/' ) ) {
			return false;
		}

		return ! in_array( basename( $relative ), self::PUBLIC_ADMIN_FILES, true );
	}

	/**
	 * Request path relative to the WordPress home path.
	 *
	 * @param string $path Request path.
	 * @return string|null Null when the path is outside the home path.
	 */
	private static function relative_path( $path ) {
		$relative = trim( $path, '/' );
		$home     = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home     = is_string( $home ) ? trim( $home, '/' ) : '';

		if ( '' === $home ) {
			return $relative;
		}

		if ( $relative !== $home && 0 !== strpos( $relative, $home . '/' ) ) {
			return null;
		}

		return trim( substr( $relative, strlen( $home ) ), '/' );
	}

	/**
	 * Decide what an anonymous visitor may still do on wp-login.php.
	 *
	 * @return void
	 */
	private function guard_wp_login() {
		if ( is_user_logged_in() ) {
			return;
		}

		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		/** This filter is documented in includes/class-als-login-slug.php */
		$allowed = apply_filters( 'als_login_slug_allowed_actions', self::ALLOWED_ACTIONS );

		if ( in_array( $action, (array) $allowed, true ) ) {
			return;
		}

		/** This filter is documented in includes/class-als-login-slug.php */
		$redirect = apply_filters( 'als_login_slug_redirect_actions', self::REDIRECT_ACTIONS );

		if ( in_array( $action, (array) $redirect, true ) ) {
			$this->redirect_to_slug();
		}

		$this->not_found();
	}

	/**
	 * Load the login screen for the custom slug request, then stop.
	 *
	 * @return void
	 */
	private function serve_login() {
		global $pagenow, $user_login, $error, $action, $interim_login;

		/*
		 * A bare action=checkemail request makes wp-login.php read
		 * $_GET['checkemail'] without checking that it exists, which prints
		 * two "Undefined array key" warnings above the page. WordPress only
		 * links there with a value (confirm or registered), so send a bare
		 * request back to the login form instead of rendering the warnings.
		 */
		$requested = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		if ( 'checkemail' === $requested && empty( $_GET['checkemail'] ) ) {
			wp_safe_redirect( home_url( self::slug() ), 302 );
			exit;
		}

		/*
		 * wp-login.php reads $user_login, $error, $action and $interim_login
		 * from the global scope. The file runs inside this method, so the
		 * variables have to be aliased first or PHP emits "Undefined
		 * variable" warnings inside the username field and the autofocus
		 * script, and login_header() loses the markup it derives from
		 * $action and $interim_login (for example the login-action-* body
		 * class).
		 */
		$user_login    = isset( $user_login ) && is_string( $user_login ) ? $user_login : '';
		$error         = isset( $error ) ? $error : '';
		$action        = isset( $action ) && is_string( $action ) ? $action : '';
		$interim_login = isset( $interim_login ) ? $interim_login : false;

		$pagenow = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		require_once ABSPATH . 'wp-login.php'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration

		exit;
	}

	/**
	 * Send an old wp-login.php action link to the custom slug, keeping the
	 * query string intact (reset keys, registration, confirmation tokens).
	 *
	 * @return void
	 */
	private function redirect_to_slug() {
		$target = home_url( self::slug() );

		if ( ! empty( $_SERVER['QUERY_STRING'] ) ) {
			$target .= '?' . wp_unslash( $_SERVER['QUERY_STRING'] );
		}

		wp_safe_redirect( $target, 302 );
		exit;
	}

	/**
	 * Render the theme 404 (or a minimal fallback) and stop.
	 *
	 * @return void
	 */
	private function not_found() {
		status_header( 404 );
		nocache_headers();

		$template = get_404_template();

		if ( is_string( $template ) && '' !== $template && is_readable( $template ) ) {
			include $template; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
			exit;
		}

		wp_die(
			esc_html__( 'Halaman tidak ditemukan.', 'security-plugin-wordpress' ),
			esc_html__( 'Halaman tidak ditemukan', 'security-plugin-wordpress' ),
			array( 'response' => 404 )
		);
	}

	/**
	 * Rebuild a URL from wp_parse_url() parts with a new path.
	 *
	 * @param array<string,mixed> $parts Parsed URL.
	 * @param string              $path  New path.
	 * @return string
	 */
	private static function build_url( $parts, $path ) {
		$url = '';

		if ( ! empty( $parts['scheme'] ) ) {
			$url .= $parts['scheme'] . '://';
		}

		if ( ! empty( $parts['user'] ) ) {
			$url .= $parts['user'];

			if ( ! empty( $parts['pass'] ) ) {
				$url .= ':' . $parts['pass'];
			}

			$url .= '@';
		}

		if ( ! empty( $parts['host'] ) ) {
			$url .= $parts['host'];
		}

		if ( ! empty( $parts['port'] ) ) {
			$url .= ':' . $parts['port'];
		}

		$url .= $path;

		if ( isset( $parts['query'] ) ) {
			$url .= '?' . $parts['query'];
		}

		if ( isset( $parts['fragment'] ) ) {
			$url .= '#' . $parts['fragment'];
		}

		return $url;
	}
}
