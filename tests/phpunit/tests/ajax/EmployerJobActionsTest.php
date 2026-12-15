<?php
/**
 * Jobs Dashboard AJAX actions (`jb-delete-job`, `jb-fill-job`, `jb-unfill-job`, `jb-get-employer-jobs`):
 * nonce check and that an employer can only act on their own jobs.
 *
 * @package JB\Tests
 */

/**
 * Class JB_Ajax_EmployerJobActionsTest
 *
 * @group ajax
 * @group security
 * @covers \jb\ajax\Jobs
 */
class JB_Ajax_EmployerJobActionsTest extends JB_UnitTestCase {

	/**
	 * @var int
	 */
	private $owner;

	/**
	 * @var int
	 */
	private $job_id;

	public function set_up() {
		parent::set_up();

		$this->owner  = $this->create_employer();
		$this->job_id = $this->create_job( array( 'post_author' => $this->owner ) );
	}

	public function test_handlers_are_registered_for_logged_in_users_only() {
		// JB registers the AJAX handlers when it loads jb\ajax\Init on AJAX requests. Hooks added by an earlier
		// test are removed after it, so register them on a new instance.
		new jb\ajax\Init();

		foreach ( array( 'jb-delete-job', 'jb-fill-job', 'jb-unfill-job', 'jb-get-employer-jobs' ) as $action ) {
			$this->assertNotFalse( has_action( "wp_ajax_{$action}" ), "{$action} is not registered." );
			$this->assertFalse( has_action( "wp_ajax_nopriv_{$action}" ), "{$action} must not be open to visitors." );
		}
	}

	/**
	 * @dataProvider data_handlers
	 *
	 * @param string $handler Method of JB()->ajax()->jobs().
	 */
	public function test_wrong_nonce_is_rejected( $handler ) {
		wp_set_current_user( $this->owner );
		$this->set_request( array( 'job_id' => $this->job_id ), null );
		$_POST['nonce']    = 'invalid';
		$_REQUEST['nonce'] = 'invalid';

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), $handler ) );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Wrong AJAX Nonce', $response['data'] );
		$this->assertSame( 'publish', get_post_status( $this->job_id ) );
		$this->assertFalse( JB()->common()->job()->is_filled( $this->job_id ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_handlers() {
		return array(
			'delete' => array( 'delete_job' ),
			'fill'   => array( 'fill_job' ),
			'unfill' => array( 'unfill_job' ),
		);
	}

	/**
	 * @dataProvider data_not_owner
	 *
	 * @param string $role Role of the acting user, '' for a visitor.
	 */
	public function test_other_user_cannot_delete_job( $role ) {
		$this->act_as_role( $role );
		$this->set_request( array( 'job_id' => $this->job_id ) );

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'delete_job' ) );

		$this->assertFalse( $response['success'] );
		$this->assertInstanceOf( WP_Post::class, get_post( $this->job_id ), 'The job was deleted by another user.' );
	}

	/**
	 * @dataProvider data_not_owner
	 *
	 * @param string $role Role of the acting user, '' for a visitor.
	 */
	public function test_other_user_cannot_fill_job( $role ) {
		$this->act_as_role( $role );
		$this->set_request( array( 'job_id' => $this->job_id ) );

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'fill_job' ) );

		$this->assertFalse( $response['success'] );
		$this->assertFalse( JB()->common()->job()->is_filled( $this->job_id ) );
	}

	/**
	 * @dataProvider data_not_owner
	 *
	 * @param string $role Role of the acting user, '' for a visitor.
	 */
	public function test_other_user_cannot_unfill_job( $role ) {
		update_post_meta( $this->job_id, 'jb-is-filled', true );
		$this->act_as_role( $role );
		$this->set_request( array( 'job_id' => $this->job_id ) );

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'unfill_job' ) );

		$this->assertFalse( $response['success'] );
		$this->assertTrue( JB()->common()->job()->is_filled( $this->job_id ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_not_owner() {
		return array(
			'visitor'         => array( '' ),
			'other employer'  => array( 'jb_employer' ),
			'subscriber'      => array( 'subscriber' ),
		);
	}

	public function test_owner_can_delete_job() {
		wp_set_current_user( $this->owner );
		$this->set_request( array( 'job_id' => $this->job_id ) );

		$deleted = array();
		add_action(
			'jb-after-job-delete',
			static function ( $job_id ) use ( &$deleted ) {
				$deleted[] = $job_id;
			}
		);

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'delete_job' ) );

		$this->assertTrue( $response['success'] );
		$this->assertNull( get_post( $this->job_id ), 'The job must be deleted permanently.' );
		$this->assertSame( array( $this->job_id ), $deleted );
	}

	public function test_owner_can_fill_and_unfill_job() {
		wp_set_current_user( $this->owner );
		$this->set_request( array( 'job_id' => $this->job_id ) );

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'fill_job' ) );
		$this->assertTrue( $response['success'] );
		$this->assertTrue( JB()->common()->job()->is_filled( $this->job_id ) );
		$this->assertSame( $this->job_id, $response['data']['jobs'][0]['id'] );
		$this->assertSame( 'filled', $response['data']['jobs'][0]['status'] );

		// Filling again is an error.
		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'fill_job' ) );
		$this->assertFalse( $response['success'] );

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'unfill_job' ) );
		$this->assertTrue( $response['success'] );
		$this->assertFalse( JB()->common()->job()->is_filled( $this->job_id ) );
		$this->assertSame( 'not-filled', $response['data']['jobs'][0]['status'] );
	}

	public function test_missing_job_is_rejected() {
		wp_set_current_user( $this->owner );
		$this->set_request( array( 'job_id' => PHP_INT_MAX ) );

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'delete_job' ) );

		$this->assertFalse( $response['success'] );
	}

	public function test_employer_dashboard_lists_only_own_jobs() {
		$other_job = $this->create_job( array( 'post_author' => $this->create_employer() ) );
		$draft     = $this->create_job(
			array(
				'post_author' => $this->owner,
				'post_status' => 'pending',
			)
		);
		wp_set_current_user( $this->owner );
		$this->set_request( array() );

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'get_employer_jobs' ) );

		$this->assertTrue( $response['success'] );
		$ids = wp_list_pluck( $response['data']['jobs'], 'id' );
		sort( $ids );
		$this->assertSame( array( $this->job_id, $draft ), $ids );
		$this->assertNotContains( $other_job, $ids );
	}

	/**
	 * Log in as a new user with the given role, or log out.
	 *
	 * @param string $role Role, '' for a visitor.
	 */
	private function act_as_role( $role ) {
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );
	}
}
