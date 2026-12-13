<?php
/**
 * Unit tests for the security and correctness properties of release.yml.
 *
 * The release workflow is the one place the WordPress.org SVN credentials are
 * available, and it can only really be exercised by publishing a release. A
 * mistake here surfaces at release time or, worse, not at all. These tests pin
 * down the properties that make it safe and correct, so a later edit cannot
 * quietly undo them.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Release workflow test case.
 */
class ReleaseWorkflowTest extends TestCase {

	/**
	 * Contents of release.yml.
	 *
	 * @var string
	 */
	private $workflow;

	/**
	 * Loads the workflow.
	 */
	protected function setUp(): void {
		parent::setUp();
		$path = dirname( __DIR__ ) . '/.github/workflows/release.yml';
		$this->assertFileExists( $path );
		$this->workflow = file_get_contents( $path );
	}

	/**
	 * Returns the text of the step with the given name, up to the next step.
	 *
	 * @param string $name Step name.
	 * @return string
	 */
	private function step( string $name ): string {
		$matched = preg_match( '/^(\s*)- name: ' . preg_quote( $name, '/' ) . '\s*$(.*?)(?=^\1- |\z)/ms', $this->workflow, $matches );
		$this->assertSame( 1, $matched, "release.yml has no step named '{$name}'." );
		return $matches[2];
	}

	/**
	 * The job's token can write repository contents and nothing else.
	 *
	 * The repository default grants the workflow token write access to
	 * everything. Attaching the zip to the release only needs contents: write.
	 */
	public function test_job_token_is_limited_to_contents_write() {
		$matched = preg_match( '/^(\s+)permissions:\s*\n((?:\1\s+\S.*\n)+)/m', $this->workflow, $matches );
		$this->assertSame( 1, $matched, 'The release job must declare its token permissions.' );

		preg_match_all( '/^\s*([\w-]+):\s*(\S+)\s*$/m', $matches[2], $scopes, PREG_SET_ORDER );
		$granted = array();
		foreach ( $scopes as $scope ) {
			$granted[ $scope[1] ] = $scope[2];
		}
		$this->assertSame( array( 'contents' => 'write' ), $granted, 'The release job token must be limited to contents: write.' );
	}

	/**
	 * Checkout leaves no git credentials behind for later steps to read.
	 *
	 * The deploy step holds the SVN credentials and runs third-party code; it
	 * has no use for the GitHub token, so it should not be able to read it.
	 */
	public function test_checkout_does_not_persist_credentials() {
		$this->assertMatchesRegularExpression( '/^\s*persist-credentials:\s*false\s*$/m', $this->step( 'Checkout code' ) );
	}

	/**
	 * No shell script interpolates a ${{ }} expression.
	 *
	 * GitHub substitutes expressions into the script text before the shell
	 * runs, so a value containing quotes or $(...) becomes code. Values must
	 * be passed through env and referenced as shell variables.
	 */
	public function test_run_scripts_do_not_interpolate_expressions() {
		preg_match_all( '/^(\s*)run:\s*(\|[-+]?\s*\n(?:(?:\1\s+.*)?\n)*|.*$)/m', $this->workflow, $runs );
		$this->assertNotEmpty( $runs[2], 'release.yml has no run: steps; this check would pass vacuously.' );

		foreach ( $runs[2] as $script ) {
			$this->assertStringNotContainsString( '${{', $script, "A run: script in release.yml interpolates an expression:\n{$script}" );
		}
	}

	/**
	 * The deploy step produces the zip that the upload step attaches.
	 */
	public function test_deploy_step_generates_the_zip() {
		$deploy = $this->step( 'WordPress Plugin Deploy' );

		$this->assertMatchesRegularExpression( '/^\s*id:\s*deploy\s*$/m', $deploy, 'The upload step reads steps.deploy.outputs; the deploy step must keep id: deploy.' );
		$this->assertMatchesRegularExpression( '/^\s*generate-zip:\s*true\s*$/m', $deploy, 'Without generate-zip: true there is no zip to attach to the release.' );
	}

	/**
	 * The zip is attached to the release that triggered the workflow.
	 */
	public function test_zip_is_uploaded_to_the_triggering_release() {
		$upload = $this->step( 'Upload release asset' );

		$this->assertMatchesRegularExpression( '/^\s*RELEASE_TAG:\s*\$\{\{\s*github\.event\.release\.tag_name\s*\}\}\s*$/m', $upload );
		$this->assertMatchesRegularExpression( '/^\s*ZIP_PATH:\s*\$\{\{\s*steps\.deploy\.outputs\.zip-path\s*\}\}\s*$/m', $upload );
		$this->assertMatchesRegularExpression( '/^\s*GH_TOKEN:\s*\$\{\{\s*secrets\.GITHUB_TOKEN\s*\}\}\s*$/m', $upload );
		$this->assertMatchesRegularExpression( '/gh release upload "\$RELEASE_TAG" "\$ZIP_PATH"/', $upload );
	}

	/**
	 * The deploy job runs in the protected wordpress-org environment.
	 *
	 * The environment's required reviewer is what makes a person approve each
	 * WordPress.org deploy; without this key the job runs the moment a release
	 * is published. The key must sit at job level: a mis-indented copy would be
	 * invalid or ignored.
	 */
	public function test_job_runs_in_the_wordpress_org_environment() {
		$this->assertSame( 1, preg_match( '/^(\s+)runs-on:/m', $this->workflow, $job ), 'release.yml has no runs-on key to locate the job.' );
		$indent = preg_quote( $job[1], '/' );

		// Either "environment: wordpress-org" or a mapping with "name: wordpress-org".
		$matched = preg_match( '/^' . $indent . 'environment:[ \t]*([\w-]*)[ \t]*\n(?:(?:' . $indent . '[ \t]+.*\n)*?' . $indent . '[ \t]+name:[ \t]*([\w-]+))?/m', $this->workflow, $matches );
		$this->assertSame( 1, $matched, 'The release job must declare a job-level environment.' );
		$name = '' !== $matches[1] ? $matches[1] : ( $matches[2] ?? '' );
		$this->assertSame( 'wordpress-org', $name, 'The release job must run in the wordpress-org environment, which carries the approval rule.' );
		$this->assertSame( 1, preg_match_all( '/^\s*environment:/m', $this->workflow ), 'release.yml must declare exactly one environment.' );
	}
}
