<?php
/**
 * Plugin Name:       IPWHOIS.net IP Lookup
 * Description:       Look up any IP address or domain from wp-admin, check who sent a comment, and see which network your own server runs on and whether its IP is blacklisted.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            IPWHOIS.net
 * Author URI:        https://ipwhois.net/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ipwhois-net-ip-lookup
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IPWN_VERSION', '1.0.0' );
define( 'IPWN_DIR', plugin_dir_path( __FILE__ ) );
define( 'IPWN_URL', plugin_dir_url( __FILE__ ) );

require_once IPWN_DIR . 'includes/class-ipwn-api.php';
require_once IPWN_DIR . 'includes/class-ipwn-admin.php';
require_once IPWN_DIR . 'includes/class-ipwn-shortcode.php';

add_action( 'plugins_loaded', array( 'IPWN_Admin', 'init' ) );
add_action( 'init', array( 'IPWN_Shortcode', 'init' ) );

register_activation_hook( __FILE__, 'ipwn_activate' );

/**
 * Default options. The credit link is off until the site owner turns it on.
 */
function ipwn_activate() {
	add_option(
		'ipwn_settings',
		array(
			'api_key'      => '',
			'credit_link'  => 0,
			'server_check' => 0,
		)
	);
}

/**
 * Plugin options with defaults filled in.
 *
 * @return array
 */
function ipwn_settings() {
	$opts = get_option( 'ipwn_settings', array() );
	if ( ! is_array( $opts ) ) {
		$opts = array();
	}
	return wp_parse_args(
		$opts,
		array(
			'api_key'      => '',
			'credit_link'  => 0,
			'server_check' => 0,
		)
	);
}

/**
 * Report page on ipwhois.net for an IP address, or the domain page for a hostname.
 *
 * @param string $query IP address or domain.
 * @return string
 */
function ipwn_report_url( $query ) {
	$query = trim( (string) $query );
	if ( filter_var( $query, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		return 'https://ipwhois.net/ipv4/' . rawurlencode( $query );
	}
	if ( filter_var( $query, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
		// A validated IPv6 address holds only hex digits and colons, which are safe in a path.
		return 'https://ipwhois.net/ipv6/' . strtolower( $query );
	}
	return 'https://ipwhois.net/domain/' . rawurlencode( strtolower( $query ) );
}
