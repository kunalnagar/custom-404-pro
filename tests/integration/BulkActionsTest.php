<?php
/**
 * Integration tests for the Logs screen's bulk actions, driven through the
 * rendered page.
 *
 * Each test renders the Logs page as an administrator, reads the form the
 * browser would submit (its nonce, its checkboxes, its two bulk-action
 * dropdowns) and submits it. Building the request by hand is how bulk Delete
 * stayed broken from 3.11.1 to 3.16.2: the handler wanted a nonce the form
 * never contained, and tests that minted the "right" nonce themselves passed.
 *
 * @package Custom_404_Pro
 */

/**
 * Bulk actions test case.
 */
class C404P_Integration_BulkActionsTest extends WP_UnitTestCase {

	/**
	 * Admin class under test.
	 *
	 * @var AdminClass
	 */
	private $admin;

	/**
	 * Helpers instance.
	 *
	 * @var Helpers
	 */
	private $helpers;

	/**
	 * Sets up an administrator on the Logs screen with five log rows.
	 */
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ActivateClass::create_tables();
		ActivateClass::initialize_options();
		$this->helpers = Helpers::singleton();
		$this->admin   = new AdminClass();

		for ( $i = 0; $i < 5; $i++ ) {
			$log             = new stdClass();
			$log->ip         = '127.0.0.1';
			$log->path       = '/missing-' . $i;
			$log->referer    = '';
			$log->user_agent = 'PHPUnit';
			$this->helpers->create_logs( array( $log ), false );
		}

		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		set_current_screen( 'toplevel_page_c4p-main' );
		add_filter( 'wp_redirect', '__return_false' );
		$this->clear_request();
	}

	/**
	 * Restores the request, screen and logs table.
	 */
	public function tearDown(): void {
		global $wpdb;
		remove_filter( 'wp_redirect', '__return_false' );
		$this->clear_request();
		set_current_screen( 'front' );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $this->helpers->table_logs ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		parent::tearDown();
	}

	/**
	 * Empties the request superglobals.
	 */
	private function clear_request() {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * IDs of the log rows currently stored, ascending.
	 *
	 * @return int[]
	 */
	private function log_ids(): array {
		$ids = array_map( 'intval', wp_list_pluck( $this->helpers->get_logs(), 'id' ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Renders the Logs page and returns its list-table form.
	 *
	 * @return array{fields: array<string, string>, checkboxes: int[], actions: array<string, string[]>}
	 *         Hidden fields by name, the row checkbox values, and the option
	 *         values of each bulk-action dropdown by its name.
	 */
	private function render_logs_form(): array {
		$_GET     = array( 'page' => 'c4p-main' );
		$_REQUEST = $_GET;
		ob_start();
		$this->admin->page_logs();
		$html = ob_get_clean();
		$this->clear_request();

		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		$xpath = new DOMXPath( $doc );
		$form  = $xpath->query( '//form[@id="form_logs"]' )->item( 0 );
		$this->assertNotNull( $form, 'The Logs page has no list-table form.' );

		$fields = array();
		foreach ( $xpath->query( './/input[@type="hidden"]', $form ) as $input ) {
			$fields[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
		}
		$checkboxes = array();
		foreach ( $xpath->query( './/input[@type="checkbox"][@name="path[]"]', $form ) as $input ) {
			$checkboxes[] = (int) $input->getAttribute( 'value' );
		}
		// Row order follows the table's sort; the tests care about which rows, not their order.
		sort( $checkboxes );

		$actions = array();
		foreach ( $xpath->query( './/select[@name="action" or @name="action2"]', $form ) as $select ) {
			foreach ( $xpath->query( './option', $select ) as $option ) {
				$actions[ $select->getAttribute( 'name' ) ][] = $option->getAttribute( 'value' );
			}
		}

		return array(
			'fields'     => $fields,
			'checkboxes' => $checkboxes,
			'actions'    => $actions,
		);
	}

	/**
	 * Submits the rendered form with a bulk action picked in one dropdown.
	 *
	 * @param array  $form     Result of render_logs_form().
	 * @param string $dropdown 'action' (above the table) or 'action2' (below).
	 * @param string $action   Bulk action value.
	 * @param int[]  $selected Ticked row checkboxes.
	 */
	private function submit( array $form, string $dropdown, string $action, array $selected = array() ) {
		$this->assertContains( $action, $form['actions'][ $dropdown ] ?? array(), "The {$dropdown} dropdown does not offer {$action}." );

		$request = $form['fields'];
		$request['action']   = '-1';
		$request['action2']  = '-1';
		$request[ $dropdown ] = $action;
		if ( $selected ) {
			$request['path'] = array_map( 'strval', $selected );
		}
		$_GET     = $request;
		$_REQUEST = $request;
		$this->admin->custom_404_pro_admin_init();
		$this->clear_request();
	}

	/**
	 * The rendered form carries a nonce and a checkbox per row.
	 */
	public function test_the_rendered_form_has_a_nonce_and_row_checkboxes() {
		$form = $this->render_logs_form();

		$this->assertNotEmpty( $form['fields']['_wpnonce'] ?? '', 'The list-table form has no nonce.' );
		$this->assertSame( $this->log_ids(), $form['checkboxes'] );
	}

	/**
	 * Bulk Delete from the dropdown above the table deletes the ticked rows.
	 *
	 * @dataProvider dropdowns
	 *
	 * @param string $dropdown Dropdown name.
	 */
	public function test_bulk_delete_deletes_only_the_ticked_rows( string $dropdown ) {
		$form   = $this->render_logs_form();
		$ticked = array_slice( $form['checkboxes'], 1, 2 );

		$this->submit( $form, $dropdown, 'c4p-logs--delete', $ticked );

		$this->assertSame( array_values( array_diff( $form['checkboxes'], $ticked ) ), $this->log_ids() );
	}

	/**
	 * Bulk Delete All asks first, and empties the table only once confirmed.
	 *
	 * Regression: choosing Delete All, one entry away from Delete, emptied the
	 * table immediately. The confirmation is read from the page the admin is
	 * shown after choosing it, and submitted as the browser would.
	 *
	 * @dataProvider dropdowns
	 *
	 * @param string $dropdown Dropdown name.
	 */
	public function test_bulk_delete_all_asks_before_emptying_the_table( string $dropdown ) {
		$ids     = $this->log_ids();
		$form    = $this->render_logs_form();
		$request = $form['fields'];
		$request['action']    = '-1';
		$request['action2']   = '-1';
		$request[ $dropdown ] = 'c4p-logs--delete-all';

		$this->submit( $form, $dropdown, 'c4p-logs--delete-all' );
		$this->assertSame( $ids, $this->log_ids(), 'Choosing Delete All must not delete anything by itself.' );

		// The page the admin lands on: same request, now rendered.
		$_GET     = $request;
		$_REQUEST = $request;
		ob_start();
		$this->admin->page_logs();
		$html = (string) ob_get_clean();
		$this->clear_request();

		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		$xpath   = new DOMXPath( $doc );
		$confirm = $xpath->query( '//div[@id="c4p-confirm-delete-all"]//form[@method="post"]' )->item( 0 );
		$this->assertNotNull( $confirm, 'Choosing Delete All must show a confirmation form.' );
		$this->assertStringContainsString( '5', $xpath->query( '//div[@id="c4p-confirm-delete-all"]//strong' )->item( 0 )->textContent, 'The confirmation says how many entries go.' );

		$post = array();
		foreach ( $xpath->query( './/input[@type="hidden"]', $confirm ) as $input ) {
			$post[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
		}
		$_POST    = $post;
		$_REQUEST = $post;
		$this->admin->custom_404_pro_admin_init();
		$this->clear_request();

		$this->assertSame( array(), $this->log_ids(), 'Confirming must empty the table.' );
	}

	/**
	 * The Logs page shows no confirmation unless Delete All was chosen.
	 */
	public function test_logs_page_has_no_confirmation_by_default() {
		$_GET     = array( 'page' => 'c4p-main' );
		$_REQUEST = $_GET;
		ob_start();
		$this->admin->page_logs();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'c4p-confirm-delete-all', $html );
	}

	/**
	 * The two bulk-action dropdowns.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function dropdowns(): array {
		return array(
			'top dropdown'    => array( 'action' ),
			'bottom dropdown' => array( 'action2' ),
		);
	}

	/**
	 * A form rendered for one administrator cannot delete for another.
	 */
	public function test_a_form_rendered_for_another_user_is_rejected() {
		$form = $this->render_logs_form();
		$ids  = $this->log_ids();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->submit( $form, 'action', 'c4p-logs--delete', $form['checkboxes'] );

		$this->assertSame( $ids, $this->log_ids() );
	}

	/**
	 * Choosing nothing in either dropdown does nothing.
	 */
	public function test_submitting_without_choosing_an_action_deletes_nothing() {
		$form = $this->render_logs_form();
		$ids  = $this->log_ids();

		$this->submit( $form, 'action', '-1', $form['checkboxes'] );

		$this->assertSame( $ids, $this->log_ids() );
	}
}
