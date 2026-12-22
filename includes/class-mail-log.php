<?php
/**
 * Tahhan JMAP Mailer Mail Log — stores send attempt metadata (never message bodies).
 * v1.5.0: backed by {prefix}postwave_mail_log DB table (see class-db-migrator.php).
 *
 * Public API is fully backward-compatible with v1.4.x.
 *
 * @package Tahhan_JMAP_Mailer
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Postwave_Mail_Log {

	// -------------------------------------------------------------------------
	// Core write methods
	// -------------------------------------------------------------------------

	/**
	 * Add a new log entry.
	 *
	 * @param array $entry Raw entry data.
	 * @return string      The generated entry ID.
	 */
	public static function add( array $entry ) {
		global $wpdb;

		$id = substr( md5( microtime( true ) . wp_rand() ), 0, 12 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Postwave_DB_Migrator::table_name(),
			array(
				'id'               => $id,
				'sent_at'          => time(),
				'status'           => ( isset( $entry['status'] ) && 'sent' === $entry['status'] ) ? 'sent' : 'failed',
				'mail_to'          => sanitize_text_field( $entry['to'] ?? '' ),
				'mail_from'        => sanitize_email( $entry['from'] ?? '' ),
				'subject'          => sanitize_text_field( wp_strip_all_tags( $entry['subject'] ?? '' ) ),
				'error'            => sanitize_text_field( $entry['error'] ?? '' ),
				'attachment_count' => max( 0, (int) ( $entry['attachment_count'] ?? 0 ) ),
				'account_id'       => sanitize_text_field( $entry['account_id'] ?? '' ),
				'identity_id'      => sanitize_text_field( $entry['identity_id'] ?? '' ),
				'email_id'         => sanitize_text_field( $entry['email_id'] ?? '' ),
				'routed_to'        => sanitize_text_field( $entry['routed_to'] ?? '' ),
				'retry_count'      => 0,
				'retry_status'     => null,
				'opened_at'        => null,
				'tracking_token'   => sanitize_text_field( $entry['tracking_token'] ?? '' ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s' )
		);

		return $id;
	}

	/**
	 * Update specific fields of an existing log entry by ID.
	 *
	 * @param string $id     Entry ID.
	 * @param array  $fields Associative array of fields to update.
	 * @return bool
	 */
	public static function update_by_id( $id, array $fields ) {
		global $wpdb;

		// Map legacy field names and whitelist allowed updates.
		$col_map = array(
			'status'       => '%s',
			'error'        => '%s',
			'retry_count'  => '%d',
			'retry_status' => '%s',
			'opened_at'    => '%d',
			'email_id'     => '%s',
		);

		$data   = array();
		$format = array();

		foreach ( $fields as $key => $value ) {
			if ( isset( $col_map[ $key ] ) ) {
				$data[ $key ]   = $value;
				$format[]       = $col_map[ $key ];
			}
		}

		if ( empty( $data ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->update(
			Postwave_DB_Migrator::table_name(),
			$data,
			array( 'id' => $id ),
			$format,
			array( '%s' )
		);

		return false !== $rows && $rows > 0;
	}

	/**
	 * Mark a log entry as successfully retried.
	 */
	public static function mark_retry_success( $id, $retry_count ) {
		self::update_by_id( $id, array(
			'status'       => 'sent',
			'retry_count'  => (int) $retry_count,
			'retry_status' => 'retried',
			'error'        => '',
		) );
	}

	/**
	 * Mark a log entry as retry-exhausted (gave up).
	 */
	public static function mark_retry_exhausted( $id, $retry_count ) {
		self::update_by_id( $id, array(
			'retry_count'  => (int) $retry_count,
			'retry_status' => 'exhausted',
		) );
	}

	// -------------------------------------------------------------------------
	// Core read methods (backward-compatible)
	// -------------------------------------------------------------------------

	/**
	 * Get all log entries as an array, newest first.
	 * Shape matches the v1.4 wp_options format: keys `to`, `from`, `timestamp`.
	 *
	 * @return array
	 */
	public static function get_entries() {
		global $wpdb;

		$settings = get_option( POSTWAVE_OPTION_KEY, array() );
		$cap      = max( 100, min( 10000, (int) ( $settings['log_cap'] ?? 500 ) ) );

		$table = Postwave_DB_Migrator::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY sent_at DESC LIMIT %d", $cap ),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'row_to_entry' ), $rows );
	}

	public static function clear() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'TRUNCATE TABLE `' . Postwave_DB_Migrator::table_name() . '`' );
	}

	/**
	 * Basic stats for the header badge (backward-compatible).
	 */
	public static function get_stats() {
		global $wpdb;

		$table = Postwave_DB_Migrator::table_name();
		$now   = time();
		$day   = $now - DAY_IN_SECONDS;
		$week  = $now - WEEK_IN_SECONDS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total,
					SUM(status = 'sent'   AND sent_at >= %d) AS sent_today,
					SUM(status = 'failed' AND sent_at >= %d) AS failed_today,
					SUM(status = 'sent'   AND sent_at >= %d) AS sent_week,
					SUM(status = 'failed' AND sent_at >= %d) AS failed_week
				FROM `{$table}`",
				$day, $day, $week, $week
			),
			ARRAY_A
		);

		return array(
			'total'        => (int) ( $row['total']        ?? 0 ),
			'sent_today'   => (int) ( $row['sent_today']   ?? 0 ),
			'failed_today' => (int) ( $row['failed_today'] ?? 0 ),
			'sent_week'    => (int) ( $row['sent_week']    ?? 0 ),
			'failed_week'  => (int) ( $row['failed_week']  ?? 0 ),
		);
	}

	/**
	 * Export all entries as a CSV string (backward-compatible).
	 */
	public static function to_csv() {
		$entries = self::get_entries();

		$cols    = array( 'Date', 'Status', 'Retry', 'From', 'To', 'Subject', 'Error', 'Opened', 'Account ID', 'Identity ID', 'Email ID', 'Attachments' );
		$lines   = array( implode( ',', array_map( array( __CLASS__, 'csv_cell' ), $cols ) ) );

		foreach ( $entries as $e ) {
			$retry = '';
			if ( 'retried' === ( $e['retry_status'] ?? '' ) ) {
				$retry = 'retried (' . (int) $e['retry_count'] . 'x)';
			} elseif ( 'exhausted' === ( $e['retry_status'] ?? '' ) ) {
				$retry = 'exhausted (' . (int) $e['retry_count'] . 'x)';
			}

			$opened = ! empty( $e['opened_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $e['opened_at'] ) : '';

			$lines[] = implode( ',', array_map( array( __CLASS__, 'csv_cell' ), array(
				gmdate( 'Y-m-d H:i:s', (int) ( $e['timestamp'] ?? 0 ) ),
				$e['status']          ?? '',
				$retry,
				$e['from']            ?? '',
				$e['to']              ?? '',
				$e['subject']         ?? '',
				$e['error']           ?? '',
				$opened,
				$e['account_id']      ?? '',
				$e['identity_id']     ?? '',
				$e['email_id']        ?? '',
				(int) ( $e['attachment_count'] ?? 0 ),
			) ) );
		}

		return implode( "\r\n", $lines );
	}

	// -------------------------------------------------------------------------
	// v1.5.0 — new methods for the stats dashboard and improved log table
	// -------------------------------------------------------------------------

	/**
	 * Paginated, filtered, sortable log entries for the new AJAX log table.
	 *
	 * @param array $args {
	 *   @type int    $page     1-based page number. Default 1.
	 *   @type int    $per_page Rows per page. Default 25, max 100.
	 *   @type string $status   '' | 'sent' | 'failed'. Default ''.
	 *   @type string $search   Search term for mail_to or subject.
	 *   @type string $order    'desc' | 'asc'. Default 'desc'.
	 * }
	 * @return array { rows: array, total: int }
	 */
	public static function get_entries_paged( array $args = array() ) {
		global $wpdb;

		$page     = max( 1, (int) ( $args['page']     ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 25 ) ) );
		$status   = in_array( $args['status'] ?? '', array( 'sent', 'failed', '' ), true ) ? ( $args['status'] ?? '' ) : '';
		$search   = sanitize_text_field( $args['search'] ?? '' );
		$order    = 'asc' === ( $args['order'] ?? '' ) ? 'ASC' : 'DESC';
		$offset   = ( $page - 1 ) * $per_page;

		$table  = Postwave_DB_Migrator::table_name();
		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(mail_to LIKE %s OR subject LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );

		// Count.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
		$total     = empty( $params )
			? (int) $wpdb->get_var( $total_sql ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
			: (int) $wpdb->get_var( $wpdb->prepare( $total_sql, $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared

		// Rows.
		$rows_params   = array_merge( $params, array( $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows_sql      = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY sent_at {$order} LIMIT %d OFFSET %d";
		$rows = empty( $rows_params )
			? $wpdb->get_results( $rows_sql, ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
			: $wpdb->get_results( $wpdb->prepare( $rows_sql, $rows_params ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'rows'  => array_map( array( __CLASS__, 'row_to_entry' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Full stats for the v1.5.0 stats dashboard.
	 *
	 * @return array
	 */
	public static function get_stats_full() {
		global $wpdb;

		$table = Postwave_DB_Migrator::table_name();
		$now   = time();
		$day   = $now - DAY_IN_SECONDS;
		$week  = $now - WEEK_IN_SECONDS;
		$month = $now - ( 30 * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$totals = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total,
					SUM(status = 'sent') AS total_sent,
					SUM(status = 'failed') AS total_failed,
					SUM(status = 'sent'   AND sent_at >= %d) AS sent_today,
					SUM(status = 'failed' AND sent_at >= %d) AS failed_today,
					SUM(status = 'sent'   AND sent_at >= %d) AS sent_week,
					SUM(status = 'failed' AND sent_at >= %d) AS failed_week,
					SUM(status = 'sent'   AND sent_at >= %d) AS sent_month,
					SUM(opened_at IS NOT NULL AND sent_at >= %d) AS opened_month,
					SUM(tracking_token != '' AND status = 'sent' AND sent_at >= %d) AS trackable_month
				FROM `{$table}`",
				$day, $day, $week, $week, $month, $month, $month
			),
			ARRAY_A
		);

		$open_rate = 0;
		if ( ! empty( $totals['trackable_month'] ) ) {
			$open_rate = round( 100 * (int) $totals['opened_month'] / (int) $totals['trackable_month'], 1 );
		}

		// Per-account breakdown (last 30 days).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$per_account = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT account_id, COUNT(*) AS total, SUM(status='sent') AS sent, SUM(status='failed') AS failed
				FROM `{$table}` WHERE sent_at >= %d AND account_id != ''
				GROUP BY account_id ORDER BY total DESC LIMIT 20",
				$month
			),
			ARRAY_A
		);

		// Per-rule breakdown (last 30 days).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$per_rule = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT routed_to, COUNT(*) AS total, SUM(status='sent') AS sent, SUM(status='failed') AS failed
				FROM `{$table}` WHERE sent_at >= %d AND routed_to != ''
				GROUP BY routed_to ORDER BY total DESC LIMIT 20",
				$month
			),
			ARRAY_A
		);

		return array(
			'total'        => (int) ( $totals['total']        ?? 0 ),
			'total_sent'   => (int) ( $totals['total_sent']   ?? 0 ),
			'total_failed' => (int) ( $totals['total_failed'] ?? 0 ),
			'sent_today'   => (int) ( $totals['sent_today']   ?? 0 ),
			'failed_today' => (int) ( $totals['failed_today'] ?? 0 ),
			'sent_week'    => (int) ( $totals['sent_week']    ?? 0 ),
			'failed_week'  => (int) ( $totals['failed_week']  ?? 0 ),
			'sent_month'   => (int) ( $totals['sent_month']   ?? 0 ),
			'open_rate'    => $open_rate,
			'per_account'  => is_array( $per_account ) ? $per_account : array(),
			'per_rule'     => is_array( $per_rule ) ? $per_rule : array(),
		);
	}

	/**
	 * Sent/failed counts per calendar day for the last N days (chart data).
	 *
	 * @param int $days Number of days (1–90).
	 * @return array Array of ['date' => 'Y-m-d', 'sent' => int, 'failed' => int].
	 */
	public static function get_per_day_stats( $days = 14 ) {
		global $wpdb;

		$days  = max( 1, min( 90, (int) $days ) );
		$since = time() - ( $days * DAY_IN_SECONDS );
		$table = Postwave_DB_Migrator::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					DATE(FROM_UNIXTIME(sent_at)) AS day,
					SUM(status = 'sent') AS sent,
					SUM(status = 'failed') AS failed
				FROM `{$table}`
				WHERE sent_at >= %d
				GROUP BY day
				ORDER BY day ASC",
				$since
			),
			ARRAY_A
		);

		// Fill in missing days so the chart always has a full range.
		$by_date = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$by_date[ $row['day'] ] = array(
					'sent'   => (int) $row['sent'],
					'failed' => (int) $row['failed'],
				);
			}
		}

		$result = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date = gmdate( 'Y-m-d', time() - ( $i * DAY_IN_SECONDS ) );
			$result[] = array(
				'date'   => $date,
				'sent'   => $by_date[ $date ]['sent']   ?? 0,
				'failed' => $by_date[ $date ]['failed'] ?? 0,
			);
		}

		return $result;
	}

	/**
	 * Returns sent/failed counts per routing rule for the last 7 days.
	 * Used to render badges in the Routing tab (loaded via wp_localize_script).
	 *
	 * @return array Keyed by routed_to (rule/account ID).
	 */
	public static function get_rule_badge_data() {
		global $wpdb;

		$since = time() - WEEK_IN_SECONDS;
		$table = Postwave_DB_Migrator::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT routed_to, SUM(status='sent') AS sent, SUM(status='failed') AS failed
				FROM `{$table}`
				WHERE sent_at >= %d AND routed_to != ''
				GROUP BY routed_to",
				$since
			),
			ARRAY_A
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$total = (int) $row['sent'] + (int) $row['failed'];
				$result[ $row['routed_to'] ] = array(
					'sent'      => (int) $row['sent'],
					'failed'    => (int) $row['failed'],
					'total'     => $total,
					'fail_pct'  => $total > 0 ? round( 100 * (int) $row['failed'] / $total, 1 ) : 0,
				);
			}
		}

		return $result;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Convert a DB row to the legacy entry shape (backward-compatible keys).
	 */
	private static function row_to_entry( array $row ) {
		return array(
			'id'               => $row['id'],
			'timestamp'        => (int) $row['sent_at'],
			'status'           => $row['status'],
			'to'               => $row['mail_to'],
			'from'             => $row['mail_from'],
			'subject'          => $row['subject'],
			'error'            => $row['error'],
			'attachment_count' => (int) $row['attachment_count'],
			'account_id'       => $row['account_id'],
			'identity_id'      => $row['identity_id'],
			'email_id'         => $row['email_id'],
			'routed_to'        => $row['routed_to'],
			'retry_count'      => (int) $row['retry_count'],
			'retry_status'     => $row['retry_status'],
			'opened_at'        => ! empty( $row['opened_at'] ) ? (int) $row['opened_at'] : null,
			'tracking_token'   => $row['tracking_token'],
		);
	}

	private static function csv_cell( $value ) {
		$value = (string) $value;
		if ( isset( $value[0] ) && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ) {
			$value = "'" . $value;
		}
		if ( false !== strpos( $value, ',' ) || false !== strpos( $value, '"' ) || false !== strpos( $value, "\n" ) ) {
			$value = '"' . str_replace( '"', '""', $value ) . '"';
		}
		return $value;
	}
}
