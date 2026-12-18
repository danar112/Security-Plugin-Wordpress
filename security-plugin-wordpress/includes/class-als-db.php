<?php
/**
 * Database schema and queries.
 *
 * All timestamps are stored in UTC (`gmdate`) and compared against
 * `UTC_TIMESTAMP()` so the plugin keeps working whatever the site timezone is.
 *
 * @package SecurityPluginWordpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data access layer for attempts, blacklist, whitelist and logs.
 */
class ALS_DB {

	/**
	 * Schema version. Bump when the tables change.
	 */
	const DB_VERSION = '1.0.1';

	/**
	 * Option storing the installed schema version.
	 */
	const DB_VERSION_OPTION = 'als_db_version';

	/**
	 * Request level whitelist cache.
	 *
	 * @var array<string,bool>
	 */
	private static $whitelist_cache = array();

	/**
	 * Request level blacklist cache.
	 *
	 * @var array<string,bool>
	 */
	private static $blacklist_cache = array();

	/**
	 * Request level geolocation cache.
	 *
	 * @var array<string,array{country:string,city:string}>
	 */
	private static $geo_cache = array();

	/**
	 * Fully qualified table name.
	 *
	 * @param string $name Short name: attempts, blacklist, whitelist, logs.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'als_' . $name;
	}

	/**
	 * Current time in UTC, MySQL format.
	 *
	 * @return string
	 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Seconds left until a stored UTC datetime, never negative.
	 *
	 * Computed in PHP so the query works on every database backend
	 * (TIMESTAMPDIFF is not available outside MySQL).
	 *
	 * @param string $until UTC datetime.
	 * @return int
	 */
	public static function seconds_left( $until ) {
		$timestamp = strtotime( (string) $until . ' UTC' );

		if ( ! $timestamp ) {
			return 0;
		}

		return max( 0, $timestamp - time() );
	}

	/**
	 * Start of the current site day, converted to UTC.
	 *
	 * @return string
	 */
	public static function day_start() {
		$local_midnight = current_time( 'Y-m-d' ) . ' 00:00:00';

		return get_gmt_from_date( $local_midnight );
	}

