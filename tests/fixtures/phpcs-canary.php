<?php
/**
 * PHPCS canary fixture. Deliberately violates the project ruleset.
 *
 * Never loaded by the plugin or by PHPUnit. PhpcsCanaryTest runs the project
 * ruleset over this file and asserts every violation below is still reported.
 * If a lint dependency upgrade silently drops a rule, that test fails.
 *
 * Each violating line names the sniff expected to catch it. Add a line here
 * (and to PhpcsCanaryTest::EXPECTED_SNIFFS) for any rule worth guarding.
 *
 * @package Custom_404_Pro
 */

/**
 * Canary.
 *
 * @return mixed
 */
function c4p_phpcs_canary() {
	global $wpdb;

	// WordPress.Security.EscapeOutput.OutputNotEscaped.
	echo $wpdb->prefix;

	// WordPress.DB.PreparedSQL.InterpolatedNotPrepared. ($wpdb properties are
	// exempt from this sniff, so the value must be an ordinary variable.)
	$log_id = get_query_var( 'c4p_log_id' );
	$wpdb->query( "DELETE FROM {$wpdb->prefix}c4p_logs WHERE id = $log_id" );

	// Squiz.PHP.Eval.Discouraged.
	eval( 'return 1;' );

	// WordPress.PHP.RestrictedPHPFunctions.create_function_create_function.
	return create_function( '', 'return 1;' );
}

/**
 * Canary: a form handler that acts on POST data without verifying a nonce.
 *
 * @return string
 */
function c4p_phpcs_canary_post_without_nonce() {
	// WordPress.Security.NonceVerification.Missing.
	return sanitize_text_field( wp_unslash( $_POST['mode'] ?? '' ) );
}

/**
 * Canary: an action read from $_REQUEST without verifying a nonce.
 *
 * WPCS reports this as a warning, which the ruleset promotes to an error.
 * Without that promotion every log action in the plugin would be unguarded.
 *
 * @return string
 */
function c4p_phpcs_canary_request_without_nonce() {
	// WordPress.Security.NonceVerification.Recommended.
	return sanitize_text_field( wp_unslash( $_REQUEST['action'] ?? '' ) );
}

/**
 * Canary: functions and extensions removed in a PHP version the plugin supports.
 *
 * Only constructs PHP 7.4 can still parse belong here: the CI syntax job runs
 * php -l on every file, this one included, under PHP 7.4.
 *
 * @param array $items Items.
 * @return mixed
 */
function c4p_phpcs_canary_removed_php_features( array $items ) {
	// PHPCompatibility.FunctionUse.RemovedFunctions.eachDeprecated (removed in PHP 8.0).
	$first = each( $items );

	// PHPCompatibility.Extensions.RemovedExtensions.mysql_DeprecatedRemoved (removed in PHP 7.0).
	return mysql_query( 'SELECT 1' ) ? $first : null;
}

/**
 * Canary: translatable strings without the plugin's text domain.
 */
function c4p_phpcs_canary_text_domain() {
	// WordPress.WP.I18n.TextDomainMismatch.
	echo esc_html__( 'Wrong domain', 'some-other-plugin' );

	// WordPress.WP.I18n.MissingArgDomain.
	echo esc_html__( 'Missing domain' );
}
