<?php
/**
 * Tahhan JMAP Mailer Admin — settings page, AJAX handlers, asset registration.
 *
 * @package Tahhan_JMAP_Mailer
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Postwave_Admin {

	/* Menu icon: filled envelope SVG (WordPress masks it with fill:currentColor) */
	const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCIgZmlsbD0iY3VycmVudENvbG9yIj48cGF0aCBkPSJNMi4wMDMgNS44ODRMM10gOS44ODJsNy45OTctMy45OThBMiAyIDAgMDAxNiA0SDRhMiAyIDAgMDAtMS45OTcgMS44ODR6Ii8+PHBhdGggZD0iTTE4IDguMTE4bC04IDQtOC00VjE0YTIgMiAwIDAwMiAyaDEyYTIgMiAwIDAwMi0yVjguMTE4eiIvPjwvc3ZnPg==';

	public function __construct() {
		add_action( 'admin_menu',                         array( $this, 'register_page' ) );
		add_action( 'admin_enqueue_scripts',              array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_postwave_test',              array( $this, 'ajax_test' ) );
		add_action( 'admin_post_postwave_save',           array( $this, 'save_settings' ) );
		add_action( 'admin_post_postwave_clear_log',      array( $this, 'clear_log' ) );
		add_action( 'admin_post_postwave_export_log',     array( $this, 'export_log_csv' ) );
		add_action( 'wp_ajax_postwave_fetch_identities',  array( $this, 'ajax_fetch_identities' ) );
		// v1.2 — accounts & routing.
		add_action( 'admin_post_postwave_save_account',   array( $this, 'save_account' ) );
		add_action( 'admin_post_postwave_delete_account', array( $this, 'delete_account' ) );
		add_action( 'admin_post_postwave_save_rule',      array( $this, 'save_rule' ) );
		add_action( 'admin_post_postwave_delete_rule',    array( $this, 'delete_rule' ) );
		add_action( 'admin_post_postwave_reorder_rules',  array( $this, 'reorder_rules' ) );
		add_action( 'wp_ajax_postwave_test_account',      array( $this, 'ajax_test_account' ) );
		// v1.5: stats dashboard + improved log table.
		add_action( 'wp_ajax_postwave_get_stats',           array( $this, 'ajax_get_stats' ) );
		add_action( 'wp_ajax_postwave_get_log',             array( $this, 'ajax_get_log' ) );
		add_action( 'admin_post_postwave_export_log_filtered', array( $this, 'export_log_filtered' ) );
	}

	public function register_page() {
		add_menu_page(
			__( 'Tahhan JMAP Mailer', 'tahhan-jmap-mailer' ),
			__( 'Tahhan JMAP Mailer', 'tahhan-jmap-mailer' ),
			'manage_options',
			'postwave',
			array( $this, 'render_page' ),
			self::MENU_ICON,
			30
		);
	}

	/**
	 * Save all settings via admin-post.php — single handler, all fields always present.
	 * This eliminates the tab data-loss bug that occurs with per-tab Settings API forms.
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}

		check_admin_referer( 'postwave_save' );

		$old = get_option( POSTWAVE_OPTION_KEY, array() );
		$in  = isset( $_POST['postwave'] ) ? (array) wp_unslash( $_POST['postwave'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized individually below

		$settings = array(
			'enabled'          => ! empty( $in['enabled'] ) ? 1 : 0,
			'server_url'       => esc_url_raw( trim( $in['server_url'] ?? '' ) ),
			'username'         => sanitize_text_field( $in['username'] ?? '' ),
			'from_name'        => sanitize_text_field( $in['from_name'] ?? '' ),
			'from_email'       => sanitize_email( $in['from_email'] ?? '' ),
			'test_recipient'   => sanitize_email( $in['test_recipient'] ?? '' ),
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered by sanitization
			'password'         => ! empty( $in['password'] ) ? wp_unslash( $in['password'] ) : ( $old['password'] ?? '' ),
			// v1.1 settings
			'retry_enabled'    => ! empty( $in['retry_enabled'] ) ? 1 : 0,
			'retry_max'        => min( 5, max( 1, (int) ( $in['retry_max'] ?? 3 ) ) ),
			'retry_delay'      => in_array( (int) ( $in['retry_delay'] ?? 300 ), array( 300, 900, 1800, 3600 ), true )
			                        ? (int) $in['retry_delay'] : 300,
			'identity_id'      => sanitize_text_field( $in['identity_id'] ?? '' ),
			'identity_name'    => sanitize_text_field( $in['identity_name'] ?? '' ),
			'identity_email'   => sanitize_email( $in['identity_email'] ?? '' ),
			'tracking_enabled' => ! empty( $in['tracking_enabled'] ) ? 1 : 0,
			// v1.5: log cap (100–10 000 entries).
			'log_cap'          => max( 100, min( 10000, (int) ( $in['log_cap'] ?? 500 ) ) ),
			// Preserve wizard dismissal flag; also mark dismissed when a server_url is saved.
			'wizard_dismissed' => ! empty( $old['wizard_dismissed'] ) || ! empty( $in['server_url'] ) ? 1 : 0,
		);

		update_option( POSTWAVE_OPTION_KEY, $settings );

		$saved_tab = sanitize_key( $in['_tab'] ?? 'general' );
		wp_safe_redirect( add_query_arg(
			array( 'page' => 'postwave', 'saved' => '1', 'tab' => $saved_tab ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_postwave' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'postwave-admin',
			POSTWAVE_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			POSTWAVE_VERSION
		);

		wp_enqueue_script(
			'postwave-admin',
			POSTWAVE_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			POSTWAVE_VERSION,
			true
		);

		// v1.5: stats JS (only on stats tab to avoid unnecessary load).
		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'stats' === $current_tab ) {
			wp_enqueue_script(
				'postwave-stats',
				POSTWAVE_PLUGIN_URL . 'assets/js/postwave-stats.js',
				array( 'postwave-admin' ),
				POSTWAVE_VERSION,
				true
			);
		}

		wp_localize_script( 'postwave-admin', 'postwave', array(
			'ajax_url'           => admin_url( 'admin-ajax.php' ),
			'nonce'              => wp_create_nonce( 'postwave_test' ),
			'identities_nonce'   => wp_create_nonce( 'postwave_fetch_identities' ),
			'test_account_nonce' => wp_create_nonce( 'postwave_test_account' ),
			'stats_nonce'        => wp_create_nonce( 'postwave_get_stats' ),
			'get_log_nonce'      => wp_create_nonce( 'postwave_get_log' ),
			'export_log_nonce'   => wp_create_nonce( 'postwave_export_log_filtered' ),
			'rule_badges'        => Postwave_Mail_Log::get_rule_badge_data(),
			'i18n'               => array(
				'account'      => __( 'Account', 'tahhan-jmap-mailer' ),
				'identity'     => __( 'Identity', 'tahhan-jmap-mailer' ),
				'recipient'    => __( 'Recipient', 'tahhan-jmap-mailer' ),
				'capabilities' => __( 'Capabilities', 'tahhan-jmap-mailer' ),
				'warnings'     => __( 'Warnings', 'tahhan-jmap-mailer' ),
			),
		) );
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$options = get_option( POSTWAVE_OPTION_KEY, array() );

		// Persist wizard dismissal so it doesn't reappear on every page load.
		if ( isset( $_GET['skip_wizard'] ) && '1' === $_GET['skip_wizard'] && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'postwave_skip_wizard' ) ) {
			$options['wizard_dismissed'] = 1;
			update_option( POSTWAVE_OPTION_KEY, $options );
		}

		$stats       = Postwave_Mail_Log::get_stats();
		$tab         = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_setup    = empty( $options['server_url'] ) && empty( $options['wizard_dismissed'] );
		$retry_count = Postwave_Retry_Queue::get_count();
		$accounts    = Postwave_Account_Manager::get_all();
		$rules       = Postwave_Router::get_rules();

		if ( $is_setup ) {
			wp_add_inline_script( 'postwave-admin', "document.getElementById('pw-wizard').classList.add('pw-wizard--active');" );
		}

		include POSTWAVE_PLUGIN_DIR . 'templates/page-settings.php';
	}

	public function clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}
		check_admin_referer( 'postwave_clear_log' );
		Postwave_Mail_Log::clear();
		wp_safe_redirect( add_query_arg( array( 'page' => 'postwave', 'tab' => 'log', 'cleared' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function ajax_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tahhan-jmap-mailer' ) ) );
		}
		check_ajax_referer( 'postwave_test', 'nonce' );

		$options = get_option( POSTWAVE_OPTION_KEY, array() );

		if ( empty( $options['server_url'] ) || empty( $options['username'] ) || empty( $options['password'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Save your server URL, username and password first.', 'tahhan-jmap-mailer' ) ) );
		}

		$client = new Postwave_JMAP_Client( $options['server_url'], $options['username'], $options['password'] );
		$result = $client->discover_session();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$type = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : 'connection';

		if ( 'email' === $type ) {
			$to = ! empty( $options['test_recipient'] ) ? $options['test_recipient']
				: ( ! empty( $options['from_email'] ) ? $options['from_email'] : get_bloginfo( 'admin_email' ) );

			if ( ! Postwave_Mailer::is_hooked() ) {
				new Postwave_Mailer( $options );
			}

			$mail_error    = null;
			$error_handler = function ( $err ) use ( &$mail_error ) { $mail_error = $err; };
			add_action( 'wp_mail_failed', $error_handler );

			$sent = wp_mail(
				$to,
				__( 'Tahhan JMAP Mailer — Test Email', 'tahhan-jmap-mailer' ),
				__( 'This is a test email sent via Tahhan JMAP Mailer. If you received this, JMAP is configured correctly.', 'tahhan-jmap-mailer' )
			);

			remove_action( 'wp_mail_failed', $error_handler );

			if ( $sent ) {
				wp_send_json_success( array( 'message' => __( 'Test email sent!', 'tahhan-jmap-mailer' ), 'recipient' => $to ) );
			}

			$msg = __( 'Failed to send test email.', 'tahhan-jmap-mailer' );
			if ( $mail_error instanceof WP_Error && $mail_error->get_error_message() ) {
				$msg = $mail_error->get_error_message();
			}
			wp_send_json_error( array( 'message' => $msg, 'recipient' => $to ) );
		}

		$session      = $client->get_session();
		$capabilities = array_keys( $session['capabilities'] ?? array() );
		$warnings     = array();

		if ( ! $client->supports_submission() ) {
			$warnings[] = __( 'Server does not advertise urn:ietf:params:jmap:submission. Sending may not work.', 'tahhan-jmap-mailer' );
		}

		$identity       = $client->get_identity( $options['from_email'] ?? '' );
		$identity_label = '';

		if ( is_wp_error( $identity ) ) {
			$warnings[] = $identity->get_error_message();
		} else {
			$identity_label = $identity['name'] ?? '';
			if ( ! empty( $identity['email'] ) ) {
				$identity_label .= $identity_label ? ' <' . $identity['email'] . '>' : $identity['email'];
			}
			if ( ! empty( $identity['id'] ) ) {
				$identity_label .= ' (ID: ' . $identity['id'] . ')';
			}
		}

		wp_send_json_success( array(
			'message'      => __( 'Connection successful!', 'tahhan-jmap-mailer' ),
			'account'      => (string) $client->get_account_id(),
			'identity'     => $identity_label,
			'capabilities' => array_values( $capabilities ),
			'warnings'     => $warnings,
		) );
	}

	/**
	 * Export the mail log as a CSV file download.
	 */
	public function export_log_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}
		check_admin_referer( 'postwave_export_log' );

		$filename = 'tahhan-jmap-mail-log-' . gmdate( 'Y-m-d' ) . '.csv';
		$csv      = Postwave_Mail_Log::to_csv();

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . mb_strlen( $csv, '8bit' ) );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $csv;
		exit;
	}

	// ── v1.2: Accounts ───────────────────────────────────────────────────────

	public function save_account() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}
		check_admin_referer( 'postwave_save_account' );

		$in = isset( $_POST['pw_account'] ) ? (array) wp_unslash( $_POST['pw_account'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized individually below

		$data = array(
			'id'             => sanitize_key( isset( $in['id'] ) ? $in['id'] : '' ),
			'name'           => sanitize_text_field( isset( $in['name'] ) ? $in['name'] : '' ),
			'server_url'     => esc_url_raw( trim( isset( $in['server_url'] ) ? $in['server_url'] : '' ) ),
			'username'       => sanitize_text_field( isset( $in['username'] ) ? $in['username'] : '' ),
			'password'       => isset( $in['password'] ) ? $in['password'] : '', // preserved if empty in Account_Manager::save()
			'identity_id'    => sanitize_text_field( isset( $in['identity_id'] )    ? $in['identity_id']    : '' ),
			'identity_name'  => sanitize_text_field( isset( $in['identity_name'] )  ? $in['identity_name']  : '' ),
			'identity_email' => sanitize_email(      isset( $in['identity_email'] ) ? $in['identity_email'] : '' ),
			'is_primary'     => ( sanitize_key( isset( $in['id'] ) ? $in['id'] : '' ) === 'acc_primary' ),
		);

		$account_id = Postwave_Account_Manager::save( $data );

		// If saving the primary account, sync back to postwave_settings for compat.
		if ( 'acc_primary' === $account_id ) {
			Postwave_Account_Manager::sync_primary_to_settings();
		}

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'postwave', 'tab' => 'accounts', 'saved' => '1' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	public function delete_account() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}
		check_admin_referer( 'postwave_delete_account' );

		$id = sanitize_key( wp_unslash( isset( $_POST['account_id'] ) ? $_POST['account_id'] : '' ) );

		if ( 'acc_primary' === $id ) {
			wp_die( esc_html__( 'The primary account cannot be deleted.', 'tahhan-jmap-mailer' ) );
		}

		Postwave_Account_Manager::delete( $id );

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'postwave', 'tab' => 'accounts', 'deleted' => '1' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	// ── v1.2: Routing ────────────────────────────────────────────────────────

	public function save_rule() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}
		check_admin_referer( 'postwave_save_rule' );

		$in = isset( $_POST['pw_rule'] ) ? (array) wp_unslash( $_POST['pw_rule'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized individually below

		// Parse conditions from flat POST arrays.
		$condition_fields = array_values( (array) ( isset( $in['condition_field'] ) ? $in['condition_field'] : array() ) );
		$condition_values = array_values( (array) ( isset( $in['condition_value'] ) ? $in['condition_value'] : array() ) );
		$conditions       = array();
		foreach ( $condition_fields as $i => $field ) {
			$field = sanitize_key( $field );
			$value = sanitize_text_field( isset( $condition_values[ $i ] ) ? $condition_values[ $i ] : '' );
			if ( $field && '' !== $value ) {
				$conditions[] = array( 'field' => $field, 'value' => $value );
			}
		}

		$data = array(
			'id'                  => sanitize_key( isset( $in['id'] ) ? $in['id'] : '' ),
			'name'                => sanitize_text_field( isset( $in['name'] ) ? $in['name'] : '' ),
			'enabled'             => ! empty( $in['enabled'] ),
			'conditions'          => $conditions,
			'condition_operator'  => sanitize_key( isset( $in['condition_operator'] ) ? $in['condition_operator'] : 'any' ),
			'account_id'          => sanitize_key( isset( $in['account_id'] ) ? $in['account_id'] : 'acc_primary' ),
			'identity_id'         => sanitize_text_field( isset( $in['identity_id'] ) ? $in['identity_id'] : '' ),
			// v1.4: advanced routing
			'from_name'           => sanitize_text_field( isset( $in['from_name'] ) ? $in['from_name'] : '' ),
			'from_email'          => sanitize_email( isset( $in['from_email'] ) ? $in['from_email'] : '' ),
			'fallback_account_id' => sanitize_key( isset( $in['fallback_account_id'] ) ? $in['fallback_account_id'] : '' ),
		);

		Postwave_Router::save_rule( $data );

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'postwave', 'tab' => 'routing', 'saved' => '1' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	public function delete_rule() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}
		check_admin_referer( 'postwave_delete_rule' );

		$id = sanitize_key( wp_unslash( isset( $_POST['rule_id'] ) ? $_POST['rule_id'] : '' ) );
		Postwave_Router::delete_rule( $id );

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'postwave', 'tab' => 'routing', 'deleted' => '1' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	public function reorder_rules() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}
		check_admin_referer( 'postwave_reorder_rules' );

		$ids = array_map( 'sanitize_key', (array) ( isset( $_POST['order'] ) ? $_POST['order'] : array() ) );
		Postwave_Router::reorder_rules( $ids );

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'postwave', 'tab' => 'routing' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	public function ajax_test_account() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tahhan-jmap-mailer' ) ) );
		}
		check_ajax_referer( 'postwave_test_account', 'nonce' );

		$account_id = sanitize_key( isset( $_POST['account_id'] ) ? $_POST['account_id'] : '' );
		$account    = Postwave_Account_Manager::get( $account_id );

		if ( ! $account ) {
			wp_send_json_error( array( 'message' => __( 'Account not found.', 'tahhan-jmap-mailer' ) ) );
		}

		$client = new Postwave_JMAP_Client( $account['server_url'], $account['username'], $account['password'] );
		$result = $client->discover_session();

		$ok = ! is_wp_error( $result );
		Postwave_Account_Manager::set_test_result( $account_id, $ok );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$session      = $client->get_session();
		$capabilities = array_keys( isset( $session['capabilities'] ) ? $session['capabilities'] : array() );

		wp_send_json_success( array(
			'message'      => __( 'Connection successful!', 'tahhan-jmap-mailer' ),
			'capabilities' => count( $capabilities ),
			'account_id'   => $client->get_account_id(),
		) );
	}

	/**
	 * AJAX: fetch JMAP identities from the configured server.
	 */
	public function ajax_fetch_identities() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tahhan-jmap-mailer' ) ) );
		}
		check_ajax_referer( 'postwave_fetch_identities', 'nonce' );

		$options = get_option( POSTWAVE_OPTION_KEY, array() );

		if ( empty( $options['server_url'] ) || empty( $options['username'] ) || empty( $options['password'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Save your server credentials first.', 'tahhan-jmap-mailer' ) ) );
		}

		$client = new Postwave_JMAP_Client( $options['server_url'], $options['username'], $options['password'] );
		$result = $client->discover_session();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$identities = $client->get_all_identities();

		if ( is_wp_error( $identities ) ) {
			wp_send_json_error( array( 'message' => $identities->get_error_message() ) );
		}

		// Return only safe fields.
		$safe = array_map( function( $id ) {
			return array(
				'id'    => sanitize_text_field( $id['id']    ?? '' ),
				'name'  => sanitize_text_field( $id['name']  ?? '' ),
				'email' => sanitize_email(      $id['email'] ?? '' ),
			);
		}, $identities );

		wp_send_json_success( array( 'identities' => $safe ) );
	}

	// ── v1.5: Stats dashboard ─────────────────────────────────────────────────

	public function ajax_get_stats() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tahhan-jmap-mailer' ) ) );
		}
		check_ajax_referer( 'postwave_get_stats', 'nonce' );

		$stats = Postwave_Mail_Log::get_stats_full();
		$chart = Postwave_Mail_Log::get_per_day_stats( 14 );

		wp_send_json_success( array_merge( $stats, array( 'chart' => $chart ) ) );
	}

	public function ajax_get_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tahhan-jmap-mailer' ) ) );
		}
		check_ajax_referer( 'postwave_get_log', 'nonce' );

		$result = Postwave_Mail_Log::get_entries_paged( array(
			'page'     => max( 1, (int) ( $_POST['page']     ?? 1 ) ),
			'per_page' => 25,
			'status'   => sanitize_key( $_POST['status']   ?? '' ),
			'search'   => sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) ),
			'order'    => sanitize_key( $_POST['order']    ?? 'desc' ),
		) );

		wp_send_json_success( $result );
	}

	/**
	 * Filter-aware CSV export (admin-post handler).
	 */
	public function export_log_filtered() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'tahhan-jmap-mailer' ) );
		}
		check_admin_referer( 'postwave_export_log_filtered' );

		$all = Postwave_Mail_Log::get_entries_paged( array(
			'page'     => 1,
			'per_page' => 10000,
			'status'   => sanitize_key( $_POST['status']   ?? '' ),
			'search'   => sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) ),
			'order'    => 'desc',
		) );

		$entries  = $all['rows'] ?? array();
		$cols     = array( 'Date', 'Status', 'Retry', 'From', 'To', 'Subject', 'Error', 'Opened', 'Account ID', 'Identity ID', 'Email ID', 'Attachments' );
		$lines    = array( implode( ',', array_map( array( $this, 'csv_cell' ), $cols ) ) );

		foreach ( $entries as $e ) {
			$retry = '';
			if ( 'retried' === ( $e['retry_status'] ?? '' ) ) {
				$retry = 'retried (' . (int) $e['retry_count'] . 'x)';
			} elseif ( 'exhausted' === ( $e['retry_status'] ?? '' ) ) {
				$retry = 'exhausted (' . (int) $e['retry_count'] . 'x)';
			}
			$opened  = ! empty( $e['opened_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $e['opened_at'] ) : '';
			$lines[] = implode( ',', array_map( array( $this, 'csv_cell' ), array(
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

		$csv      = implode( "\r\n", $lines );
		$filename = 'tahhan-jmap-mail-log-' . gmdate( 'Y-m-d' ) . '.csv';

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . mb_strlen( $csv, '8bit' ) );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $csv;
		exit;
	}

	private function csv_cell( $value ) {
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
