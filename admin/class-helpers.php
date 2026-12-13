<?php
/**
 * Helper utilities for the plugin.
 *
 * @package Custom_404_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helpers class.
 */
class Helpers {

	/**
	 * Singleton instance.
	 *
	 * @var Helpers
	 */
	private static $instance;

	/**
	 * Logs table name (without prefix).
	 *
	 * @var string
	 */
	public $table_logs;

	/**
	 * wp_options key used to store all plugin settings.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'custom_404_pro_settings';

	/**
	 * Returns the singleton instance of this class.
	 *
	 * @return Helpers
	 */
	public static function singleton() {
		static $inst = null;
		if ( null === $inst ) {
			$inst = new Helpers();
		}
		return $inst;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->table_logs = 'custom_404_pro_logs';
	}

	/**
	 * Returns the default values for all plugin settings.
	 *
	 * @since 3.12.9
	 * @return array
	 */
	public function defaults(): array {
		return array(
			'mode'                => '',
			'mode_page'           => '',
			'mode_url'            => '',
			'send_email'          => false,
			'logging_enabled'     => false,
			'redirect_error_code' => 302,
			'log_ip'              => true,
			'email_cooldown'      => 3600,
			'log_retention_count' => 0,
			'log_retention_days'  => 0,
		);
	}

	/**
	 * Returns all plugin settings, falling back to defaults for any missing keys.
	 *
	 * @since 3.12.9
	 * @return array
	 */
	public function get_settings(): array {
		$saved = get_option( self::OPTION_KEY );
		if ( ! is_array( $saved ) ) {
			return $this->defaults();
		}
		return array_merge( $this->defaults(), $saved );
	}

	/**
	 * Returns a single setting value by key.
	 *
	 * @since 3.12.9
	 * @param string $key Setting key.
	 * @return mixed Setting value, or the default for that key if not set.
	 */
	public function get_setting( string $key ) {
		$settings = $this->get_settings();
		return $settings[ $key ] ?? $this->defaults()[ $key ] ?? null;
	}

	/**
	 * Merges the supplied values into the current settings and persists them.
	 *
	 * Only the keys present in $new_settings are updated; all other settings
	 * retain their current values.
	 *
	 * @since 3.12.9
	 * @param array $new_settings Key/value pairs to update.
	 * @return bool True on success, false on failure.
	 */
	public function update_settings( array $new_settings ): bool {
		$merged = array_merge( $this->get_settings(), $new_settings );
		return (bool) update_option( self::OPTION_KEY, $merged );
	}

