<?php
/**
 * [ipwhois_my_ip] shows the visitor's own IP address. The address is read from the
 * request the server received; no outside service is contacted.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IPWN_Shortcode {

	public static function init() {
		add_shortcode( 'ipwhois_my_ip', array( __CLASS__, 'render' ) );
	}

	/**
	 * @param array $atts Shortcode attributes: label.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => __( 'Your IP address', 'ipwhois-net-ip-lookup' ),
			),
			$atts,
			'ipwhois_my_ip'
		);

		// REMOTE_ADDR only. Forwarded headers can be set by anyone, so they are not trusted.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		$settings = ipwn_settings();
		$out      = '<div class="ipwn-myip">';
		$out     .= '<span class="ipwn-myip-label">' . esc_html( $atts['label'] ) . '</span> ';
		$out     .= '<strong class="ipwn-myip-value">' . esc_html( $ip ) . '</strong>';
		if ( ! empty( $settings['credit_link'] ) ) {
			$out .= '<br><small><a href="' . esc_url( ipwn_report_url( $ip ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'IP details by IPWHOIS.net', 'ipwhois-net-ip-lookup' ) . '</a></small>';
		}
		$out .= '</div>';

		/*
		 * Pages with this shortcode must not be served from a full-page cache to other
		 * visitors, or they would see someone else's address.
		 */
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared flag read by page cache plugins, the name is fixed.
		}

		return $out;
	}
}
