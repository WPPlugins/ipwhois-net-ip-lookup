<?php
/**
 * Talks to the IPWHOIS.net lookup API. Every answer is cached in a transient,
 * so the same address is asked for at most once a day.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IPWN_API {

	const ENDPOINT = 'https://ipwhois.net/api/ext/v1/lookup.php';

	/**
	 * Look up an IP address or a domain.
	 *
	 * @param string $query IP address or hostname.
	 * @return array|WP_Error Parsed "host" part of the answer.
	 */
	public static function lookup( $query ) {
		$query = self::clean_query( $query );
		if ( '' === $query ) {
			return new WP_Error( 'ipwn_bad_query', __( 'Enter an IP address or a domain name.', 'ipwhois-net-ip-lookup' ) );
		}

		$cache_key = 'ipwn_q_' . md5( $query );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$data = self::request( array( 'X-Lookup-Host' => $query ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['host'] ) || ! is_array( $data['host'] ) ) {
			return new WP_Error( 'ipwn_no_data', __( 'No data came back for that address.', 'ipwhois-net-ip-lookup' ) );
		}

		set_transient( $cache_key, $data['host'], DAY_IN_SECONDS );
		return $data['host'];
	}

	/**
	 * The last server check from the cache, without contacting the service.
	 *
	 * @return array|null
	 */
	public static function server_cached() {
		$cached = get_transient( 'ipwn_server' );
		return is_array( $cached ) ? $cached : null;
	}

	/**
	 * The public IP of the server WordPress runs on, its network and blacklist status.
	 *
	 * @param bool $refresh Skip the cache.
	 * @return array|WP_Error
	 */
	public static function server( $refresh = false ) {
		$cache_key = 'ipwn_server';
		if ( ! $refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$data = self::request( array(), array( 'self' => 1 ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['self']['ip'] ) ) {
			return new WP_Error( 'ipwn_no_data', __( 'Could not find the public IP of this server.', 'ipwhois-net-ip-lookup' ) );
		}

		$server = $data['self'];

		// Blacklist status comes with a normal lookup of that address.
		$host = self::request( array( 'X-Lookup-Host' => $server['ip'] ) );
		if ( ! is_wp_error( $host ) && isset( $host['host']['blacklist'] ) ) {
			$server['blacklist'] = $host['host']['blacklist'];
		}
		$server['checked'] = time();

		set_transient( $cache_key, $server, 12 * HOUR_IN_SECONDS );
		return $server;
	}

	/**
	 * Accepts an IP, a hostname or a pasted URL and returns the bare host.
	 *
	 * @param string $query Raw input.
	 * @return string
	 */
	public static function clean_query( $query ) {
		$query = strtolower( trim( wp_unslash( (string) $query ) ) );
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#', $query ) ) {
			$host  = wp_parse_url( $query, PHP_URL_HOST );
			$query = $host ? $host : '';
		}
		$query = trim( $query, "[] \t\n\r" );
		if ( filter_var( $query, FILTER_VALIDATE_IP ) ) {
			return $query;
		}
		$query = preg_replace( '/:\d{1,5}$/', '', $query );
		$query = rtrim( $query, '.' );
		if ( strlen( $query ) > 253 || ! preg_match( '/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $query ) ) {
			return '';
		}
		return $query;
	}

	/**
	 * One GET request to the API.
	 *
	 * @param array $headers Extra headers.
	 * @param array $args    Query arguments.
	 * @return array|WP_Error Decoded JSON.
	 */
	private static function request( $headers = array(), $args = array() ) {
		$settings = ipwn_settings();
		if ( '' !== $settings['api_key'] ) {
			$headers['X-API-Key'] = $settings['api_key'];
		}

		$url      = $args ? add_query_arg( $args, self::ENDPOINT ) : self::ENDPOINT;
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 6,
				'headers'    => $headers,
				'user-agent' => 'IPWHOIS.net WordPress plugin/' . IPWN_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 429 === $code ) {
			return new WP_Error( 'ipwn_limit', __( 'The free daily limit of lookups is used up. It resets tomorrow, or add an API key in the settings.', 'ipwhois-net-ip-lookup' ) );
		}
		if ( 200 !== $code || ! is_array( $body ) || empty( $body['success'] ) ) {
			$msg = is_array( $body ) && ! empty( $body['error']['message'] ) ? $body['error']['message'] : __( 'The lookup service did not answer. Try again in a minute.', 'ipwhois-net-ip-lookup' );
			return new WP_Error( 'ipwn_http', $msg );
		}
		return $body;
	}
}
