<?php
/**
 * Plugin Name: Tahhan JMAP Mailer
 * Plugin URI:  https://github.com/Tahhan-nl/tahhan-jmap-mailer
 * Description: Sends WordPress emails via the modern JMAP protocol (RFC 8620/8621). No SMTP ports needed — works with Stalwart, Fastmail, Cyrus and more. Includes live connection testing and full mail logging.
 * Version:     1.5.0
 * Author:      Tahhan
 * Author URI:  https://tahhan.nl
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tahhan-jmap-mailer
 * Domain Path: /languages
 * Requires at least: 6.4
 * Tested up to: 7.2
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap: defines constants and loads all includes.
 *
 * @package Tahhan_JMAP_Mailer
 * @license GPL-2.0-or-later
 */

define( 'POSTWAVE_VERSION',      '1.5.0' );
define( 'POSTWAVE_PLUGIN_DIR',   plugin_dir_path( __FILE__ ) );
define( 'POSTWAVE_PLUGIN_URL',   plugin_dir_url( __FILE__ ) );
define( 'POSTWAVE_PLUGIN_BASE',  plugin_basename( __FILE__ ) );
define( 'POSTWAVE_OPTION_KEY',    'postwave_settings' );
define( 'POSTWAVE_LOG_OPTION',    'postwave_mail_log' );
define( 'POSTWAVE_RETRY_OPTION',  'postwave_retry_queue' );
define( 'POSTWAVE_ACCOUNTS_OPTION', 'postwave_accounts' );
define( 'POSTWAVE_ROUTING_OPTION',  'postwave_routing_rules' );

require_once POSTWAVE_PLUGIN_DIR . 'includes/class-db-migrator.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-jmap-client.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-mail-log.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-retry-queue.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-open-tracker.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-account-manager.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-router.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-integration-woocommerce.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-mailer.php';
require_once POSTWAVE_PLUGIN_DIR . 'includes/class-admin.php';

function postwave_init() {
	if ( is_admin() ) {
		new Postwave_Admin();
	}

	Postwave_Retry_Queue::init();
	Postwave_Open_Tracker::init();

	// Initialize integrations when relevant plugins are active.
	if ( class_exists( 'WooCommerce' ) ) {
		Postwave_Integration_WooCommerce::init();
	}

	$options = get_option( POSTWAVE_OPTION_KEY, array() );
	if ( ! empty( $options['enabled'] ) && ! empty( $options['server_url'] ) ) {
		new Postwave_Mailer( $options );
	}
}
add_action( 'plugins_loaded', 'postwave_init' );

function postwave_action_links( $links ) {
	$url  = esc_url( admin_url( 'admin.php?page=postwave' ) );
	array_unshift( $links, '<a href="' . $url . '">' . esc_html__( 'Settings', 'tahhan-jmap-mailer' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . POSTWAVE_PLUGIN_BASE, 'postwave_action_links' );

function postwave_activate() {
	if ( false === get_option( POSTWAVE_OPTION_KEY ) ) {
		add_option( POSTWAVE_OPTION_KEY, array(
			'enabled'          => 0,
			'server_url'       => '',
			'username'         => '',
			'password'         => '',
			'from_name'        => get_bloginfo( 'name' ),
			'from_email'       => get_bloginfo( 'admin_email' ),
			'test_recipient'   => get_bloginfo( 'admin_email' ),
			// v1.1 defaults
			'retry_enabled'    => 0,
			'retry_max'        => 3,
			'retry_delay'      => 300,
			'identity_id'      => '',
			'identity_name'    => '',
			'identity_email'   => '',
			'tracking_enabled' => 0,
		) );
	}

	// Ensure new defaults are present for existing installs.
	$existing = get_option( POSTWAVE_OPTION_KEY, array() );
	$defaults = array(
		'retry_enabled'    => 0,
		'retry_max'        => 3,
		'retry_delay'      => 300,
		'identity_id'      => '',
		'identity_name'    => '',
		'identity_email'   => '',
		'tracking_enabled' => 0,
		'log_cap'          => 500,
	);
	$merged = array_merge( $defaults, $existing );
	if ( $merged !== $existing ) {
		update_option( POSTWAVE_OPTION_KEY, $merged );
	}

	Postwave_Retry_Queue::schedule();

	// v1.2: migrate existing settings to account manager.
	Postwave_Account_Manager::maybe_migrate();

	// v1.5: create/update DB table and migrate old wp_options log.
	Postwave_DB_Migrator::run();
}
register_activation_hook( __FILE__, 'postwave_activate' );

function postwave_deactivate() {
	Postwave_Retry_Queue::unschedule();
	Postwave_DB_Migrator::unschedule_cleanup();
}
register_deactivation_hook( __FILE__, 'postwave_deactivate' );

add_action( 'postwave_log_cleanup', array( 'Postwave_DB_Migrator', 'run_cleanup' ) );
