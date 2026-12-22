<?php
/**
 * Tahhan JMAP Mailer DB Migrator — creates and maintains the postwave_mail_log table.
 *
 * @package Tahhan_JMAP_Mailer
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Postwave_DB_Migrator {

	const TABLE_VERSION   = 1;
	const VERSION_OPTION  = 'postwave_log_db_version';
	const MIGRATED_OPTION = 'postwave_log_migrated_v1';
	const CLEANUP_HOOK    = 'postwave_log_cleanup';

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'postwave_mail_log';
	}

	/**
	 * Full setup: create/update table, migrate old option data, schedule cleanup.
	 * Idempotent — safe to call on every activation.
	 */
	public static function run() {
		self::create_or_update_table();
		self::maybe_migrate_from_option();
		self::schedule_cleanup();
	}

	private static function create_or_update_table() {
		global $wpdb;

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		// dbDelta requires: two spaces after PRIMARY KEY, each KEY on its own line.
		$sql = "CREATE TABLE {$table} (
  id varchar(12) NOT NULL,
  sent_at bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  status varchar(10) NOT NULL DEFAULT 'failed',
  mail_to varchar(500) NOT NULL DEFAULT '',
  mail_from varchar(254) NOT NULL DEFAULT '',
  subject varchar(500) NOT NULL DEFAULT '',
  error text NOT NULL,
  attachment_count int(11) UNSIGNED NOT NULL DEFAULT 0,
  account_id varchar(100) NOT NULL DEFAULT '',
  identity_id varchar(100) NOT NULL DEFAULT '',
  email_id varchar(100) NOT NULL DEFAULT '',
  routed_to varchar(100) NOT NULL DEFAULT '',
  retry_count int(11) UNSIGNED NOT NULL DEFAULT 0,
  retry_status varchar(20) DEFAULT NULL,
  opened_at bigint(20) UNSIGNED DEFAULT NULL,
  tracking_token varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY status (status),
  KEY sent_at (sent_at),
  KEY account_id (account_id),
  KEY routed_to (routed_to),
  KEY tracking_token (tracking_token)
) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::VERSION_OPTION, self::TABLE_VERSION, true );
	}

	/**
	 * One-time migration from the old wp_options array to the DB table.
	 */
	private static function maybe_migrate_from_option() {
		if ( get_option( self::MIGRATED_OPTION ) ) {
			return;
		}

		$raw = get_option( 'postwave_mail_log' );
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			update_option( self::MIGRATED_OPTION, 1, true );
			return;
		}

		global $wpdb;
		$table = self::table_name();

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$id = ! empty( $entry['id'] )
				? substr( sanitize_key( $entry['id'] ), 0, 12 )
				: substr( md5( serialize( $entry ) ), 0, 12 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE id = %s LIMIT 1", $id ) );
			if ( $exists ) {
				continue;
			}

			$retry_status = $entry['retry_status'] ?? null;
			if ( ! in_array( $retry_status, array( 'retried', 'exhausted', null ), true ) ) {
				$retry_status = null;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'id'               => $id,
					'sent_at'          => max( 0, (int) ( $entry['timestamp'] ?? 0 ) ),
					'status'           => in_array( $entry['status'] ?? '', array( 'sent', 'failed' ), true ) ? $entry['status'] : 'failed',
					'mail_to'          => sanitize_text_field( $entry['to'] ?? '' ),
					'mail_from'        => sanitize_email( $entry['from'] ?? '' ),
					'subject'          => sanitize_text_field( $entry['subject'] ?? '' ),
					'error'            => sanitize_text_field( $entry['error'] ?? '' ),
					'attachment_count' => max( 0, (int) ( $entry['attachment_count'] ?? 0 ) ),
					'account_id'       => sanitize_text_field( $entry['account_id'] ?? '' ),
					'identity_id'      => sanitize_text_field( $entry['identity_id'] ?? '' ),
					'email_id'         => sanitize_text_field( $entry['email_id'] ?? '' ),
					'routed_to'        => sanitize_text_field( $entry['routed_to'] ?? '' ),
					'retry_count'      => max( 0, (int) ( $entry['retry_count'] ?? 0 ) ),
					'retry_status'     => $retry_status,
					'opened_at'        => ! empty( $entry['opened_at'] ) ? (int) $entry['opened_at'] : null,
					'tracking_token'   => sanitize_text_field( $entry['tracking_token'] ?? '' ),
				),
				array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s' )
			);
		}

		update_option( self::MIGRATED_OPTION, 1, true );
	}

	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::CLEANUP_HOOK );
		}
	}

	public static function unschedule_cleanup() {
		$timestamp = wp_next_scheduled( self::CLEANUP_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CLEANUP_HOOK );
		}
	}

	/**
	 * Cron callback — delete oldest rows beyond the configured cap.
	 */
	public static function run_cleanup() {
		global $wpdb;

		$settings = get_option( POSTWAVE_OPTION_KEY, array() );
		$cap      = max( 100, min( 10000, (int) ( $settings['log_cap'] ?? 500 ) ) );
		$table    = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );

		if ( $total <= $cap ) {
			return;
		}

		$delete = $total - $cap;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` ORDER BY sent_at ASC LIMIT %d", $delete ) );
	}
}
