<?php
/**
 * Integration tests for the plugin's deprecated public methods.
 *
 * @package Custom_404_Pro
 */

/**
 * Deprecated methods announce themselves and keep working until removed.
 *
 * WP_UnitTestCase fails a test when a deprecation notice fires that the test
 * did not declare with setExpectedDeprecated(), and when a declared one never
 * fires. So each test below fails if its method stops announcing itself, and
 * the create_logs() test fails if it starts announcing through its internals.
 */
class C404P_Integration_DeprecationsTest extends WP_UnitTestCase {

	/**
	 * Creates the logs table.
	 */
	public function setUp(): void {
		parent::setUp();
		ActivateClass::create_tables();
	}

	/**
	 * Drops the logs table.
	 */
	public function tearDown(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'custom_404_pro_logs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		parent::tearDown();
	}

	/**
	 * Helpers::admin_notice() is deprecated and still returns its markup.
	 */
	public function test_admin_notice_is_deprecated() {
		$this->setExpectedDeprecated( 'Helpers::admin_notice' );

		$this->assertSame( '<div class="notice notice-success">   <p>Saved</p></div>', Helpers::singleton()->admin_notice( 'success', 'Saved' ) );
	}

	/**
	 * Helpers::get_old_logs_count() is deprecated and still counts c4p_log posts.
	 */
	public function test_get_old_logs_count_is_deprecated() {
		$this->setExpectedDeprecated( 'Helpers::get_old_logs_count' );
		self::factory()->post->create( array( 'post_type' => 'c4p_log' ) );

		$this->assertSame( 1, Helpers::singleton()->get_old_logs_count() );
	}

	/**
	 * Helpers::delete_old_logs() is deprecated and still deletes the posts.
	 */
	public function test_delete_old_logs_is_deprecated() {
		$this->setExpectedDeprecated( 'Helpers::delete_old_logs' );
		$post_id = self::factory()->post->create( array( 'post_type' => 'c4p_log' ) );

		Helpers::singleton()->delete_old_logs( array( $post_id ) );

		$this->assertNull( get_post( $post_id ) );
	}

	/**
	 * Helpers::create_logs() still removes legacy posts, without a deprecation notice.
	 */
	public function test_create_logs_deletes_legacy_posts_without_a_notice() {
		$post_id         = self::factory()->post->create( array( 'post_type' => 'c4p_log' ) );
		$log             = new stdClass();
		$log->id         = $post_id;
		$log->ip         = '203.0.113.7';
		$log->path       = '/old';
		$log->referer    = '';
		$log->user_agent = 'PHPUnit';

		Helpers::singleton()->create_logs( array( $log ), true );

		$this->assertNull( get_post( $post_id ) );
		$this->assertSame( 1, Helpers::singleton()->get_logs_count() );
	}

	/**
	 * LogsClass::manage_sorting() is deprecated and still appends the clause.
	 */
	public function test_manage_sorting_is_deprecated() {
		$this->setExpectedDeprecated( 'LogsClass::manage_sorting' );

		$this->assertSame( 'SELECT 1 ORDER BY ip DESC, id DESC', ( new LogsClass() )->manage_sorting( 'ip', 'desc', 'SELECT 1' ) );
	}

	/**
	 * LogsClass::manage_search() is deprecated and still appends the clause.
	 */
	public function test_manage_search_is_deprecated() {
		$this->setExpectedDeprecated( 'LogsClass::manage_search' );

		$this->assertStringStartsWith( 'SELECT 1 WHERE (ip LIKE ', ( new LogsClass() )->manage_search( 'x', 'SELECT 1' ) );
	}
}