	/**
	 * Create the tables and seed the defaults. Runs on activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install();

		if ( ! get_option( ALS_Settings::OPTION ) ) {
			add_option( ALS_Settings::OPTION, ALS_Settings::defaults() );
		}

		$whitelist = self::table( 'whitelist' );
		global $wpdb;

		// Keep loopback addresses usable so a site can never lock out its own
		// local tools (WP-CLI, cron, health checks).
		$loopback = array(
			'127.0.0.1' => 'Localhost (IPv4)',
			'::1'       => 'Localhost (IPv6)',
		);

		foreach ( $loopback as $als_ip => $als_label ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$whitelist} WHERE ip_address = %s LIMIT 1", $als_ip )
			);

			if ( ! $exists ) {
				$wpdb->insert(
					$whitelist,
					array(
						'ip_address' => $als_ip,
						'label'      => $als_label,
						'added_by'   => 'system',
						'created_at' => self::now(),
					),
					array( '%s', '%s', '%s', '%s' )
				);
			}
		}

		self::maybe_schedule_cleanup();

		self::log( 'plugin_activated', '', '', 'Plugin diaktifkan.', 'info' );
	}

	/**
	 * Make sure the daily maintenance job is scheduled.
	 *
	 * Activation normally registers it, but the cron entry can be lost after
	 * a migration or a database restore. Repairing it on boot keeps the
	 * cleanup working without requiring a deactivate/activate cycle.
	 *
	 * @return void
	 */
	public static function maybe_schedule_cleanup() {
		if ( ! wp_next_scheduled( 'als_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'als_daily_cleanup' );
		}
	}

	/**
	 * Clear the scheduled cleanup. Runs on deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( ALS_Settings::get( 'plugin_lock_enabled' ) ) {
			add_action( 'admin_notices', function() {
				echo '<div class="notice notice-warning"><p>Plugin lock aktif. Deaktivasi tidak dipermitted.</p></div>';
			});
			return;
		}

		wp_clear_scheduled_hook( 'als_daily_cleanup' );
	}

	/**
	 * Escape value for CSV output.
	 *
	 * @param mixed $value Value to escape.
	 * @return string
	 */
	public static function esc_csv( $value ) {
		if ( null === $value ) {
			return '';
		}
		$str = (string) $value;
		return str_replace( '"', '""', $str );
	}

	/**
	 * Install tables when the schema version changed.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}

		self::install();
	}

	/**
	 * Create or update the four tables with dbDelta.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$attempts  = self::table( 'attempts' );
		$blacklist = self::table( 'blacklist' );
		$whitelist = self::table( 'whitelist' );
		$logs      = self::table( 'logs' );

		$sql = array();

		$sql[] = "CREATE TABLE {$attempts} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ip_address varchar(45) NOT NULL DEFAULT '',
			username varchar(100) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'failed',
			locked_until datetime DEFAULT NULL,
			user_agent varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY ip_address (ip_address),
			KEY username (username),
			KEY status (status),
			KEY locked_until (locked_until),
			KEY created_at (created_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$blacklist} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ip_address varchar(45) NOT NULL,
			reason text NULL,
			added_by varchar(100) NOT NULL DEFAULT '',
			is_permanent tinyint(1) NOT NULL DEFAULT 1,
			expires_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY ip_address (ip_address),
			KEY expires_at (expires_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$whitelist} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ip_address varchar(45) NOT NULL,
			label varchar(191) NOT NULL DEFAULT '',
			added_by varchar(100) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY ip_address (ip_address)
		) {$charset};";

		$sql[] = "CREATE TABLE {$logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event varchar(50) NOT NULL DEFAULT '',
			severity varchar(10) NOT NULL DEFAULT 'info',
			ip_address varchar(45) NOT NULL DEFAULT '',
			country varchar(2) NOT NULL DEFAULT '',
			city varchar(100) NOT NULL DEFAULT '',
			username varchar(191) NOT NULL DEFAULT '',
			message text NULL,
			created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY event (event),
			KEY severity (severity),
			KEY ip_address (ip_address),
			KEY created_at (created_at)
		) {$charset};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/* ---------------------------------------------------------------------
	 * Logging
	 * ------------------------------------------------------------------ */

	/**
	 * Write one audit log row.
	 *
	 * @param string $event    Machine event name.
	 * @param string $ip       Client IP, may be empty.
	 * @param string $username Username, may be empty.
	 * @param string $message  Human readable description.
	 * @param string $severity info|warning|critical.
	 * @param string $country  Country code, optional.
	 * @param string $city     City name, optional.
	 * @return void
	 */
	public static function log( $event, $ip = '', $username = '', $message = '', $severity = 'info', $country = '', $city = '' ) {
		global $wpdb;

		$allowed   = array( 'info', 'warning', 'critical' );
		$severity  = in_array( $severity, $allowed, true ) ? $severity : 'info';
		$table     = self::table( 'logs' );

		// Amankan lokasi IP ketika geolokasi diaktifkan dan belum disediakan.
		if ( ALS_Settings::get( 'geo_lookup' ) && '' === $country && '' === $city && '' !== $ip ) {
			$geo = self::geo_lookup( $ip );
			$country = $geo['country'] ?? '';
			$city    = $geo['city'] ?? '';
		}

		$wpdb->insert(
			$table,
			array(
				'event'      => substr( (string) $event, 0, 50 ),
				'severity'   => $severity,
				'ip_address' => substr( (string) $ip, 0, 45 ),
				'country'    => substr( (string) $country, 0, 2 ),
				'city'       => substr( (string) $city, 0, 100 ),
				'username'   => substr( (string) $username, 0, 191 ),
				'message'    => (string) $message,
				'created_at' => self::now(),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Look up country and city for an IP via ip-api.com (request cached).
	 *
	 * @param string $ip Client IP.
	 * @return array{country:string,city:string}
	 */
	public static function geo_lookup( $ip ) {
		if ( '' === $ip ) {
			return array( 'country' => '', 'city' => '' );
		}

		if ( array_key_exists( $ip, self::$geo_cache ) ) {
			return self::$geo_cache[ $ip ];
		}

		$result = array( 'country' => '', 'city' => '' );

		$response = wp_remote_get(
			'http://ip-api.com/json/' . rawurlencode( $ip ),
			array( 'timeout' => 3 )
		);

		if ( is_wp_error( $response ) ) {
			self::$geo_cache[ $ip ] = $result;
			return $result;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_array( $data ) && 'success' === ( $data['status'] ?? '' ) ) {
			$result = array(
				'country' => isset( $data['countryCode'] ) ? sanitize_text_field( (string) $data['countryCode'] ) : '',
				'city'    => isset( $data['city'] ) ? sanitize_text_field( (string) $data['city'] ) : '',
			);
		}

		self::$geo_cache[ $ip ] = $result;

		return $result;
	}

	/* ---------------------------------------------------------------------
	 * Attempts and locks
	 * ------------------------------------------------------------------ */

	/**
	 * Store one login attempt.
	 *
	 * @param string      $ip       Client IP.
	 * @param string      $username Username tried.
	 * @param string      $status   failed|success|locked|blocked.
	 * @param string|null $until    UTC datetime for locks.
	 * @return void
	 */
	public static function record_attempt( $ip, $username, $status = 'failed', $until = null ) {
		global $wpdb;

		$table = self::table( 'attempts' );

		$data = array(
			'ip_address' => substr( (string) $ip, 0, 45 ),
			'username'   => substr( (string) $username, 0, 100 ),
			'status'     => substr( (string) $status, 0, 20 ),
			'created_at' => self::now(),
		);

		$formats = array( '%s', '%s', '%s', '%s' );

		if ( null !== $until ) {
			$data['locked_until'] = $until;
			$formats[]            = '%s';
		}

		$data['user_agent'] = substr( (string) ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '' ), 0, 255 );
		$formats[]          = '%s';

		$wpdb->insert( $table, $data, $formats );
	}

	/**
	 * Count failed attempts inside the rolling window.
	 *
	 * @param string      $ip       Client IP.
	 * @param string|null $username Limit to one username, or null for the whole IP.
	 * @param int         $minutes  Window size.
	 * @return int
	 */
	public static function count_failures( $ip, $username, $minutes ) {
		global $wpdb;

		$table = self::table( 'attempts' );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( max( 1, (int) $minutes ) * MINUTE_IN_SECONDS ) );

		if ( null === $username || '' === $username ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE ip_address = %s AND status = 'failed' AND created_at > %s",
					$ip,
					$since
				)
			);
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE ip_address = %s AND username = %s AND status = 'failed' AND created_at > %s",
				$ip,
				$username,
				$since
			)
		);
	}

	/**
	 * Find an active lock for this IP (and optionally username).
	 *
	 * @param string $ip       Client IP.
	 * @param string $username Username, empty to check IP-wide blocks only.
	 * @return object|null Row with `seconds_left`.
	 */
	public static function active_lock( $ip, $username = '' ) {
		global $wpdb;

		if ( '' === $ip ) {
			return null;
		}

		$table  = self::table( 'attempts' );
		$params = array( $ip, self::now() );

		$sql = "SELECT * FROM {$table}
			WHERE ip_address = %s
				AND locked_until IS NOT NULL
				AND locked_until > %s
				AND ( status = 'blocked'";

		if ( '' !== $username ) {
			$sql      .= " OR ( status = 'locked' AND username = %s )";
			$params[] = $username;
		}

		$sql .= ' ) ORDER BY locked_until DESC LIMIT 1';

		$row = $wpdb->get_row( $wpdb->prepare( $sql, $params ) );

		if ( ! $row ) {
			return null;
		}

		$row->seconds_left = self::seconds_left( $row->locked_until );

		return $row;
	}

	/**
	 * Create or extend a lock.
	 *
	 * @param string $ip       Client IP.
	 * @param string $username Username for account locks, empty for IP blocks.
	 * @param int    $minutes  Lock duration.
	 * @param string $scope    user|ip.
	 * @return string UTC expiry.
	 */
	public static function create_lock( $ip, $username, $minutes, $scope = 'user' ) {
		global $wpdb;

		$table    = self::table( 'attempts' );
		$until    = gmdate( 'Y-m-d H:i:s', time() + ( max( 1, (int) $minutes ) * MINUTE_IN_SECONDS ) );
		$username = 'ip' === $scope ? '' : (string) $username;
		$status   = 'ip' === $scope ? 'blocked' : 'locked';

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE ip_address = %s AND username = %s AND status = %s AND locked_until > %s ORDER BY id DESC LIMIT 1",
				$ip,
				$username,
				$status,
				self::now()
			)
		);

		if ( $existing ) {
			$wpdb->update(
				$table,
				array( 'locked_until' => $until ),
				array( 'id' => (int) $existing ),
				array( '%s' ),
				array( '%d' )
			);

			return $until;
		}

		$wpdb->insert(
			$table,
			array(
				'ip_address'   => substr( (string) $ip, 0, 45 ),
				'username'     => substr( $username, 0, 100 ),
				'status'       => $status,
				'locked_until' => $until,
				'user_agent'   => substr( (string) ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '' ), 0, 255 ),
				'created_at'   => self::now(),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $until;
	}

	/**
	 * Remove locks and failure history after a successful login.
	 *
	 * @param string $ip       Client IP.
	 * @param string $username Username that logged in.
	 * @return void
	 */
	public static function clear_failures( $ip, $username ) {
		global $wpdb;

		$table = self::table( 'attempts' );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE ip_address = %s AND username = %s AND status IN ( 'failed', 'locked' )",
				$ip,
				$username
			)
		);

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE ip_address = %s AND status = 'blocked'",
				$ip
			)
		);
	}

	/**
	 * Lift every block for an IP (and optionally a single account).
	 *
	 * @param string $ip       Client IP.
	 * @param string $username Optional username, empty removes the whole IP.
	 * @return void
	 */
	public static function unblock( $ip, $username = '' ) {
		global $wpdb;

		$table = self::table( 'attempts' );

		if ( '' !== $username ) {
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE ip_address = %s AND username = %s AND status IN ( 'failed', 'locked' )",
					$ip,
					$username
				)
			);

			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE ip_address = %s AND status IN ( 'failed', 'locked', 'blocked' )",
				$ip
			)
		);
	}

	/**
	 * Paginated list of locks.
	 *
	 * @param array $args search, status, page, per_page.
	 * @return array{rows:array,total:int,pages:int,page:int,per:int,args:array}
	 */
	public static function get_blocks( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'status'   => 'active',
				'page'     => 1,
				'per_page' => 20,
			)
		);

		$table  = self::table( 'attempts' );
		$where  = array( 'locked_until IS NOT NULL' );
		$params = array();
		$now    = self::now();

		if ( 'active' === $args['status'] ) {
			$where[]  = 'locked_until > %s';
			$params[] = $now;
		} elseif ( 'expired' === $args['status'] ) {
			$where[]  = 'locked_until <= %s';
			$params[] = $now;
		}

		if ( '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '( ip_address LIKE %s OR username LIKE %s )';
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$per   = max( 1, min( 100, (int) $args['per_page'] ) );
		$pages = max( 1, (int) ceil( $total / $per ) );
		$page  = min( max( 1, (int) $args['page'] ), $pages );

		$list_sql = "SELECT * FROM {$table}
			WHERE {$where_sql}
			ORDER BY locked_until DESC, id DESC
			LIMIT %d OFFSET %d";

		$query_params = array_merge( $params, array( $per, ( $page - 1 ) * $per ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( $list_sql, $query_params ) );
		$rows         = is_array( $rows ) ? $rows : array();

		foreach ( $rows as $row ) {
			$row->seconds_left = self::seconds_left( $row->locked_until );
		}

		return array(
			'rows'  => $rows,
			'total' => $total,
			'pages' => $pages,
			'page'  => $page,
			'per'   => $per,
			'args'  => $args,
		);
	}

	/* ---------------------------------------------------------------------
	 * Blacklist
	 * ------------------------------------------------------------------ */

	/**
	 * Add or refresh a blacklist entry.
	 *
	 * @param string $ip     Client IP.
	 * @param string $reason Free text reason.
	 * @param int    $hours  Duration in hours, 0 means permanent.
	 * @param string $by     Who added it.
	 * @return bool
	 */
	public static function add_blacklist( $ip, $reason, $hours, $by ) {
		global $wpdb;

		$table = self::table( 'blacklist' );
		$hours = max( 0, (int) $hours );

		if ( $hours > 0 ) {
			$expires = gmdate( 'Y-m-d H:i:s', time() + ( $hours * HOUR_IN_SECONDS ) );
			$sql     = $wpdb->prepare(
				"REPLACE INTO {$table} ( ip_address, reason, added_by, is_permanent, expires_at, created_at ) VALUES ( %s, %s, %s, 0, %s, %s )",
				$ip,
				$reason,
				$by,
				$expires,
				self::now()
			);
		} else {
			$sql = $wpdb->prepare(
				"REPLACE INTO {$table} ( ip_address, reason, added_by, is_permanent, expires_at, created_at ) VALUES ( %s, %s, %s, 1, NULL, %s )",
				$ip,
				$reason,
				$by,
				self::now()
			);
		}

		$result = $wpdb->query( $sql );

		self::$blacklist_cache = array();

		return false !== $result;
	}

	/**
	 * Delete a blacklist row by id.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function delete_blacklist( $id ) {
		global $wpdb;

		$result = $wpdb->delete( self::table( 'blacklist' ), array( 'id' => (int) $id ), array( '%d' ) );

		self::$blacklist_cache = array();

		return (bool) $result;
	}

	/**
	 * Delete every blacklist row for one IP.
	 *
	 * Used when an IP is added to the whitelist, so the two lists can never
	 * disagree about the same address.
	 *
	 * @param string $ip Client IP.
	 * @return bool Whether a row was removed.
	 */
	public static function delete_blacklist_ip( $ip ) {
		global $wpdb;

		if ( '' === $ip ) {
			return false;
		}

		$result = $wpdb->delete( self::table( 'blacklist' ), array( 'ip_address' => $ip ), array( '%s' ) );

		self::$blacklist_cache = array();

		return (bool) $result;
	}

	/**
	 * Fetch one blacklist row.
	 *
	 * @param int $id Row id.
	 * @return object|null
	 */
	public static function get_blacklist_row( $id ) {
		global $wpdb;

		$table = self::table( 'blacklist' );

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", (int) $id )
		);
	}

	/**
	 * Is the IP currently blacklisted?
	 *
	 * @param string $ip Client IP.
	 * @return bool
	 */
	public static function is_blacklisted( $ip ) {
		global $wpdb;

		if ( '' === $ip ) {
			return false;
		}

		if ( array_key_exists( $ip, self::$blacklist_cache ) ) {
			return self::$blacklist_cache[ $ip ];
		}

		$table = self::table( 'blacklist' );
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE ip_address = %s AND ( is_permanent = 1 OR expires_at IS NULL OR expires_at > %s ) LIMIT 1",
				$ip,
				self::now()
			)
		);

		self::$blacklist_cache[ $ip ] = (bool) $found;

		return self::$blacklist_cache[ $ip ];
	}

	/**
	 * Paginated blacklist.
	 *
	 * @param array $args search, page, per_page.
	 * @return array{rows:array,total:int,pages:int,page:int,per:int,args:array}
	 */
	public static function get_blacklist( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'page'     => 1,
				'per_page' => 20,
			)
		);

		$table  = self::table( 'blacklist' );
		$where  = array( '1=1' );
		$params = array();

		if ( '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '( ip_address LIKE %s OR reason LIKE %s )';
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$per   = max( 1, min( 100, (int) $args['per_page'] ) );
		$pages = max( 1, (int) ceil( $total / $per ) );
		$page  = min( max( 1, (int) $args['page'] ), $pages );

		$list_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results(
			$wpdb->prepare( $list_sql, array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) )
		);

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'pages' => $pages,
			'page'  => $page,
			'per'   => $per,
			'args'  => $args,
		);
	}

	/* ---------------------------------------------------------------------
	 * Whitelist
	 * ------------------------------------------------------------------ */

	/**
	 * Add or refresh a whitelist entry.
	 *
	 * @param string $ip    Client IP.
	 * @param string $label Note shown in the table.
	 * @param string $by    Who added it.
	 * @return bool
	 */
	public static function add_whitelist( $ip, $label, $by ) {
		global $wpdb;

		$table = self::table( 'whitelist' );
		$label = substr( (string) $label, 0, 191 );

		$result = $wpdb->query(
			$wpdb->prepare(
				"REPLACE INTO {$table} ( ip_address, label, added_by, created_at ) VALUES ( %s, %s, %s, %s )",
				$ip,
				$label,
				$by,
				self::now()
			)
		);

		self::$whitelist_cache = array();

		return false !== $result;
	}

	/**
	 * Delete a whitelist row by id.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function delete_whitelist( $id ) {
		global $wpdb;

		$result = $wpdb->delete( self::table( 'whitelist' ), array( 'id' => (int) $id ), array( '%d' ) );

		self::$whitelist_cache = array();

		return (bool) $result;
	}

	/**
	 * Fetch one whitelist row.
	 *
	 * @param int $id Row id.
	 * @return object|null
	 */
	public static function get_whitelist_row( $id ) {
		global $wpdb;

		$table = self::table( 'whitelist' );

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", (int) $id )
		);
	}

	/**
	 * Is the IP whitelisted?
	 *
	 * @param string $ip Client IP.
	 * @return bool
	 */
	public static function is_whitelisted( $ip ) {
		global $wpdb;

		if ( '' === $ip ) {
			return false;
		}

		if ( array_key_exists( $ip, self::$whitelist_cache ) ) {
			return self::$whitelist_cache[ $ip ];
		}

		$table = self::table( 'whitelist' );
		$found = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE ip_address = %s LIMIT 1", $ip )
		);

		self::$whitelist_cache[ $ip ] = (bool) $found;

		return self::$whitelist_cache[ $ip ];
	}

	/**
	 * Paginated whitelist.
	 *
	 * @param array $args search, page, per_page.
	 * @return array{rows:array,total:int,pages:int,page:int,per:int,args:array}
	 */
	public static function get_whitelist( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'page'     => 1,
				'per_page' => 20,
			)
		);

		$table  = self::table( 'whitelist' );
		$where  = array( '1=1' );
		$params = array();

		if ( '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '( ip_address LIKE %s OR label LIKE %s )';
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$per   = max( 1, min( 100, (int) $args['per_page'] ) );
		$pages = max( 1, (int) ceil( $total / $per ) );
		$page  = min( max( 1, (int) $args['page'] ), $pages );

		$list_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results(
			$wpdb->prepare( $list_sql, array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) )
		);

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'pages' => $pages,
			'page'  => $page,
			'per'   => $per,
			'args'  => $args,
		);
	}

	/* ---------------------------------------------------------------------
	 * Logs
	 * ------------------------------------------------------------------ */

	/**
	 * Paginated activity log.
	 *
	 * @param array $args search, severity, page, per_page.
	 * @return array{rows:array,total:int,pages:int,page:int,per:int,args:array}
	 */
	public static function get_logs( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'severity' => '',
				'page'     => 1,
				'per_page' => 25,
			)
		);

		$table  = self::table( 'logs' );
		$where  = array( '1=1' );
		$params = array();

		if ( in_array( $args['severity'], array( 'info', 'warning', 'critical' ), true ) ) {
			$where[]  = 'severity = %s';
			$params[] = $args['severity'];
		}

		if ( '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '( ip_address LIKE %s OR username LIKE %s OR message LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$per   = max( 1, min( 200, (int) $args['per_page'] ) );
		$pages = max( 1, (int) ceil( $total / $per ) );
		$page  = min( max( 1, (int) $args['page'] ), $pages );

		$list_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results(
			$wpdb->prepare( $list_sql, array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) )
		);

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'pages' => $pages,
			'page'  => $page,
			'per'   => $per,
			'args'  => $args,
		);
	}

	/**
	 * Latest log rows for the dashboard.
	 *
	 * @param int $limit How many.
	 * @return array
	 */
	public static function recent_logs( $limit = 8 ) {
		global $wpdb;

		$table = self::table( 'logs' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", max( 1, (int) $limit ) )
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete every log row.
	 *
	 * @return int Rows removed.
	 */
	public static function clear_logs() {
		global $wpdb;

		$table = self::table( 'logs' );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		$wpdb->query( "DELETE FROM {$table}" );

		return $count;
	}

	/* ---------------------------------------------------------------------
	 * Statistics and maintenance
	 * ------------------------------------------------------------------ */

	/**
	 * Dashboard counters.
	 *
	 * @return array<string,int>
	 */
	public static function stats() {
		global $wpdb;

		$attempts  = self::table( 'attempts' );
		$blacklist = self::table( 'blacklist' );
		$whitelist = self::table( 'whitelist' );
		$logs      = self::table( 'logs' );
		$day       = self::day_start();
		$now       = self::now();

		return array(
			'blocked_now'    => (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT( DISTINCT ip_address ) FROM {$attempts} WHERE locked_until > %s AND status IN ( 'locked', 'blocked' )", $now )
			),
			'attempts_today' => (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$attempts} WHERE status IN ( 'failed', 'success' ) AND created_at >= %s", $day )
			),
			'failed_today'   => (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$attempts} WHERE status = 'failed' AND created_at >= %s", $day )
			),
			'lockouts_today' => (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$logs} WHERE event IN ( 'lockout', 'ip_blocked' ) AND created_at >= %s", $day )
			),
			'blacklist'      => (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$blacklist} WHERE is_permanent = 1 OR expires_at IS NULL OR expires_at > %s", $now )
			),
			'whitelist'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$whitelist}" ),
		);
	}

	/**
	 * Daily totals for the last N days, oldest first.
	 *
	 * @param int $days Number of days.
	 * @return array<int,array{date:string,label:string,total:int,failed:int}>
	 */
	public static function series( $days = 7 ) {
		global $wpdb;

		$days  = max( 1, (int) $days );
		$table = self::table( 'attempts' );
		$since = gmdate( 'Y-m-d 00:00:00', time() - ( ( $days - 1 ) * DAY_IN_SECONDS ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE( created_at ) AS day, COUNT(*) AS total,
					SUM( CASE WHEN status = 'failed' THEN 1 ELSE 0 END ) AS failed
				FROM {$table}
				WHERE created_at >= %s AND status IN ( 'failed', 'success' )
				GROUP BY DATE( created_at )",
				$since
			)
		);

		$map = array();

		foreach ( (array) $rows as $row ) {
			$map[ $row->day ] = array( (int) $row->total, (int) $row->failed );
		}

		$series = array();

		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$timestamp = time() - ( $i * DAY_IN_SECONDS );
			$key       = gmdate( 'Y-m-d', $timestamp );

			$series[] = array(
				'date'   => $key,
				'label'  => date_i18n( 'D', strtotime( $key . ' 12:00:00 UTC' ) ),
				'total'  => isset( $map[ $key ] ) ? $map[ $key ][0] : 0,
				'failed' => isset( $map[ $key ] ) ? $map[ $key ][1] : 0,
			);
		}

		return $series;
	}

	/**
	 * Remove old logs, old attempts and expired blacklist rows.
	 *
	 * @param int $retention_days How long to keep history.
	 * @return void
	 */
	public static function purge( $retention_days ) {
		global $wpdb;

		$days      = max( 1, (int) $retention_days );
		$attempts  = self::table( 'attempts' );
		$blacklist = self::table( 'blacklist' );
		$logs      = self::table( 'logs' );
		$old       = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$now       = self::now();

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$logs} WHERE created_at < %s", $old ) );

		/*
		 * Drop old history, but never a row that still backs an active lock.
		 * The retention window can be shorter than the lockout duration, and
		 * deleting the row would silently lift the block.
		 */
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$attempts} WHERE created_at < %s AND ( locked_until IS NULL OR locked_until < %s )",
				$old,
				$now
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$attempts} WHERE locked_until IS NOT NULL AND locked_until < %s AND status IN ( 'locked', 'blocked' )",
				$now
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$blacklist} WHERE is_permanent = 0 AND expires_at IS NOT NULL AND expires_at < %s",
				$now
			)
		);

		self::$blacklist_cache = array();
	}

	/**
	 * Remove expired locks and blacklist rows right now.
	 *
	 * @return int Number of rows removed.
	 */
	public static function purge_expired() {
		global $wpdb;

		$attempts  = self::table( 'attempts' );
		$blacklist = self::table( 'blacklist' );
		$now       = self::now();
		$removed   = 0;

		$removed += (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$attempts} WHERE locked_until IS NOT NULL AND locked_until < %s AND status IN ( 'locked', 'blocked' )",
				$now
			)
		);

		$removed += (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$blacklist} WHERE is_permanent = 0 AND expires_at IS NOT NULL AND expires_at < %s",
				$now
			)
		);

		self::$blacklist_cache = array();

		return $removed;
	}
}
