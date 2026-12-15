<?php
/**
 * Public jobs list AJAX (`jb-get-jobs`, also for visitors): only published (and, unless hidden,
 * expired) jobs are listed; drafts, pending jobs and previews never leak.
 *
 * @package JB\Tests
 */

/**
 * Class JB_Ajax_JobsListTest
 *
 * @group ajax
 * @group security
 * @covers \jb\ajax\Jobs::get_jobs
 */
class JB_Ajax_JobsListTest extends JB_UnitTestCase {

	public function set_up() {
		parent::set_up();

		$author = $this->create_employer();
		foreach ( array( 'publish', 'jb-expired', 'draft', 'pending', 'jb-preview', 'private' ) as $status ) {
			$this->create_job(
				array(
					'post_author' => $author,
					'post_status' => $status,
					'post_title'  => "Job {$status}",
				)
			);
		}
		$this->create_job(
			array(
				'post_author' => $author,
				'post_title'  => 'Job filled',
				'meta'        => array( 'jb-is-filled' => true ),
			)
		);
	}

	public function test_handler_is_open_to_visitors() {
		// JB registers the AJAX handlers when it loads jb\ajax\Init on AJAX requests. Hooks added by an earlier
		// test are removed after it, so register them on a new instance.
		new jb\ajax\Init();

		$this->assertNotFalse( has_action( 'wp_ajax_nopriv_jb-get-jobs' ) );
	}

	public function test_visitor_sees_published_and_expired_jobs_only() {
		$this->set_request( array() );

		$this->assertSame( array( 'Job filled', 'Job jb-expired', 'Job publish' ), $this->listed_titles() );
	}

	public function test_expired_jobs_can_be_hidden() {
		$this->set_request( array( 'hide_expired' => 1 ) );

		$this->assertSame( array( 'Job filled', 'Job publish' ), $this->listed_titles() );
	}

	public function test_filled_only() {
		$this->set_request( array( 'filled_only' => 1 ) );

		$this->assertSame( array( 'Job filled' ), $this->listed_titles() );
	}

	public function test_wrong_nonce_is_rejected() {
		$this->set_request( array( 'nonce' => 'invalid' ), null );

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'get_jobs' ) );

		$this->assertFalse( $response['success'] );
	}

	/**
	 * Run the jobs list request and return the sorted job titles.
	 *
	 * @return string[]
	 */
	private function listed_titles() {
		// Runs on an early hook of the request in production; reads `per_page` or the setting.
		JB()->ajax()->jobs()->init_variables();

		$response = $this->call_ajax( array( JB()->ajax()->jobs(), 'get_jobs' ) );

		$this->assertTrue( $response['success'] );
		$titles = wp_list_pluck( $response['data']['jobs'], 'title' );
		sort( $titles );

		return $titles;
	}
}
