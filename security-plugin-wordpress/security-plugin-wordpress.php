<?php
/**
 * Plugin Name:       Security Plugin WordPress
 * Plugin URI:        https://github.com/danar112/Security-Plugin-Wordpress
 * Description:       Perlindungan login berlapis: pembatas percobaan, lockout otomatis, blacklist &amp; whitelist IP, URL login kustom, dan log aktivitas dengan dasbor yang rapi.
 * Version:           1.5.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Danar Mubarak
 * Author URI:        https://danar.id
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       security-plugin-wordpress
 * Domain Path:       /languages
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ALS_VERSION', '1.5.2' );
define( 'ALS_FILE', __FILE__ );
define( 'ALS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ALS_URL', plugin_dir_url( __FILE__ ) );
define( 'ALS_BASENAME', plugin_basename( __FILE__ ) );

require_once ALS_DIR . 'includes/class-als-settings.php';
require_once ALS_DIR . 'includes/class-als-db.php';
require_once ALS_DIR . 'includes/class-als-protection.php';
require_once ALS_DIR . 'includes/class-als-login-slug.php';
require_once ALS_DIR . 'includes/class-als-admin.php';
require_once ALS_DIR . 'includes/class-als-ajax.php';
require_once ALS_DIR . 'includes/class-als-updater.php';

register_activation_hook( __FILE__, array( 'ALS_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ALS_DB', 'deactivate' ) );

/**
 * Boot the plugin once every other plugin is loaded.
 *
 * @return void
 */
function als_bootstrap() {
	ALS_DB::maybe_upgrade();
	ALS_DB::maybe_schedule_cleanup();

	ALS_Updater::init();

	new ALS_Protection();
	new ALS_Login_Slug();

	// Domain protection
	$domain_allowed = ALS_Settings::get( 'domain_allowed' );
	if ( ! empty( $domain_allowed ) ) {
		$allowed = get_option( 'als_allowed_domain' );
		$current_host = parse_url( home_url(), PHP_URL_HOST );
		if ( '' !== $allowed && $allowed !== $current_host ) {
			ALS_DB::deactivate();
			wp_safe_redirect( admin_url( 'admin.php?page=plugins.php&page_status=all&_wpnonce=' . wp_create_nonce( 'als_notice_throttle' ) ), 302 );
		}
	}

	if ( is_admin() ) {
		ALS_Admin::init();
		ALS_Ajax::init();

		// Custom admin footer text (remove "Thank you for creating with WordPress.Version 7.2")
		add_filter( 'admin_footer_text', function() {
			return '<span id="footer-thankyou"><strong>Security Plugin WordPress</strong> · Dibuat oleh Danar Mubarak · <a href="https://danar.id" target="_blank" rel="noopener noreferrer">danar.id</a></span>';
		} );
		add_filter( 'update_footer', function() {
			return '';
		} );
	}
}
add_action( 'plugins_loaded', 'als_bootstrap' );
