<?php
/**
 * Integration tests for the CSV export of the logs table.
 *
 * @package Custom_404_Pro
 */

/**
 * Tests Helpers::stream_logs_csv() against a real MySQL table.
 *
 * Small batch sizes stand in for the 1000-row production batch, so the
 * batch boundaries that matter are crossed with a handful of rows.
 */
class C404P_Integration_LogsExportTest extends WP_UnitTestCase {

	/**
	 * Helpers instance.
	 *
	 * @var Helpers
	 */
	private $helpers;

	/**
	 * Creates the logs table with seven rows, /missing-1 to /missing-7.
	 */
	public function setUp(): void {
		parent::setUp();
		ActivateClass::create_tables();
		$this->helpers = Helpers::singleton();

		for ( $i = 1; $i <= 7; $i++ ) {
			$log             = new stdClass();
			$log->ip         = '203.0.113.' . $i;
			$log->path       = '/missing-' . $i;
			$log->referer    = '';
			$log->user_agent = 'PHPUnit';
			$this->helpers->create_logs( array( $log ), false );
		}
	}

	/**
	 * Drops the logs table.
	 */
	public function tearDown(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $this->helpers->table_logs ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		parent::tearDown();
	}

	/**
	 * Runs the export into memory and parses it back.
	 *
	 * @param int $batch_size Rows per query.
	 * @return array{header: string[], paths: string[], written: int}
	 */
	private function export( int $batch_size ): array {
		$handle  = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$written = $this->helpers->stream_logs_csv( $handle, $batch_size );
		rewind( $handle );

		$header = fgetcsv( $handle, 0, ',', '"', '' );
		$path   = array_search( 'path', $header, true );
		$paths  = array();
		while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$paths[] = $row[ $path ];
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return array(
			'header'  => $header,
			'paths'   => $paths,
			'written' => $written,
		);
	}

	/**
	 * Every path, in insertion order.
	 *
	 * @return string[]
	 */
	private function all_paths(): array {
		return array_map(
			function ( $i ) {
				return '/missing-' . $i;
			},
			range( 1, 7 )
		);
	}

	/**
	 * Every row is exported exactly once, whatever the batch size.
	 *
	 * @dataProvider batch_sizes
	 *
	 * @param int $batch_size Rows per query.
	 */
	public function test_every_row_is_exported_once( int $batch_size ) {
		$export = $this->export( $batch_size );

		$this->assertSame( array( 'id', 'ip', 'path', 'referer', 'user_agent', 'created', 'updated' ), $export['header'] );
		$this->assertSame( $this->all_paths(), $export['paths'] );
		$this->assertSame( 7, $export['written'] );
	}

	/**
	 * Batch sizes below, at, and above the row count, and one that divides it.
	 *
	 * @return array<string, array{0: int}>
	 */
	public function batch_sizes(): array {
		return array(
			'1 per batch'   => array( 1 ),
			'2 per batch'   => array( 2 ),
			'7 per batch'   => array( 7 ),
			'100 per batch' => array( 100 ),
		);
	}

	/**
	 * Gaps in the id sequence, left by deleted rows, do not end the export early.
	 */
	public function test_gaps_in_ids_are_skipped_over() {
		$ids = array_map( 'intval', wp_list_pluck( $this->helpers->get_logs(), 'id' ) );
		$this->helpers->delete_logs( array( $ids[1], $ids[2], $ids[3] ) );

		$this->assertSame( array( '/missing-1', '/missing-5', '/missing-6', '/missing-7' ), $this->export( 2 )['paths'] );
	}

	/**
	 * Deleting the oldest rows mid-export does not skip rows that remain.
	 *
	 * Regression: the export paged with LIMIT/OFFSET. When the daily prune
	 * removed the oldest rows between two batches, the next OFFSET counted
	 * from a shorter table and jumped past rows that were still there.
	 * Here the two rows already exported are deleted just before the second
	 * batch is read, as a prune would.
	 */
	public function test_rows_deleted_during_the_export_do_not_cause_skips() {
		global $wpdb;
		$table   = $wpdb->prefix . $this->helpers->table_logs;
		$batches = 0;
		$pruning = false;
		$prune   = function ( $query ) use ( &$batches, &$pruning, $table, $wpdb ) {
			if ( ! $pruning && 0 === strpos( $query, 'SELECT * FROM ' . $table ) ) {
				++$batches;
				if ( 2 === $batches ) {
					$pruning = true;
					$wpdb->query( 'DELETE FROM ' . $table . ' ORDER BY id ASC LIMIT 2' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
					$pruning = false;
				}
			}
			return $query;
		};
		add_filter( 'query', $prune );

		$export = $this->export( 2 );

		remove_filter( 'query', $prune );
		$this->assertGreaterThanOrEqual( 2, $batches, 'The export must have read more than one batch.' );
		$this->assertSame( $this->all_paths(), $export['paths'] );
	}
}
