<?php
/**
 * wp-admin parts: Tools > IP Lookup, Settings > IPWHOIS.net, the dashboard widget
 * and the "IP lookup" link under each comment.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IPWN_Admin {

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menus' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_filter( 'comment_row_actions', array( __CLASS__, 'comment_link' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( IPWN_DIR . 'ipwhois-net-ip-lookup.php' ), array( __CLASS__, 'action_links' ) );
	}

	public static function menus() {
		add_management_page(
			__( 'IP Lookup', 'ipwhois-net-ip-lookup' ),
			__( 'IP Lookup', 'ipwhois-net-ip-lookup' ),
			'manage_options',
			'ipwn-lookup',
			array( __CLASS__, 'lookup_page' )
		);
		add_options_page(
			__( 'IPWHOIS.net', 'ipwhois-net-ip-lookup' ),
			__( 'IPWHOIS.net', 'ipwhois-net-ip-lookup' ),
			'manage_options',
			'ipwn-settings',
			array( __CLASS__, 'settings_page' )
		);
	}

	public static function styles( $hook ) {
		if ( in_array( $hook, array( 'tools_page_ipwn-lookup', 'index.php' ), true ) ) {
			wp_enqueue_style( 'ipwn-admin', IPWN_URL . 'assets/admin.css', array(), IPWN_VERSION );
		}
	}

	public static function action_links( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'tools.php?page=ipwn-lookup' ) ) . '">' . esc_html__( 'IP Lookup', 'ipwhois-net-ip-lookup' ) . '</a>';
		$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=ipwn-settings' ) ) . '">' . esc_html__( 'Settings', 'ipwhois-net-ip-lookup' ) . '</a>';
		return $links;
	}

	/**
	 * "IP lookup" under a comment: opens the full report for the commenter's IP.
	 */
	public static function comment_link( $actions, $comment ) {
		$ip = isset( $comment->comment_author_IP ) ? (string) $comment->comment_author_IP : '';
		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) || ! current_user_can( 'moderate_comments' ) ) {
			return $actions;
		}
		$actions['ipwn'] = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer" aria-label="%2$s">%3$s</a>',
			esc_url( ipwn_report_url( $ip ) ),
			/* translators: %s: IP address of the comment author */
			esc_attr( sprintf( __( 'Look up %s on IPWHOIS.net (opens in a new tab)', 'ipwhois-net-ip-lookup' ), $ip ) ),
			esc_html__( 'IP lookup', 'ipwhois-net-ip-lookup' )
		);
		return $actions;
	}

	/* ------------------------------------------------------------ Tools > IP Lookup */

	public static function lookup_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$query  = '';
		$result = null;
		if ( isset( $_POST['ipwn_query'] ) ) {
			check_admin_referer( 'ipwn_lookup' );
			$query  = sanitize_text_field( wp_unslash( $_POST['ipwn_query'] ) );
			$result = IPWN_API::lookup( $query );
		}
		?>
		<div class="wrap ipwn">
			<h1><?php esc_html_e( 'IP Lookup', 'ipwhois-net-ip-lookup' ); ?></h1>
			<p><?php esc_html_e( 'Enter an IP address, a domain or a full URL. You get the network, location and blacklist status, with a link to the full report.', 'ipwhois-net-ip-lookup' ); ?></p>
			<form method="post" class="ipwn-form">
				<?php wp_nonce_field( 'ipwn_lookup' ); ?>
				<label class="screen-reader-text" for="ipwn_query"><?php esc_html_e( 'IP address or domain', 'ipwhois-net-ip-lookup' ); ?></label>
				<input type="text" id="ipwn_query" name="ipwn_query" class="regular-text" value="<?php echo esc_attr( $query ); ?>" placeholder="8.8.8.8 or example.com" required>
				<?php submit_button( __( 'Look up', 'ipwhois-net-ip-lookup' ), 'primary', 'submit', false ); ?>
			</form>
			<?php
			if ( is_wp_error( $result ) ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
			} elseif ( is_array( $result ) ) {
				self::render_host( $result );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Result table for one lookup.
	 *
	 * @param array $host The "host" part of the API answer.
	 */
	private static function render_host( $host ) {
		$s    = isset( $host['server'] ) && is_array( $host['server'] ) ? $host['server'] : array();
		$rows = array();

		if ( ! empty( $host['addresses'] ) && 'domain' === ( $host['kind'] ?? '' ) ) {
			$rows[ __( 'Resolves to', 'ipwhois-net-ip-lookup' ) ] = implode( ', ', array_slice( (array) $host['addresses'], 0, 6 ) );
		}
		if ( ! empty( $s['ip'] ) ) {
			$rows[ __( 'IP address', 'ipwhois-net-ip-lookup' ) ] = $s['ip'];
		}
		if ( ! empty( $s['isp'] ) ) {
			$rows[ __( 'Network', 'ipwhois-net-ip-lookup' ) ] = $s['isp'] . ( ! empty( $s['asn'] ) ? ' (AS' . (int) $s['asn'] . ')' : '' );
		}
		if ( ! empty( $s['organization'] ) && ( $s['organization'] !== ( $s['isp'] ?? '' ) ) ) {
			$rows[ __( 'Organization', 'ipwhois-net-ip-lookup' ) ] = $s['organization'];
		}
		if ( ! empty( $s['type'] ) ) {
			$rows[ __( 'Type', 'ipwhois-net-ip-lookup' ) ] = ucfirst( $s['type'] );
		}
		$place = array_filter( array( $s['city'] ?? '', $s['region'] ?? '', $s['country'] ?? '' ) );
		if ( $place ) {
			$rows[ __( 'Location', 'ipwhois-net-ip-lookup' ) ] = implode( ', ', array_unique( $place ) );
		}
		if ( isset( $host['blacklist']['listed'] ) ) {
			$rows[ __( 'Blacklist', 'ipwhois-net-ip-lookup' ) ] = $host['blacklist']['listed'] ? __( 'Listed', 'ipwhois-net-ip-lookup' ) : __( 'Not listed', 'ipwhois-net-ip-lookup' );
		}

		$report = ! empty( $host['report_url'] ) ? $host['report_url'] : ipwn_report_url( $host['query'] ?? '' );
		?>
		<table class="widefat striped ipwn-table">
			<tbody>
			<?php foreach ( $rows as $label => $value ) : ?>
				<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p><a href="<?php echo esc_url( $report ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full report on IPWHOIS.net', 'ipwhois-net-ip-lookup' ); ?></a></p>
		<?php
	}

	/* ------------------------------------------------------------ Dashboard widget */

	public static function dashboard_widget() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'ipwn_server', __( 'Server IP and blacklist', 'ipwhois-net-ip-lookup' ), array( __CLASS__, 'render_dashboard' ) );
		}
	}

	public static function render_dashboard() {
		$refresh = isset( $_GET['ipwn_refresh'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'ipwn_refresh' );
		$check   = $refresh || ! empty( ipwn_settings()['server_check'] );
		$server  = $check ? IPWN_API::server( $refresh ) : IPWN_API::server_cached();

		if ( null === $server ) {
			// Nothing is sent to IPWHOIS.net until the administrator asks for it.
			?>
			<div class="ipwn-dash">
				<p><?php esc_html_e( 'See the public IP of this server, its network and whether it is on the IPWHOIS.net blacklist.', 'ipwhois-net-ip-lookup' ); ?></p>
				<p class="ipwn-meta"><?php esc_html_e( 'Clicking the button sends a request to IPWHOIS.net from this server. Its IP address is seen by the service, as with any web request.', 'ipwhois-net-ip-lookup' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'ipwn_refresh', 1, admin_url( 'index.php' ) ), 'ipwn_refresh' ) ); ?>"><?php esc_html_e( 'Check this server', 'ipwhois-net-ip-lookup' ); ?></a></p>
			</div>
			<?php
			return;
		}

		if ( is_wp_error( $server ) ) {
			echo '<p>' . esc_html( $server->get_error_message() ) . '</p>';
			return;
		}

		$listed = isset( $server['blacklist']['listed'] ) ? (bool) $server['blacklist']['listed'] : null;
		$place  = implode( ', ', array_unique( array_filter( array( $server['city'] ?? '', $server['country'] ?? '' ) ) ) );
		?>
		<div class="ipwn-dash">
			<p class="ipwn-ip"><code><?php echo esc_html( $server['ip'] ); ?></code></p>
			<p>
				<?php echo esc_html( trim( ( $server['isp'] ?? '' ) . ( ! empty( $server['asn'] ) ? ' (AS' . (int) $server['asn'] . ')' : '' ) ) ); ?>
				<?php if ( $place ) : ?><br><?php echo esc_html( $place ); ?><?php endif; ?>
			</p>
			<?php if ( null !== $listed ) : ?>
				<p class="<?php echo $listed ? 'ipwn-bad' : 'ipwn-ok'; ?>">
					<?php
					echo $listed
						? esc_html__( 'This IP is on the IPWHOIS.net blacklist. Mail from this server may be rejected.', 'ipwhois-net-ip-lookup' )
						: esc_html__( 'This IP is not on the IPWHOIS.net blacklist.', 'ipwhois-net-ip-lookup' );
					?>
				</p>
			<?php endif; ?>
			<p class="ipwn-meta">
				<?php
				/* translators: %s: time since the last check, e.g. "2 hours" */
				printf( esc_html__( 'Checked %s ago.', 'ipwhois-net-ip-lookup' ), esc_html( human_time_diff( (int) ( $server['checked'] ?? time() ) ) ) );
				?>
				<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'ipwn_refresh', 1, admin_url( 'index.php' ) ), 'ipwn_refresh' ) ); ?>"><?php esc_html_e( 'Check again', 'ipwhois-net-ip-lookup' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( ipwn_report_url( $server['ip'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full report', 'ipwhois-net-ip-lookup' ); ?></a>
			</p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------ Settings */

	public static function register_settings() {
		register_setting(
			'ipwn_settings_group',
			'ipwn_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(
					'api_key'      => '',
					'credit_link'  => 0,
					'server_check' => 0,
				),
			)
		);
	}

	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$key   = isset( $input['api_key'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $input['api_key'] ) : '';
		$old   = ipwn_settings();
		if ( $key !== $old['api_key'] ) {
			delete_transient( 'ipwn_server' );
		}
		return array(
			'api_key'      => substr( $key, 0, 100 ),
			'credit_link'  => empty( $input['credit_link'] ) ? 0 : 1,
			'server_check' => empty( $input['server_check'] ) ? 0 : 1,
		);
	}

	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = ipwn_settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'IPWHOIS.net', 'ipwhois-net-ip-lookup' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'ipwn_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ipwn_api_key"><?php esc_html_e( 'API key', 'ipwhois-net-ip-lookup' ); ?></label></th>
						<td>
							<input type="text" id="ipwn_api_key" name="ipwn_settings[api_key]" class="regular-text code" value="<?php echo esc_attr( $s['api_key'] ); ?>" autocomplete="off">
							<p class="description">
								<?php esc_html_e( 'Optional. Without a key the plugin uses the free lookups, 200 a day for this server. A free key from ipwhois.net/pricing gives 1,000 a day.', 'ipwhois-net-ip-lookup' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Dashboard widget', 'ipwhois-net-ip-lookup' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="ipwn_settings[server_check]" value="1" <?php checked( 1, (int) $s['server_check'] ); ?>>
								<?php esc_html_e( 'Check this server\'s IP automatically, at most every 12 hours', 'ipwhois-net-ip-lookup' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Off by default. While it is off, the widget contacts IPWHOIS.net only when you click "Check this server".', 'ipwhois-net-ip-lookup' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Credit link', 'ipwhois-net-ip-lookup' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="ipwn_settings[credit_link]" value="1" <?php checked( 1, (int) $s['credit_link'] ); ?>>
								<?php esc_html_e( 'Show a small "IP details by IPWHOIS.net" link under the [ipwhois_my_ip] box', 'ipwhois-net-ip-lookup' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Off by default. Nothing is added to your public pages unless you use the shortcode.', 'ipwhois-net-ip-lookup' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<h2><?php esc_html_e( 'Shortcode', 'ipwhois-net-ip-lookup' ); ?></h2>
			<p><?php esc_html_e( 'Put [ipwhois_my_ip] in a post or page to show visitors their own IP address. It is read from the request your server receives, no outside service is asked.', 'ipwhois-net-ip-lookup' ); ?></p>
		</div>
		<?php
	}
}