	/**
	 * Returns the ID of every site in the network.
	 *
	 * get_sites() returns at most 100 sites unless told otherwise, so network
	 * activation and uninstall used to skip every site after the hundredth.
	 *
	 * @since 3.16.3
	 * @return int[] Site IDs.
	 */
	public static function network_site_ids(): array {
		return array_map(
			'intval',
			get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			)
		);
	}

	/**
	 * Adds this plugin's tables to those dropped when a Multisite site is deleted.
	 *
	 * Hooked to wpmu_drop_tables, which core applies while switched to the site
	 * being deleted, so $wpdb->prefix is that site's prefix.
	 *
	 * @since 3.16.3
	 * @param string[] $tables Tables core will drop.
	 * @return string[]
	 */
	public static function add_site_tables( $tables ): array {
		global $wpdb;
		$tables   = (array) $tables;
		$tables[] = $wpdb->prefix . 'custom_404_pro_logs';
		$tables[] = $wpdb->prefix . 'custom_404_pro_options';
		return $tables;
	}

	/**
	 * Generates an admin notice HTML string.
	 *
	 * @deprecated 3.16.3 Unused since notices became codes (see
	 *             AdminClass::notice_message()). It also inserts both arguments
	 *             unescaped. To be removed in 4.0.0.
	 * @param string $type    Notice type (success, error, warning, info).
	 * @param string $message Notice message.
	 * @return string HTML for the notice.
	 */
	public function admin_notice( $type, $message ) {
		_deprecated_function( __METHOD__, '3.16.3', 'wp_admin_notice()' );
		$html  = '';
		$html .= '<div class="notice notice-' . $type . '">';
		$html .= '   <p>' . $message . '</p>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * Returns the column definitions for the logs table.
	 *
	 * @return array|null Array of column objects, or null.
	 */
	public function get_logs_columns() {
		global $wpdb;
		$query  = 'SHOW COLUMNS FROM ' . $wpdb->prefix . $this->table_logs; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->get_results( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return $result;
	}

	/**
	 * Returns the count of legacy log posts.
	 *
	 * @deprecated 3.16.3 Logs have not been stored as c4p_log posts since 3.0,
	 *             and nothing calls this. To be removed in 4.0.0.
	 * @return int Number of old log posts.
	 */
	public function get_old_logs_count() {
		_deprecated_function( __METHOD__, '3.16.3' );
		global $wpdb;
		$query  = $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}posts WHERE post_type = %s", 'c4p_log' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $result;
	}

	/**
	 * Deletes legacy log posts by ID.
	 *
	 * @deprecated 3.16.3 Logs have not been stored as c4p_log posts since 3.0,
	 *             and nothing calls this. To be removed in 4.0.0.
	 * @param array $log_ids Array of post IDs to delete.
	 */
	public function delete_old_logs( $log_ids ) {
		_deprecated_function( __METHOD__, '3.16.3', 'wp_delete_post()' );
		foreach ( $log_ids as $id ) {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * Creates log entries in the logs table from legacy post data.
	 *
	 * @param array $logs_data      Array of log data objects.
	 * @param bool  $is_deleting_old Whether to delete legacy posts after migration.
	 * @return int|false Number of rows inserted, or false on error.
	 */
	public function create_logs( $logs_data, $is_deleting_old ) {
		global $wpdb;
		$log_ids = array();
		$result  = false;
		foreach ( $logs_data as $log ) {
			if ( ! empty( $log->id ) ) {
				array_push( $log_ids, $log->id );
			}
			$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->prefix . $this->table_logs,
				array(
					'ip'         => $log->ip,
					'path'       => $log->path,
					'referer'    => $log->referer,
					'user_agent' => $log->user_agent,
				)
			);
		}
		if ( ! is_wp_error( $result ) ) {
			if ( ! empty( $is_deleting_old ) && $is_deleting_old ) {
				// Inlined rather than calling the deprecated delete_old_logs().
				foreach ( $log_ids as $id ) {
					wp_delete_post( $id, true );
				}
			}
		}
		return $result;
	}

	/**
	 * Retrieves all log entries from the logs table.
	 *
	 * @return array|null Array of log rows, or null.
	 */
	public function get_logs() {
		global $wpdb;
		$query  = 'SELECT * FROM ' . $wpdb->prefix . $this->table_logs; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return $result;
	}

	/**
	 * Deletes log entries from the logs table.
	 *
	 * @param string|int|array $path 'all' to truncate, array of IDs for bulk delete, or single ID.
	 * @return int|false Number of rows affected, or false on error.
	 */
	public function delete_logs( $path ) {
		global $wpdb;
		if ( 'all' === $path ) {
			$query  = 'TRUNCATE TABLE ' . $wpdb->prefix . $this->table_logs; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$result = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		} elseif ( is_array( $path ) ) {
			$ids          = array_map( 'absint', $path );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$query        = $wpdb->prepare( 'DELETE FROM ' . $wpdb->prefix . $this->table_logs . ' WHERE id IN (' . $placeholders . ')', ...$ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.PreparedSQLPlaceholders, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$result       = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$query  = $wpdb->prepare( 'DELETE FROM ' . $wpdb->prefix . $this->table_logs . ' WHERE id = %d', $path ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$result = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		}
		return $result;
	}

	/**
	 * Returns the total number of rows in the logs table.
	 *
	 * @since 3.14.0
	 * @return int Total log row count.
	 */
	public function get_logs_count(): int {
		global $wpdb;
		$result = $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . $this->table_logs ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $result;
	}

	/**
	 * Prunes log entries according to the configured retention settings.
	 *
	 * Two independent passes are run:
	 *   1. Count pass: if log_retention_count > 0 and the table exceeds that cap,
	 *      the oldest rows (by `created` timestamp) are deleted until only
	 *      log_retention_count rows remain.
	 *   2. Age pass: if log_retention_days > 0, all rows older than that many days
	 *      are deleted.
	 *
	 * Returns the total number of rows deleted across both passes.
	 *
	 * @since 3.14.0
	 * @return int Total rows deleted.
	 */
	public function prune_logs(): int {
		global $wpdb;
		$options  = $this->get_settings();
		$deleted  = 0;
		$table    = $wpdb->prefix . $this->table_logs;

		$max_count = isset( $options['log_retention_count'] ) ? (int) $options['log_retention_count'] : 0;
		if ( $max_count > 0 ) {
			$total  = $this->get_logs_count();
			$excess = $total - $max_count;
			if ( $excess > 0 ) {
				$query    = $wpdb->prepare( 'DELETE FROM ' . $table . ' ORDER BY created ASC LIMIT %d', $excess ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$deleted += (int) $wpdb->query( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			}
		}

		$max_days = isset( $options['log_retention_days'] ) ? (int) $options['log_retention_days'] : 0;
		if ( $max_days > 0 ) {
			$query    = $wpdb->prepare( 'DELETE FROM ' . $table . ' WHERE created < DATE_SUB(NOW(), INTERVAL %d DAY)', $max_days ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$deleted += (int) $wpdb->query( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		}

		return $deleted;
	}

	/**
	 * Number of log rows read per batch when streaming a CSV export.
	 *
	 * @since 3.15.5
	 * @var int
	 */
	const EXPORT_BATCH_SIZE = 1000;

	/**
	 * Neutralises a value that a spreadsheet would interpret as a formula.
	 *
	 * Log rows contain attacker-supplied data: an request to a 404 URL can set
	 * any Referer or User-Agent it likes. A field beginning with =, +, -, @ or a
	 * control character is executed as a formula when the exported CSV is opened
	 * in Excel, LibreOffice or Google Sheets (CSV injection, CWE-1236). Prefixing
	 * the value with an apostrophe forces the spreadsheet to treat it as text.
	 *
	 * @since 3.15.5
	 * @param mixed $value Raw column value.
	 * @return string Value that is safe to write to a CSV cell.
	 */
	public function escape_csv_value( $value ): string {
		$value = (string) $value;

		if ( '' === $value ) {
			return $value;
		}

		if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}

		return $value;
	}

	/**
	 * Writes one row to an open CSV stream.
	 *
	 * $escape is passed explicitly for two reasons. PHP 8.4 deprecates calling
	 * fputcsv() without it — on a site with WP_DEBUG display enabled those
	 * notices would be emitted straight into the download and corrupt the file.
	 * And the historical default, a backslash escape, is a PHP quirk that no
	 * spreadsheet expects; passing an empty string disables it and produces
	 * plain RFC 4180 output, where a quote is escaped by doubling it.
	 *
	 * The empty-string escape has been accepted since PHP 7.4, which is the
	 * minimum this plugin declares.
	 *
	 * @since 3.15.5
	 * @param resource $handle Open stream to write to.
	 * @param array    $row    Values for one CSV record.
	 * @return void
	 */
	public function write_csv_row( $handle, array $row ) {
		fputcsv( $handle, $row, ',', '"', '' );
	}

	/**
	 * Exports all log entries as a CSV file download.
	 *
	 * Rows are streamed to the browser in batches rather than concatenated into
	 * a single string, so exporting a large log table does not exhaust PHP's
	 * memory limit. Values are written with fputcsv() so that embedded quotes,
	 * commas and newlines are quoted correctly, and each value is passed through
	 * escape_csv_value() first to defuse spreadsheet formula injection.
	 *
	 * @since 3.15.5 Streams in batches; values are CSV-quoted and formula-escaped.
	 */
	public function export_logs_csv() {
		$filename = 'custom-404-pro-logs-' . gmdate( 'Y-m-d-His' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );

		$handle = fopen( 'php://output', 'w' );
		if ( false === $handle ) {
			return;
		}

		$this->stream_logs_csv( $handle );

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the php://output stream, not a file.
		exit;
	}

	/**
	 * Writes the header row and every log row to an open CSV stream.
	 *
	 * Pages by primary key (WHERE id > last id seen) rather than LIMIT/OFFSET.
	 * OFFSET makes MySQL read and discard every earlier row on each batch, so
	 * the export slowed down quadratically with the table's size. It also
	 * skipped rows: when the oldest rows were deleted mid-export, as the daily
	 * prune does, every later batch shifted forward past rows that still
	 * existed.
	 *
	 * @since 3.16.3
	 * @param resource $handle     Open stream to write to.
	 * @param int      $batch_size Rows read per query.
	 * @return int Number of log rows written.
	 */
	public function stream_logs_csv( $handle, int $batch_size = self::EXPORT_BATCH_SIZE ): int {
		global $wpdb;

		$columns = $this->get_logs_columns();
		$fields  = array();
		foreach ( (array) $columns as $column ) {
			$fields[] = $column->Field; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Field is a wpdb column object property
		}
		if ( ! empty( $fields ) ) {
			$this->write_csv_row( $handle, $fields );
		}

		$table      = $wpdb->prefix . $this->table_logs;
		$batch_size = max( 1, $batch_size );
		$last_id    = 0;
		$written    = 0;
		do {
			$rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
				// $table is $wpdb->prefix plus a constant; the %i identifier placeholder needs WordPress 6.2.
				$wpdb->prepare( 'SELECT * FROM ' . $table . ' WHERE id > %d ORDER BY id ASC LIMIT %d', $last_id, $batch_size ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				ARRAY_A
			);
			$row_count = count( $rows );

			foreach ( $rows as $row ) {
				$this->write_csv_row( $handle, array_map( array( $this, 'escape_csv_value' ), $row ) );
				$last_id = (int) $row['id'];
				++$written;
			}
		} while ( $row_count === $batch_size );

		return $written;
	}
}
