<?php
/**
 * Removes the plugin's options and cached lookups.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ipwn_settings' );
delete_transient( 'ipwn_server' );

global $wpdb;
// Cached lookups are transients named ipwn_q_<md5>.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_ipwn_q_' ) . '%', $wpdb->esc_like( '_transient_timeout_ipwn_q_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
