<?php
/**
 * Admin screen, actions and view helpers.
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the dashboard under the "Login Security" menu.
 */
class ALS_Admin {

	/**
	 * Menu slug.
	 */
	const SLUG = 'als-dashboard';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'load-toplevel_page_' . self::SLUG, array( __CLASS__, 'handle_post' ) );
		add_filter( 'plugin_action_links_' . ALS_BASENAME, array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	/**
	 * Add the top level menu, with a bubble for active blocks.
	 *
	 * @return void
	 */
	public static function menu() {
		$label = 'Login Security';
		$count = self::active_block_count();

		if ( $count > 0 ) {
			$label .= ' <span class="update-plugins count-' . (int) $count . '"><span class="plugin-count">' . (int) $count . '</span></span>';
		}

		add_menu_page(
			'Login Security',
			$label,
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'admin_page' ),
			'dashicons-shield-alt',
			80
		);
	}

	/**
	 * Number of IPs with an active lock, used for the menu bubble.
	 *
	 * @return int
	 */
	private static function active_block_count() {
		global $wpdb;

		$table = ALS_DB::table( 'attempts' );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT ip_address ) FROM {$table} WHERE locked_until > %s AND status IN ( 'locked', 'blocked' )",
				ALS_DB::now()
			)
		);
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );

		array_unshift( $links, '<a href="' . esc_url( $url ) . '">Dasbor</a>' );

		return $links;
	}

	/**
	 * Extra links on the Plugins screen.
	 *
	 * @param array  $links Existing row meta.
	 * @param string $file  Plugin basename being rendered.
	 * @return array
	 */
	public static function row_meta( $links, $file ) {
		if ( ALS_BASENAME !== $file ) {
			return $links;
		}

		$links[] = '<a href="https://github.com/danar112/Security-Plugin-Wordpress" target="_blank" rel="noopener noreferrer">Repositori GitHub</a>';

		return $links;
	}

	/**
	 * Load CSS and JS on our screen only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'als-admin', ALS_URL . 'assets/css/admin.css', array(), ALS_VERSION );
		wp_enqueue_script( 'als-admin', ALS_URL . 'assets/js/admin.js', array(), ALS_VERSION, true );

		wp_localize_script(
			'als-admin',
			'ALS',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'als_action' ),
				'action'  => 'als_ajax',
				'slug'    => self::SLUG,
				'i18n'    => array(
					'working' => 'Memproses...',
					'error'   => 'Terjadi kesalahan. Silakan coba lagi.',
					'confirm' => 'Ya, lanjutkan',
					'cancel'  => 'Batal',
					'loading' => 'Memuat...',
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Requests
	 * ------------------------------------------------------------------ */

	/**
	 * Tab definitions.
	 *
	 * @return array<string,array{label:string,icon:string}>
	 */
	public static function tabs() {
		return array(
			'dashboard' => array(
				'label' => 'Ringkasan',
				'icon'  => 'dashicons-chart-area',
				'group' => 'monitoring',
			),
			'blocks'    => array(
				'label' => 'IP Diblokir',
				'icon'  => 'dashicons-shield',
				'group' => 'proteksi',
			),
			'blacklist' => array(
				'label' => 'Blacklist',
				'icon'  => 'dashicons-dismiss',
				'group' => 'proteksi',
			),
			'whitelist' => array(
				'label' => 'Whitelist',
				'icon'  => 'dashicons-yes-alt',
				'group' => 'proteksi',
			),
			'logs'      => array(
				'label' => 'Log Aktivitas',
				'icon'  => 'dashicons-list-view',
				'group' => 'monitoring',
			),
			'settings'  => array(
				'label' => 'Pengaturan',
				'icon'  => 'dashicons-admin-generic',
				'group' => 'konfigurasi',
			),
		);
	}

	/**
	 * Current tab from the query string.
	 *
	 * @return string
	 */
	public static function current_tab() {
		$tab  = isset( $_GET['als_tab'] ) ? sanitize_key( wp_unslash( $_GET['als_tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = self::tabs();

		return isset( $tabs[ $tab ] ) ? $tab : 'dashboard';
	}

	/**
	 * Sanitise the list filters for one panel.
	 *
	 * @param string $panel  Panel name.
	 * @param array  $source Request array, usually $_GET or $_POST.
	 * @return array
	 */
	public static function clean_filters( $panel, $source ) {
		$read = static function ( $key ) use ( $source ) {
			return isset( $source[ $key ] ) ? wp_unslash( $source[ $key ] ) : '';
		};

		$filters = array(
			'search' => sanitize_text_field( $read( 'q' ) ),
			'page'   => max( 1, (int) $read( 'paged' ) ),
		);

		if ( 'blocks' === $panel ) {
			$status            = sanitize_key( $read( 'f_status' ) );
			$filters['status'] = in_array( $status, array( 'active', 'expired', 'all' ), true ) ? $status : 'active';
		}

		if ( 'logs' === $panel ) {
			$severity           = sanitize_key( $read( 'f_sev' ) );
			$filters['severity'] = in_array( $severity, array( 'info', 'warning', 'critical' ), true ) ? $severity : '';
		}

		return $filters;
	}

	/**
	 * Handle a normal (non AJAX) form submit, then redirect back.
	 *
	 * @return void
	 */
	public static function handle_post() {
		if ( ! isset( $_POST['als_action'] ) || 'POST' !== strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab   = isset( $_POST['als_tab'] ) ? sanitize_key( wp_unslash( $_POST['als_tab'] ) ) : 'dashboard';
		$nonce = isset( $_POST['als_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['als_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'als_action' ) ) {
			self::redirect(
				$tab,
				array(
					'type'    => 'error',
					'message' => 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.',
				)
			);
		}

		$action = sanitize_key( wp_unslash( $_POST['als_action'] ) );

		self::redirect( $tab, self::process_action( $action, $_POST ) );
	}

	/**
	 * Store a one-time admin notice and go back to the dashboard tab.
	 *
	 * @param string $tab    Tab to reopen.
	 * @param array  $result Action result.
	 * @return void
	 */
	private static function redirect( $tab, $result ) {
		set_transient( 'als_notice_' . get_current_user_id(), $result, MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array(
				'page'    => self::SLUG,
				'als_tab' => $tab,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Print the queued notice.
	 *
	 * @return void
	 */
	public static function notices() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && 'toplevel_page_' . self::SLUG === $screen->id ) {
			$update = ALS_Updater::available_update();

			if ( $update ) {
				printf(
					'<div class="notice notice-warning"><p><strong>Pembaruan tersedia:</strong> Security Plugin WordPress versi %1$s sudah dirilis. <a href="%2$s">Buka halaman Plugins untuk memperbarui</a>.</p></div>',
					esc_html( $update['version'] ),
					esc_url( admin_url( 'plugins.php' ) )
				);
			}
		}

		$key    = 'als_notice_' . get_current_user_id();
		$notice = get_transient( $key );

		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}

		delete_transient( $key );

		$class = isset( $notice['type'] ) && 'error' === $notice['type'] ? 'notice-error' : 'notice-success';

		printf(
			'<div class="notice %s is-dismissible"><p>%s</p></div>',
			esc_attr( $class ),
			esc_html( $notice['message'] )
		);
	}

	/* ---------------------------------------------------------------------
	 * Actions
	 * ------------------------------------------------------------------ */

	/**
	 * Run one dashboard action.
	 *
	 * @param string $action Action key.
	 * @param array  $data   Raw request data.
	 * @return array{type:string,message:string,refresh:array}
	 */
	public static function process_action( $action, $data ) {
		switch ( $action ) {
			case 'unblock':
				$ip       = self::clean_ip( $data, 'ip' );
				$username = isset( $data['username'] ) && is_string( $data['username'] ) ? sanitize_user( wp_unslash( $data['username'] ), true ) : '';

				if ( ! $ip ) {
					return self::failure( 'Alamat IP tidak valid.' );
				}

				ALS_DB::unblock( $ip, $username );
				ALS_DB::log( 'unblock', $ip, $username, 'Blokir dibuka oleh admin.', 'info' );

				return self::success( 'Blokir untuk ' . $ip . ' berhasil dibuka.', array( 'blocks', 'logs', 'dashboard' ) );

			case 'blacklist_add':
				$ip     = self::clean_ip( $data, 'ip' );
				$reason = isset( $data['reason'] ) ? sanitize_textarea_field( wp_unslash( $data['reason'] ) ) : '';
				$hours  = isset( $data['hours'] ) && '' !== $data['hours'] ? min( 87600, max( 0, (int) $data['hours'] ) ) : 0;

				if ( ! $ip ) {
					return self::failure( 'Alamat IP tidak valid.' );
				}

				if ( ALS_DB::is_whitelisted( $ip ) ) {
					return self::failure( 'IP ' . $ip . ' ada di whitelist. Hapus dari whitelist terlebih dahulu.' );
				}

				if ( ! ALS_DB::add_blacklist( $ip, $reason, $hours, self::actor() ) ) {
					return self::failure( 'IP ' . $ip . ' gagal ditambahkan ke blacklist.' );
				}

				ALS_DB::log(
					'blacklist_add',
					$ip,
					'',
					$hours > 0
						? sprintf( 'IP masuk blacklist selama %d jam.', $hours )
						: 'IP masuk blacklist permanen.',
					'warning'
				);

				return self::success( 'IP ' . $ip . ' ditambahkan ke blacklist.', array( 'blacklist', 'dashboard' ) );

			case 'blacklist_remove':
				$id  = isset( $data['id'] ) ? (int) $data['id'] : 0;
				$row = $id ? ALS_DB::get_blacklist_row( $id ) : null;

				if ( ! $row ) {
					return self::failure( 'Entri blacklist tidak ditemukan.' );
				}

				ALS_DB::delete_blacklist( $id );
				ALS_DB::log( 'blacklist_remove', $row->ip_address, '', 'IP dihapus dari blacklist.', 'info' );

				return self::success( 'IP ' . $row->ip_address . ' dihapus dari blacklist.', array( 'blacklist', 'dashboard' ) );

			case 'whitelist_add':
				$ip    = self::clean_ip( $data, 'ip' );
				$label = isset( $data['label'] ) ? sanitize_text_field( wp_unslash( $data['label'] ) ) : '';

				if ( ! $ip ) {
					return self::failure( 'Alamat IP tidak valid.' );
				}

				if ( ! ALS_DB::add_whitelist( $ip, $label, self::actor() ) ) {
					return self::failure( 'IP ' . $ip . ' gagal ditambahkan ke whitelist.' );
				}

				ALS_DB::log( 'whitelist_add', $ip, '', 'IP ditambahkan ke whitelist.', 'info' );

				$removed_blacklist = ALS_DB::delete_blacklist_ip( $ip );

				$message = 'IP ' . $ip . ' ditambahkan ke whitelist.';

				if ( $removed_blacklist ) {
					ALS_DB::log( 'blacklist_remove', $ip, '', 'Entri blacklist dihapus karena IP masuk whitelist.', 'info' );
					$message .= ' Entri blacklist untuk IP ini juga dihapus.';
				}

				return self::success( $message, array( 'whitelist', 'blacklist', 'dashboard' ) );

			case 'whitelist_me':
				$ip = ALS_Protection::client_ip();

				if ( '' === $ip ) {
					return self::failure( 'IP Anda tidak terdeteksi.' );
				}

				if ( ALS_DB::is_whitelisted( $ip ) ) {
					return self::success( 'IP Anda (' . $ip . ') sudah ada di whitelist.', array( 'whitelist' ) );
				}

				if ( ! ALS_DB::add_whitelist( $ip, 'Ditambahkan dari dasbor', self::actor() ) ) {
					return self::failure( 'IP Anda (' . $ip . ') gagal ditambahkan ke whitelist.' );
				}

				ALS_DB::log( 'whitelist_add', $ip, self::actor(), 'IP admin ditambahkan ke whitelist.', 'info' );

				$removed_blacklist = ALS_DB::delete_blacklist_ip( $ip );

				$message = 'IP Anda (' . $ip . ') ditambahkan ke whitelist.';

				if ( $removed_blacklist ) {
					ALS_DB::log( 'blacklist_remove', $ip, self::actor(), 'Entri blacklist dihapus karena IP masuk whitelist.', 'info' );
					$message .= ' Entri blacklist untuk IP Anda juga dihapus.';
				}

				return self::success( $message, array( 'whitelist', 'blacklist', 'dashboard' ) );

			case 'whitelist_remove':
				$id  = isset( $data['id'] ) ? (int) $data['id'] : 0;
				$row = $id ? ALS_DB::get_whitelist_row( $id ) : null;

				if ( ! $row ) {
					return self::failure( 'Entri whitelist tidak ditemukan.' );
				}

				ALS_DB::delete_whitelist( $id );
				ALS_DB::log( 'whitelist_remove', $row->ip_address, '', 'IP dihapus dari whitelist.', 'info' );

				return self::success( 'IP ' . $row->ip_address . ' dihapus dari whitelist.', array( 'whitelist', 'dashboard' ) );

			case 'settings_save':
				$previous = ALS_Settings::all();
				$enabled  = ! empty( $data['login_slug_enabled'] );
				$slug     = isset( $data['login_slug'] ) && is_string( $data['login_slug'] ) ? trim( wp_unslash( $data['login_slug'] ) ) : (string) $previous['login_slug'];

				if ( $enabled ) {
					if ( '' === (string) get_option( 'permalink_structure' ) ) {
						return self::failure( 'URL login kustom memerlukan permalink cantik. Aktifkan dulu di Pengaturan > Permalink.' );
					}

					$slug_error = ALS_Login_Slug::validate_slug( $slug );

					if ( '' !== $slug_error ) {
						return self::failure( $slug_error );
					}
				}

				$saved = ALS_Settings::save( $data );

				ALS_DB::log(
					'settings_saved',
					ALS_Protection::client_ip(),
					self::actor(),
					sprintf(
						'Pengaturan disimpan: %d percobaan akun, %d percobaan IP, jendela %d menit, lockout %d menit.',
						(int) $saved['max_attempts'],
						(int) $saved['ip_max_attempts'],
						(int) $saved['window_minutes'],
						(int) $saved['lockout_minutes']
					),
					'info'
				);

				$slug_changed = (int) $previous['login_slug_enabled'] !== (int) $saved['login_slug_enabled']
					|| (string) $previous['login_slug'] !== (string) $saved['login_slug'];

				if ( $slug_changed && '' !== (string) $saved['login_slug'] ) {
					ALS_DB::log(
						'login_slug_changed',
						ALS_Protection::client_ip(),
						self::actor(),
						sprintf(
							'URL login %s: /%s.',
							$saved['login_slug_enabled'] ? 'diaktifkan' : 'dinonaktifkan',
							(string) $saved['login_slug']
						),
						'warning'
					);
				}

				$message = 'Pengaturan keamanan disimpan.';

				if ( $saved['login_slug_enabled'] && '' !== (string) $saved['login_slug'] ) {
					$message .= ' URL login baru: /' . $saved['login_slug'];
				}

				return self::success( $message, array( 'dashboard' ) );

			case 'logs_clear':
				$count = ALS_DB::clear_logs();
				ALS_DB::log( 'logs_cleared', ALS_Protection::client_ip(), self::actor(), 'Semua log dibersihkan.', 'warning' );

				return self::success( sprintf( '%d baris log dihapus.', $count ), array( 'logs', 'dashboard' ) );

			case 'purge_expired':
				$removed = ALS_DB::purge_expired();
				ALS_DB::log( 'purge', ALS_Protection::client_ip(), self::actor(), sprintf( '%d baris kedaluwarsa dibersihkan.', $removed ), 'info' );

				return self::success( sprintf( '%d baris kedaluwarsa dibersihkan.', $removed ), array( 'blocks', 'blacklist', 'dashboard' ) );

			case 'export_logs':
				$format = isset( $data['export_format'] ) && is_string( $data['export_format'] ) ? sanitize_text_field( $data['export_format'] ) : 'csv';

				$rows = ALS_DB::get_logs( array() );

				if ( 'json' === $format ) {
					$json   = array();
					foreach ( $rows as $row ) {
						$json[] = array(
							'event'       => $row->event,
							'severity'    => $row->severity,
							'ip_address'  => $row->ip_address,
							'city'        => $row->city,
							'country'     => $row->country,
							'username'    => $row->username,
							'message'     => $row->message,
							'created_at'  => $row->created_at,
						);
					}

					$filename = 'als-logs-' . date( 'Y-m-d-H-i-s' ) . '.json';
					$content  = json_encode( $json, JSON_PRETTY_PRINT );

					return array(
						'type'          => 'success',
						'message'       => 'Log dieksportir dalam format JSON.',
						'refresh'       => array(),
						'export_data'   => $content,
						'export_filename' => $filename,
						'export_format' => 'json',
					);
				}

				// Default: CSV
				$csv   = 'event,severity,ip_address,city,country,username,message,created_at' . PHP_EOL;
				$nl    = PHP_EOL;
				foreach ( $rows as $row ) {
					$csv .= '"' . ALS_DB::esc_csv( $row->event ) . '",'
						. '"' . ALS_DB::esc_csv( $row->severity ) . '",'
						. '"' . ALS_DB::esc_csv( $row->ip_address ) . '",'
						. '"' . ALS_DB::esc_csv( $row->city ) . '",'
						. '"' . ALS_DB::esc_csv( $row->country ) . '",'
						. '"' . ALS_DB::esc_csv( $row->username ) . '",'
						. '"' . ALS_DB::esc_csv( $row->message ) . '",'
						. '"' . ALS_DB::esc_csv( $row->created_at ) . '"'
						. $nl;
				}

				$filename = 'als-logs-' . date( 'Y-m-d-H-i-s' ) . '.csv';

				return array(
					'type'          => 'success',
					'message'       => 'Log dieksportir dalam format CSV.',
					'refresh'       => array(),
					'export_data'   => $csv,
					'export_filename' => $filename,
					'export_format' => 'csv',
				);
		}

		return self::failure( 'Aksi tidak dikenal.' );
	}

	/**
	 * Success result.
	 *
	 * @param string $message Message.
	 * @param array  $refresh Panels to refresh.
	 * @return array
	 */
	private static function success( $message, $refresh = array() ) {
		return array(
			'type'    => 'success',
			'message' => $message,
			'refresh' => $refresh,
		);
	}

	/**
	 * Error result.
	 *
	 * @param string $message Message.
	 * @return array
	 */
	private static function failure( $message ) {
		return array(
			'type'    => 'error',
			'message' => $message,
			'refresh' => array(),
		);
	}

	/**
	 * Validate an IP field from the request.
	 *
	 * @param array  $data Request data.
	 * @param string $key  Field name.
	 * @return string Valid IP or empty string.
	 */
	private static function clean_ip( $data, $key ) {
		if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) ) {
			return '';
		}

		$value = trim( wp_unslash( $data[ $key ] ) );

		return filter_var( $value, FILTER_VALIDATE_IP ) ? $value : '';
	}

	/**
	 * Current admin login.
	 *
	 * @return string
	 */
	private static function actor() {
		$user = wp_get_current_user();

		return $user && $user->exists() ? $user->user_login : 'system';
	}

	/* ---------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------ */

	/**
	 * Render the whole screen.
	 *
	 * @return void
	 */
	public static function admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab            = self::current_tab();
		$stats          = ALS_DB::stats();
		$current_ip     = ALS_Protection::client_ip();
		$is_whitelisted = '' !== $current_ip && ALS_DB::is_whitelisted( $current_ip );
		$dashboard      = self::dashboard_html();
		$panels         = array(
			'blocks'    => self::panel_html( 'blocks', self::clean_filters( 'blocks', $_GET ) ),
			'blacklist' => self::panel_html( 'blacklist', self::clean_filters( 'blacklist', $_GET ) ),
			'whitelist' => self::panel_html( 'whitelist', self::clean_filters( 'whitelist', $_GET ) ),
			'logs'      => self::panel_html( 'logs', self::clean_filters( 'logs', $_GET ) ),
		);

		include ALS_DIR . 'includes/views/page.php';
	}

	/**
	 * Dashboard panel markup.
	 *
	 * @return string
	 */
	public static function dashboard_html() {
		$stats  = ALS_DB::stats();
		$series = ALS_DB::series( 7 );
		$recent = ALS_DB::recent_logs( 8 );

		ob_start();
		include ALS_DIR . 'includes/views/dashboard.php';

		return ob_get_clean();
	}

	/**
	 * Fetch the data a panel needs.
	 *
	 * @param string $panel Panel name.
	 * @param array  $args  Filters.
	 * @return array
	 */
	public static function panel_data( $panel, $args ) {
		switch ( $panel ) {
			case 'blocks':
				return ALS_DB::get_blocks( $args );
			case 'blacklist':
				return ALS_DB::get_blacklist( $args );
			case 'whitelist':
				return ALS_DB::get_whitelist( $args );
			case 'logs':
				return ALS_DB::get_logs( $args );
		}

		return array();
	}

	/**
	 * Panel markup.
	 *
	 * @param string $panel Panel name.
	 * @param array  $args  Filters.
	 * @return string
	 */
	public static function panel_html( $panel, $args ) {
		$file = ALS_DIR . 'includes/views/panel-' . $panel . '.php';

		if ( ! is_readable( $file ) ) {
			return '';
		}

		$data = self::panel_data( $panel, $args );

		ob_start();
		include $file;

		return ob_get_clean();
	}

	/**
	 * Print the hidden action, nonce and tab fields.
	 *
	 * @param string $action Action key.
	 * @param string $tab    Current tab.
	 * @return void
	 */
	public static function form_fields( $action, $tab ) {
		wp_nonce_field( 'als_action', 'als_nonce' );
		echo '<input type="hidden" name="als_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="als_tab" value="' . esc_attr( $tab ) . '">';
	}

	/**
	 * Admin URL for a tab.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	public static function tab_url( $tab ) {
		return add_query_arg(
			array(
				'page'    => self::SLUG,
				'als_tab' => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * URL for a filtered panel page.
	 *
	 * @param string $tab    Tab key.
	 * @param array  $args   Filters.
	 * @return string
	 */
	public static function panel_url( $tab, $args ) {
		$query = array(
			'page'    => self::SLUG,
			'als_tab' => $tab,
		);

		if ( ! empty( $args['search'] ) ) {
			$query['q'] = $args['search'];
		}

		if ( ! empty( $args['status'] ) && 'active' !== $args['status'] ) {
			$query['f_status'] = $args['status'];
		}

		if ( ! empty( $args['severity'] ) ) {
			$query['f_sev'] = $args['severity'];
		}

		if ( ! empty( $args['page'] ) && (int) $args['page'] > 1 ) {
			$query['paged'] = (int) $args['page'];
		}

		return add_query_arg( $query, admin_url( 'admin.php' ) );
	}

	/**
	 * Print a compact pager for a list panel.
	 *
	 * Shows the first and last page plus a window around the current one,
	 * so a table with hundreds of pages stays usable.
	 *
	 * @param string $panel Panel name.
	 * @param array  $data  Result from ALS_DB::get_*().
	 * @param array  $args  Filters kept in each link.
	 * @return void
	 */
	public static function pager( $panel, $data, $args = array() ) {
		$pages = isset( $data['pages'] ) ? (int) $data['pages'] : 1;
		$page  = isset( $data['page'] ) ? max( 1, (int) $data['page'] ) : 1;

		if ( $pages < 2 ) {
			return;
		}

		$window = range( max( 1, $page - 2 ), min( $pages, $page + 2 ) );
		$marks  = array_values( array_unique( array_merge( array( 1, $pages ), $window ) ) );
		sort( $marks );

		echo '<nav class="als-pager" aria-label="Navigasi halaman">';

		if ( $page > 1 ) {
			printf(
				'<a class="als-pager__item als-pager__arrow" href="%s" data-als-page="%s" data-page="%d" rel="prev"><span aria-hidden="true">‹</span> Sebelumnya</a>',
				esc_url( self::panel_url( $panel, array_merge( $args, array( 'page' => $page - 1 ) ) ) ),
				esc_attr( $panel ),
				(int) ( $page - 1 )
			);
		}

		$previous = 0;

		foreach ( $marks as $mark ) {
			if ( $previous && $mark > $previous + 1 ) {
				echo '<span class="als-pager__gap" aria-hidden="true">…</span>';
			}

			if ( $mark === $page ) {
				printf(
					'<span class="als-pager__item is-current" aria-current="page">%s</span>',
					esc_html( number_format_i18n( $mark ) )
				);
			} else {
				printf(
					'<a class="als-pager__item" href="%s" data-als-page="%s" data-page="%d">%s</a>',
					esc_url( self::panel_url( $panel, array_merge( $args, array( 'page' => $mark ) ) ) ),
					esc_attr( $panel ),
					(int) $mark,
					esc_html( number_format_i18n( $mark ) )
				);
			}

			$previous = $mark;
		}

		if ( $page < $pages ) {
			printf(
				'<a class="als-pager__item als-pager__arrow" href="%s" data-als-page="%s" data-page="%d" rel="next">Berikutnya <span aria-hidden="true">›</span></a>',
				esc_url( self::panel_url( $panel, array_merge( $args, array( 'page' => $page + 1 ) ) ) ),
				esc_attr( $panel ),
				(int) ( $page + 1 )
			);
		}

		echo '</nav>';
	}

	/**
	 * Format a UTC datetime in the site timezone.
	 *
	 * @param string $gmt UTC datetime.
	 * @return string
	 */
	public static function dt( $gmt ) {
		if ( empty( $gmt ) ) {
			return '—';
		}

		$timestamp = strtotime( $gmt . ' UTC' );

		if ( ! $timestamp ) {
			return '—';
		}

		return date_i18n( 'd M Y, H:i', $timestamp );
	}

	/**
	 * Human label for an event key.
	 *
	 * @param string $event Event key.
	 * @return string
	 */
	public static function event_label( $event ) {
		$labels = array(
			'login_failed'    => 'Login gagal',
			'login_success'   => 'Login berhasil',
			'lockout'         => 'Akun dikunci',
			'ip_blocked'      => 'IP diblokir',
			'unblock'         => 'Blokir dibuka',
			'blacklist_add'   => 'Masuk blacklist',
			'blacklist_remove' => 'Keluar blacklist',
			'whitelist_add'   => 'Masuk whitelist',
			'whitelist_remove' => 'Keluar whitelist',
			'settings_saved'  => 'Pengaturan disimpan',
			'login_slug_changed' => 'URL login diubah',
			'logs_cleared'    => 'Log dibersihkan',
			'purge'           => 'Pembersihan data',
			'plugin_activated' => 'Plugin diaktifkan',
		);

		return isset( $labels[ $event ] ) ? $labels[ $event ] : $event;
	}
}
