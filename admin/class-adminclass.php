<?php
/**
 * Admin class for the plugin.
 *
 * @package Custom_404_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class.
 */
class AdminClass {

	/**
	 * Helpers instance.
	 *
	 * @var Helpers
	 */
	private $helpers;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->helpers = Helpers::singleton();
	}

	/**
	 * Registers the admin menu pages.
	 */
	public function create_menu() {
		if ( current_user_can( 'manage_options' ) ) {
			add_menu_page( esc_html__( 'Custom 404 Pro', 'custom-404-pro' ), esc_html__( 'Custom 404 Pro', 'custom-404-pro' ), 'manage_options', 'c4p-main', array( $this, 'page_logs' ), 'dashicons-chart-bar' );
			add_submenu_page( 'c4p-main', esc_html__( 'Logs', 'custom-404-pro' ), esc_html__( 'Logs', 'custom-404-pro' ), 'manage_options', 'c4p-main', array( $this, 'page_logs' ) );
			add_submenu_page( 'c4p-main', esc_html__( 'Settings', 'custom-404-pro' ), esc_html__( 'Settings', 'custom-404-pro' ), 'manage_options', 'c4p-settings', array( $this, 'page_settings' ) );
			add_submenu_page( 'c4p-main', esc_html__( 'About', 'custom-404-pro' ), esc_html__( 'About', 'custom-404-pro' ), 'manage_options', 'c4p-about', array( $this, 'page_about' ) );
		}
	}

	/**
	 * Renders the Logs admin page.
	 */
	public function page_logs() {
		require_once __DIR__ . '/class-logsclass.php';
		include 'views/logs.php';
	}

	/**
	 * Renders the Settings admin page.
	 */
	public function page_settings() {
		include 'views/settings.php';
	}

	/**
	 * Renders the About admin page.
	 */
	public function page_about() {
		include 'views/about.php';
	}

	/**
	 * Returns the version string used to cache-bust admin assets.
	 *
	 * Tied to the plugin version so that a release always invalidates the
	 * browser cache. The previous hardcoded '3.2.0' meant users kept running
	 * stale CSS and JS through every update since that release.
	 *
	 * @since 3.15.6
	 * @return string Asset version string.
	 */
	public static function asset_version(): string {
		return defined( 'CUSTOM_404_PRO_VERSION' ) ? CUSTOM_404_PRO_VERSION : '3.2.0';
	}

	/**
	 * Enqueues admin stylesheets for plugin pages.
	 */
	public function enqueue_styles() {
		if ( current_user_can( 'manage_options' ) ) {
			if ( array_key_exists( 'page', $_REQUEST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$request = sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( 'c4p-settings' === $request || 'c4p-main' === $request || 'c4p-about' === $request ) {
					wp_enqueue_style( 'custom-404-pro-admin-css', plugin_dir_url( __FILE__ ) . 'css/custom-404-pro-admin.css', array(), self::asset_version() );
				}
			}
		}
	}

	/**
	 * Enqueues admin scripts for plugin pages.
	 */
	public function enqueue_scripts() {
		if ( current_user_can( 'manage_options' ) ) {
			if ( array_key_exists( 'page', $_REQUEST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$request = sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( 'c4p-settings' === $request || 'c4p-main' === $request ) {
					wp_enqueue_script( 'custom-404-pro-admin-js', plugin_dir_url( __FILE__ ) . 'js/custom-404-pro-admin.js', array( 'jquery' ), self::asset_version(), false );
				}
			}
		}
	}

	/**
	 * Shows the notice a plugin redirect asked for.
	 *
	 * Redirects carry a short code (c4p-notice=saved), never the message text.
	 * Before 3.16.3 the text itself travelled in the URL, so anyone could craft
	 * a link that showed an administrator any message they liked, inside
	 * wp-admin and styled as a genuine notice. Unknown codes show nothing, and
	 * notices only appear on the plugin's own screens.
	 *
	 * @since 3.16.3 Reads a notice code instead of message text.
	 */
	public function custom_404_pro_notices() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['c4p-notice'], $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; the code selects one of a fixed set of messages.
			return;
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 !== strpos( $page, 'c4p-' ) ) {
			return;
		}
		$count  = isset( $_GET['c4p-count'] ) ? absint( wp_unslash( $_GET['c4p-count'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice = self::notice_message( sanitize_key( wp_unslash( $_GET['c4p-notice'] ) ), $count ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( null === $notice ) {
			return;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notice[0] ),
			esc_html( $notice[1] )
		);
	}

	/**
	 * Returns the notice type and message for a notice code.
	 *
	 * @since 3.16.3
	 * @param string $code  Notice code.
	 * @param int    $count Number the message reports, where it has one.
	 * @return array{0: string, 1: string}|null Notice type and message, or null for an unknown code.
	 */
	public static function notice_message( string $code, int $count = 0 ): ?array {
		switch ( $code ) {
			case 'saved':
				return array( 'success', __( 'Saved!', 'custom-404-pro' ) );
			case 'invalid-url':
				return array( 'error', __( 'Please enter a valid URL starting with http:// or https://.', 'custom-404-pro' ) );
			case 'logs-deleted':
				return array( 'success', __( 'Log(s) successfully deleted!', 'custom-404-pro' ) );
			case 'logs-none-selected':
				return array( 'warning', __( 'Please select a few logs to delete and try again.', 'custom-404-pro' ) );
			case 'logs-all-deleted':
				return array( 'success', __( 'All Logs successfully deleted!', 'custom-404-pro' ) );
			case 'logs-pruned':
				return array(
					'success',
					sprintf(
						/* translators: %d: number of log rows pruned */
						_n( 'Pruned %d log row.', 'Pruned %d log rows.', $count, 'custom-404-pro' ),
						$count
					),
				);
		}
		return null;
	}

	/**
	 * Lets WordPress strip the notice parameters from the address bar once shown.
	 *
	 * Without this, reloading the page or bookmarking it repeats the notice.
	 *
	 * @since 3.16.3
	 * @param string[] $args Query args core removes.
	 * @return string[]
	 */
	public function removable_query_args( $args ): array {
		$args   = (array) $args;
		$args[] = 'c4p-notice';
		$args[] = 'c4p-count';
		return $args;
	}

	/**
	 * Redirects to a plugin screen with a notice, then exits.
	 *
	 * @since 3.16.3
	 * @param string $page   Admin page slug.
	 * @param string $notice Notice code, see notice_message().
	 * @param array  $args   Extra query args, such as tab or c4p-count.
	 */
	private function redirect_with_notice( string $page, string $notice, array $args = array() ) {
		$url = add_query_arg(
			array_merge( array( 'page' => $page ), $args, array( 'c4p-notice' => $notice ) ),
			admin_url( 'admin.php' )
		);
		if ( wp_safe_redirect( $url ) ) {
			exit;
		}
	}

	/**
	 * Handles the global redirect settings form submission.
	 */
	public function form_settings_global_redirect() {
		if ( check_admin_referer( 'form-settings-global-redirect', 'form-settings-global-redirect' ) && current_user_can( 'manage_options' ) ) {
			$mode = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( $_POST['mode'] ) ) : '';
			$page = isset( $_POST['mode_page'] ) ? sanitize_text_field( wp_unslash( $_POST['mode_page'] ) ) : '';
			$url  = isset( $_POST['mode_url'] ) ? self::sanitize_redirect_url( wp_unslash( $_POST['mode_url'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_redirect_url() runs esc_url_raw().
			if ( 'url' === $mode && '' === $url ) {
				$this->redirect_with_notice( 'c4p-settings', 'invalid-url', array( 'tab' => 'global-redirect' ) );
				return;
			}
			self::update_mode( $mode, $page, $url );
			$this->redirect_with_notice( 'c4p-settings', 'saved', array( 'tab' => 'global-redirect' ) );
		}
	}

	/**
	 * Handles the general settings form submission.
	 */
	public function form_settings_general() {
		if ( check_admin_referer( 'form-settings-general', 'form-settings-general' ) && current_user_can( 'manage_options' ) ) {
			$send_email                = isset( $_POST['send_email'] ) ? sanitize_text_field( wp_unslash( $_POST['send_email'] ) ) : '';
			$logging_enabled           = isset( $_POST['logging_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['logging_enabled'] ) ) : '';
			$log_ip                    = isset( $_POST['log_ip'] ) ? sanitize_text_field( wp_unslash( $_POST['log_ip'] ) ) : '';
			$field_redirect_error_code = isset( $_POST['redirect_error_code'] ) ? absint( wp_unslash( $_POST['redirect_error_code'] ) ) : 302;
			$allowed_codes             = array( 301, 302, 307, 308 );
			$field_redirect_error_code = in_array( $field_redirect_error_code, $allowed_codes, true ) ? $field_redirect_error_code : 302;
			$allowed_cooldowns         = array( 900, 1800, 3600, 21600, 86400 );
			$raw_cooldown              = isset( $_POST['email_cooldown'] ) ? absint( wp_unslash( $_POST['email_cooldown'] ) ) : HOUR_IN_SECONDS;
			$field_email_cooldown      = in_array( $raw_cooldown, $allowed_cooldowns, true ) ? $raw_cooldown : HOUR_IN_SECONDS;
			$log_retention_count = isset( $_POST['log_retention_count'] ) ? absint( wp_unslash( $_POST['log_retention_count'] ) ) : 0;
			$log_retention_days  = isset( $_POST['log_retention_days'] ) ? absint( wp_unslash( $_POST['log_retention_days'] ) ) : 0;
			$this->helpers->update_settings(
				array(
					'send_email'          => ( 'on' === $send_email ),
					'logging_enabled'     => ( 'enabled' === $logging_enabled ),
					'log_ip'              => ( 'on' === $log_ip ),
					'redirect_error_code' => $field_redirect_error_code,
					'email_cooldown'      => $field_email_cooldown,
					'log_retention_count' => $log_retention_count,
					'log_retention_days'  => $log_retention_days,
				)
			);
			$this->redirect_with_notice( 'c4p-settings', 'saved', array( 'tab' => 'general' ) );
		}
	}

	/**
	 * Handles admin-side log actions (delete, export).
	 */
	public function custom_404_pro_admin_init() {
		if ( current_user_can( 'manage_options' ) ) {
			$action = self::requested_log_action();
			if ( '' !== $action ) {
				$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				// Two ways to ask for this: the row's Delete link carries a
				// c4p-logs--delete nonce, and the Delete bulk action submits the list
				// table form, whose only nonce is bulk-logs. Accepting just the first
				// left bulk Delete doing nothing from 3.11.1 to 3.16.2. bulk-logs is
				// the list table's own nonce and only ever deletes the ticked rows.
				if ( 'c4p-logs--delete' === $action && ( wp_verify_nonce( $nonce, 'c4p-logs--delete' ) || wp_verify_nonce( $nonce, 'bulk-logs' ) ) ) {
					if ( array_key_exists( 'path', $_REQUEST ) ) {
						$path = is_array( $_REQUEST['path'] ) ? array_map( 'absint', $_REQUEST['path'] ) : absint( $_REQUEST['path'] );
						$this->helpers->delete_logs( $path );
						$this->redirect_with_notice( 'c4p-main', 'logs-deleted' );
					} else {
						$this->redirect_with_notice( 'c4p-main', 'logs-none-selected' );
					}
				} elseif ( 'c4p-logs--delete-all' === $action && wp_verify_nonce( $nonce, 'c4p-logs--delete-all' ) ) {
					// Only the confirmation panel on the Logs screen carries this
					// nonce. Choosing Delete All in the bulk menu (bulk-logs nonce)
					// just opens that panel: before 3.16.3 it emptied the table at
					// once, one menu entry away from Delete.
					$this->helpers->delete_logs( 'all' );
					$this->redirect_with_notice( 'c4p-main', 'logs-all-deleted' );
				} elseif ( 'c4p-logs--export-csv' === $action && wp_verify_nonce( $nonce, 'bulk-logs' ) ) {
					$this->helpers->export_logs_csv();
				} elseif ( 'c4p-logs--prune' === $action && wp_verify_nonce( $nonce, 'c4p-logs--prune' ) ) {
					$deleted = $this->helpers->prune_logs();
					$this->redirect_with_notice( 'c4p-main', 'logs-pruned', array( 'c4p-count' => $deleted ) );
				}
			}
		}
	}

	/**
	 * Returns the log action the request asks for, or '' for none.
	 *
	 * The logs list table renders a bulk-action dropdown above the table
	 * (`action`) and another below it (`action2`); whichever was not used
	 * submits "-1". Only reading `action` ignored every choice made in the
	 * bottom dropdown.
	 *
	 * @since 3.16.3
	 * @return string Sanitised action name.
	 */
	private static function requested_log_action(): string {
		foreach ( array( 'action', 'action2' ) as $key ) {
			if ( isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the caller verifies the nonce for the action returned.
				$value = sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( '' !== $value && '-1' !== $value ) {
					return $value;
				}
			}
		}
		return '';
	}

	/**
	 * Handles 404 detection and redirects.
	 */
	public function custom_404_pro_redirect() {
		if ( is_404() ) {
			$options = $this->helpers->get_settings();
			if ( ! empty( $options['logging_enabled'] ) ) {
				$email_cooldown = isset( $options['email_cooldown'] ) ? (int) $options['email_cooldown'] : HOUR_IN_SECONDS;
				self::custom_404_pro_log( $options['send_email'] ?? '', $email_cooldown );
			}
			if ( 'page' === ( $options['mode'] ?? '' ) ) {
				$page_id = $this->resolve_multilingual_page_id( (int) ( $options['mode_page'] ?? 0 ) );
				// Visitors can only see a published page. A draft, pending, private or
				// trashed page 404s for them too, so redirecting there would loop.
				$permalink = 'publish' === get_post_status( $page_id ) ? get_permalink( $page_id ) : false;
				if ( $permalink && ! self::is_current_request_url( $permalink ) ) {
					if ( wp_safe_redirect( $permalink, (int) ( $options['redirect_error_code'] ?? 302 ) ) ) {
						exit;
					}
				}
			} elseif ( 'url' === ( $options['mode'] ?? '' ) ) {
				$url = self::sanitize_redirect_url( $options['mode_url'] ?? '' );
				// Not wp_safe_redirect(): the target is an address the administrator
				// typed in, normally on another site, and wp_safe_redirect() replaces
				// any host outside allowed_redirect_hosts with wp-admin. Between 3.12.3
				// and 3.16.2 that sent every visitor who hit a 404 to the login screen.
				if ( '' !== $url && ! self::is_current_request_url( $url ) && wp_redirect( $url, (int) ( $options['redirect_error_code'] ?? 302 ), 'Custom 404 Pro' ) ) { // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admin-configured, deliberately off-site target.
					exit;
				}
			}
		}
	}

	/**
	 * Whether a URL points back at the request currently being handled.
	 *
	 * Redirecting a 404 to the address that produced it is an endless loop: the
	 * browser gives up after about twenty hops, and every hop writes a log row.
	 * It happens when the configured URL is itself missing, or when an admin
	 * picks the URL of a page that does not exist yet.
	 *
	 * Compared on host, port, path and query. The scheme, a trailing slash and
	 * the fragment are ignored, because none of them changes what WordPress
	 * serves: an http:// target on an https-only site is upgraded by the server
	 * and comes straight back here. A relative target is taken to be on the
	 * current host.
	 *
	 * @since 3.16.3
	 * @param string $url Redirect target.
	 * @return bool True when the target is the current request.
	 */
	public static function is_current_request_url( string $url ): bool {
		// Only compared, never stored or output, so no sanitising is needed.
		$host = isset( $_SERVER['HTTP_HOST'] ) ? (string) wp_unslash( $_SERVER['HTTP_HOST'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $host || '' === $uri ) {
			return false;
		}

		$current = self::url_identity( '//' . $host . $uri, '' );
		$target  = self::url_identity( $url, null === $current ? '' : strtok( $current, '/' ) );
		return null !== $current && $current === $target;
	}

	/**
	 * Reduces a URL to what decides which resource it addresses.
	 *
	 * @since 3.16.3
	 * @param string $url          URL, absolute or host-relative.
	 * @param string $default_host Host (with port) to assume when $url has none.
	 * @return string|null "host[:port]/path[?query]", or null if unparseable.
	 */
	private static function url_identity( string $url, string $default_host ): ?string {
		$parts = wp_parse_url( $url );
		if ( false === $parts ) {
			return null;
		}
		if ( isset( $parts['host'] ) ) {
			$host = strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		} else {
			$host = $default_host;
		}
		$path  = '/' . trim( $parts['path'] ?? '', '/' );
		$query = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';
		return $host . $path . $query;
	}

	/**
	 * Sanitises the custom redirect URL.
	 *
	 * Used when the setting is saved and again before redirecting, so a value
	 * stored by an older version (which only ran sanitize_text_field()) is held
	 * to the same rule. Only http and https survive: anything else, such as a
	 * javascript: or data: URL, comes back as an empty string.
	 *
	 * @since 3.16.3
	 * @param mixed $url Raw URL.
	 * @return string Sanitised URL, or '' when it is not a usable http(s) URL.
	 */
	public static function sanitize_redirect_url( $url ): string {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Resolves the 404 redirect page ID for the current language.
	 *
	 * Checks for Polylang and WPML and returns the translated page ID when
	 * available, falling back to the original ID when no translation exists.
	 *
	 * @param int $page_id The configured page ID.
	 * @return int The resolved page ID for the current language.
	 */
	public function resolve_multilingual_page_id( int $page_id ): int {
		// Polylang support: redirect to the translated page for the current language.
		if ( function_exists( 'pll_get_post' ) ) {
			$translated_id = pll_get_post( $page_id, pll_current_language() );
			if ( $translated_id ) {
				$page_id = $translated_id;
			}
		}

		// WPML support: filter resolves the translated object ID (no-op when WPML is inactive).
		$page_id = (int) apply_filters( 'wpml_object_id', $page_id, 'page', true );

		return $page_id;
	}

	/**
	 * Logs a 404 event and optionally sends a notification email.
	 *
	 * @since 3.13.0 Added $email_cooldown parameter.
	 * @param bool $is_email        Whether to send a notification email.
	 * @param int  $email_cooldown  Cooldown period in seconds between notification emails.
	 */
	private function custom_404_pro_log( $is_email, $email_cooldown = HOUR_IN_SECONDS ) {
		global $wpdb;
		$ip = empty( $this->helpers->get_setting( 'log_ip' ) ) ? 'N/A' : self::client_ip();
		$path    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$referer = '';
		if ( array_key_exists( 'HTTP_REFERER', $_SERVER ) ) {
			$referer = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		}
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$sql_save   = $wpdb->prepare( 'INSERT INTO ' . $wpdb->prefix . $this->helpers->table_logs . ' (ip, path, referer, user_agent) VALUES (%s, %s, %s, %s)', $ip, $path, $referer, $user_agent ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $sql_save ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		if ( ! empty( $is_email ) && ! $this->is_email_on_cooldown() ) {
			self::custom_404_pro_send_mail( $ip, $path, $referer, $user_agent );
			set_transient( 'custom_404_pro_email_cooldown', true, $email_cooldown );
		}
	}

	/**
	 * Suggests privacy policy text describing what the plugin records.
	 *
	 * Shown to administrators under Settings > Privacy > Policy Guide, where
	 * WordPress collects each plugin's suggestions for the site's policy.
	 * The 404 log holds IP addresses, user agents and referrers, which are
	 * personal data in many jurisdictions. The logs are not tied to a user
	 * account or email address, so WordPress's export and erase tools, which
	 * look people up by email, cannot find them; the text says so.
	 *
	 * @since 3.16.3
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		// Core's layout: guidance for the administrator in the tutorial class,
		// then the text they can copy into their policy.
		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'The 404 log is not linked to user accounts or email addresses, so WordPress\'s personal data export and erasure tools cannot find it. To remove someone\'s entries, search the log for their IP address and delete the results.', 'custom-404-pro' ) . '</p>';
		$content .= '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'custom-404-pro' ) . ' </strong>';
		$content .= '<p>' . esc_html__( 'When you request a page on this site that does not exist, we may record the request so that broken links can be found and fixed. The record holds the address you requested, the page that linked to it, your browser\'s user agent string, the time, and your IP address.', 'custom-404-pro' ) . '</p>';
		$content .= '<p>' . esc_html__( 'These records are stored in this site\'s database, are not shared with third parties, and are deleted after the retention period the site has set, or by an administrator. The site administrator may also receive them by email.', 'custom-404-pro' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Custom 404 Pro', 'custom-404-pro' ), $content );
	}

	/**
	 * Returns the visitor's IP address for the log and notification email.
	 *
	 * Taken from REMOTE_ADDR, the address the connection came from. Before
	 * 3.16.3 the Client-IP and X-Forwarded-For request headers were preferred,
	 * but any visitor can send those with any value, so anyone could put any
	 * IP address, or any text at all, into the log and the email.
	 *
	 * Behind a reverse proxy or CDN, REMOTE_ADDR is the proxy unless the web
	 * server restores the client address (most hosts and Cloudflare setups do).
	 * Where it does not, use the custom_404_pro_client_ip filter to read the
	 * header that proxy sets.
	 *
	 * @since 3.16.3
	 * @return string A valid IPv4 or IPv6 address, or '' when there is none.
	 */
	public static function client_ip(): string {
		// Validated as an IP address below, which is stricter than sanitising.
		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		/**
		 * Filters the IP address recorded for a 404.
		 *
		 * Example, for a site behind a proxy that sets X-Real-IP and does not
		 * restore REMOTE_ADDR itself:
		 *
		 *     add_filter( 'custom_404_pro_client_ip', function ( $ip ) {
		 *         return $_SERVER['HTTP_X_REAL_IP'] ?? $ip;
		 *     } );
		 *
		 * Only do this when every request passes through that proxy; otherwise
		 * visitors can set the header themselves. A value that is not a valid
		 * IP address is recorded as empty.
		 *
		 * @since 3.16.3
		 * @param string $ip The connection's address (REMOTE_ADDR).
		 */
		$ip = apply_filters( 'custom_404_pro_client_ip', $remote_addr );
		$ip = is_string( $ip ) ? trim( $ip ) : '';

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Checks whether the email notification cooldown is currently active.
	 *
	 * Returns true when a cooldown transient is set, meaning an email was already
	 * sent within the configured cooldown window and another should not be sent yet.
	 *
	 * @since 3.13.0
	 * @return bool True if cooldown is active, false if an email may be sent.
	 */
	public function is_email_on_cooldown(): bool {
		return (bool) get_transient( 'custom_404_pro_email_cooldown' );
	}

	/**
	 * WP-Cron callback: prunes log entries according to retention settings.
	 *
	 * Must be public so it can be registered via add_action().
	 *
	 * @since 3.14.0
	 * @return int Total rows deleted.
	 */
	public function run_scheduled_log_prune(): int {
		return $this->helpers->prune_logs();
	}

	/**
	 * Sends a 404 notification email to the admin.
	 *
	 * Every interpolated value is escaped. The path, referer and user agent all
	 * come straight off the request that triggered the 404, so an attacker
	 * chooses their contents; unescaped they would render as live markup inside
	 * the admin's HTML mail client.
	 *
	 * @since 3.15.5 Escapes all interpolated values.
	 * @since 3.16.3 No longer sets a From header.
	 * @param string $ip         User IP address.
	 * @param string $path       Requested 404 path.
	 * @param string $referer    HTTP referer.
	 * @param string $user_agent HTTP user agent.
	 */
	private function custom_404_pro_send_mail( $ip, $path, $referer, $user_agent ) {
		$admin_email = get_option( 'admin_email' );
		if ( is_multisite() ) {
			global $blog_id;
			$current_blog_details = get_blog_details( array( 'blog_id' => $blog_id ) );
			$current_site_name    = $current_blog_details->blogname;
		} else {
			$current_site_name = get_bloginfo( 'name' );
		}
		// No From header: core sends as wordpress@<this site's domain>, or as
		// whatever an SMTP plugin configures. Before 3.16.3 the mail claimed to
		// come from admin_email, so for an admin on gmail.com or outlook.com it
		// was sent from a server those domains do not authorise. DMARC then
		// sends it to spam or rejects it outright.
		$headers   = array( 'Content-Type: text/html; charset=UTF-8' );
		$message   = '<p>' . esc_html__( 'Here are the 404 Log Details:', 'custom-404-pro' ) . '</p>';
		$message  .= '<table>';
		$message  .= '<tr>';
		$message  .= '<th>' . esc_html__( 'Site', 'custom-404-pro' ) . '</th>';
		$message  .= '<td>' . esc_html( $current_site_name ) . '</td>';
		$message  .= '</tr>';
		$message  .= '<tr>';
		$message  .= '<th>' . esc_html__( 'User IP', 'custom-404-pro' ) . '</th>';
		$message  .= '<td>' . esc_html( $ip ) . '</td>';
		$message  .= '</tr>';
		$message  .= '<tr>';
		$message  .= '<th>' . esc_html__( '404 Path', 'custom-404-pro' ) . '</th>';
		$message  .= '<td>' . esc_html( $path ) . '</td>';
		$message  .= '</tr>';
		$message  .= '<tr>';
		$message  .= '<th>' . esc_html__( 'Referer', 'custom-404-pro' ) . '</th>';
		$message  .= '<td>' . esc_html( $referer ) . '</td>';
		$message  .= '</tr>';
		$message  .= '<tr>';
		$message  .= '<th>' . esc_html__( 'User Agent', 'custom-404-pro' ) . '</th>';
		$message  .= '<td>' . esc_html( $user_agent ) . '</td>';
		$message  .= '</tr>';
		$message  .= '</table>';
		wp_mail(
			$admin_email,
			/* translators: email subject sent to the site admin when a 404 is logged */
			__( '404 Error on Site', 'custom-404-pro' ),
			$message,
			$headers
		);
	}

	/**
	 * Normalizes a page ID to its default-language equivalent.
	 *
	 * When WPML or Polylang is active the admin page dropdown is filtered to the
	 * current language, so the submitted page ID may be a translation rather than
	 * the original. Storing the default-language ID lets resolve_multilingual_page_id()
	 * derive the correct translation at redirect time, regardless of which language
	 * admin last saved the setting.
	 *
	 * @param int $page_id Page ID submitted by the settings form.
	 * @return int Default-language page ID, or the original ID when no multilingual plugin is active.
	 */
	private function normalize_page_id_to_default_language( int $page_id ): int {
		// WPML: translate submitted ID to the default language before storing.
		if ( has_filter( 'wpml_object_id' ) ) {
			$default_lang = apply_filters( 'wpml_default_language', null );
			$page_id      = (int) apply_filters( 'wpml_object_id', $page_id, 'page', true, $default_lang );
		}

		// Polylang: translate submitted ID to the default language before storing.
		if ( function_exists( 'pll_default_language' ) && function_exists( 'pll_get_post' ) ) {
			$translated = pll_get_post( $page_id, pll_default_language() );
			if ( $translated ) {
				$page_id = $translated;
			}
		}

		return $page_id;
	}

	/**
	 * Updates the redirect mode options.
	 *
	 * @param string $mode Mode value (page, url, or empty).
	 * @param string $page Page ID for page mode.
	 * @param string $url  URL for url mode.
	 */
	private function update_mode( $mode, $page, $url ) {
		if ( current_user_can( 'manage_options' ) ) {
			switch ( $mode ) {
				case 'page':
					$this->helpers->update_settings(
						array(
							'mode'      => 'page',
							'mode_page' => (string) $this->normalize_page_id_to_default_language( (int) $page ),
							'mode_url'  => '',
						)
					);
					break;
				case 'url':
					$this->helpers->update_settings(
						array(
							'mode'      => 'url',
							'mode_page' => '',
							'mode_url'  => $url,
						)
					);
					break;
				default:
					$this->helpers->update_settings(
						array(
							'mode'      => '',
							'mode_page' => '',
							'mode_url'  => '',
						)
					);
					break;
			}
		}
	}
}
