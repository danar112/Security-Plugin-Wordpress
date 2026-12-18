<?php
/**
 * AJAX endpoint used by the dashboard.
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the `als_ajax` requests: runs an action and returns fresh markup.
 */
class ALS_Ajax {

	/**
	 * Register the AJAX hook.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_als_ajax', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Dispatch one request.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! check_ajax_referer( 'als_action', 'nonce', false ) ) {
			wp_send_json_error(
				array( 'message' => 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.' ),
				403
			);
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Anda tidak memiliki izin untuk tindakan ini.' ), 403 );
		}

		$action = isset( $_POST['als_action'] ) ? sanitize_key( wp_unslash( $_POST['als_action'] ) ) : '';

		if ( 'panel' === $action ) {
			self::send_panel();
		}

		$result = ALS_Admin::process_action( $action, $_POST );

		$data = array(
			'message' => $result['message'],
			'type'    => $result['type'],
			'panels'  => array(),
		);

		if ( isset( $result['export_data'] ) && isset( $result['export_filename'] ) ) {
			$data['export_data']   = $result['export_data'];
			$data['export_filename'] = $result['export_filename'];
		}

		foreach ( (array) $result['refresh'] as $panel ) {
			if ( 'dashboard' === $panel ) {
				continue;
			}

			$html = ALS_Admin::panel_html( $panel, ALS_Admin::clean_filters( $panel, $_POST ) );

			if ( '' !== $html ) {
				$data['panels'][ $panel ] = $html;
			}
		}

		if ( in_array( 'dashboard', (array) $result['refresh'], true ) ) {
			$data['dashboard'] = ALS_Admin::dashboard_html();
			$data['stats']     = self::stat_values();
		}

		wp_send_json_success( $data );
	}

	/**
	 * Return one panel, used by search, filters and pagination.
	 *
	 * @return void
	 */
	private static function send_panel() {
		$panel = isset( $_POST['panel'] ) ? sanitize_key( wp_unslash( $_POST['panel'] ) ) : '';

		if ( ! in_array( $panel, array( 'blocks', 'blacklist', 'whitelist', 'logs' ), true ) ) {
			wp_send_json_error( array( 'message' => 'Panel tidak dikenal.' ), 400 );
		}

		$filters = ALS_Admin::clean_filters( $panel, $_POST );
		$markup  = ALS_Admin::panel_html( $panel, $filters );

		if ( '' === $markup ) {
			wp_send_json_error( array( 'message' => 'Panel tidak dapat dimuat.' ), 500 );
		}

		wp_send_json_success(
			array(
				'panel'  => $panel,
				'html'   => $markup,
				'url'    => ALS_Admin::panel_url( $panel, $filters ),
				'stats'  => self::stat_values(),
			)
		);
	}

	/**
	 * Stat card values, already formatted for display.
	 *
	 * @return array<string,string>
	 */
	private static function stat_values() {
		$stats   = ALS_DB::stats();
		$values  = array();

		foreach ( $stats as $key => $value ) {
			$values[ $key ] = number_format_i18n( (int) $value );
		}

		return $values;
	}
}
