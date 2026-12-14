<?php
/**
 * Hourly maintenance task `jb_check_for_expired_jobs`: published jobs whose expiry date has passed
 * get the `jb-expired` status; filled jobs and jobs without an expiry date stay published.
 *
 * @package JB\Tests
 */

/**
 * Class JB_Jobs_ExpiredJobsCronTest
 *
 * @group jobs
 * @group cron
 * @covers \jb\common\Job::check_for_expired_jobs
 */
class JB_Jobs_ExpiredJobsCronTest extends JB_UnitTestCase {

	/**
	 * @dataProvider data_expiry
	 *
	 * @param string $expiry_date `jb-expiry-date` meta, '' for none.
	 * @param bool   $filled      `jb-is-filled` meta.
	 * @param string $status      Job status before the task runs.
	 * @param string $expected    Job status after the task runs.
	 */
	public function test_expiry( $expiry_date, $filled, $status, $expected ) {
		$meta = array( 'jb-is-filled' => $filled );
		if ( '' !== $expiry_date ) {
			$meta['jb-expiry-date'] = gmdate( 'Y-m-d', strtotime( $expiry_date ) );
		}
		$job_id = $this->create_job(
			array(
				'post_status' => $status,
				'meta'        => $meta,
			)
		);

		do_action( 'jb_check_for_expired_jobs' );

		$this->assertSame( $expected, get_post_status( $job_id ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_expiry() {
		return array(
			'expired yesterday'         => array( '-1 day', false, 'publish', 'jb-expired' ),
			'expires today'             => array( 'today', false, 'publish', 'jb-expired' ),
			'expires tomorrow'          => array( '+1 day', false, 'publish', 'publish' ),
			'no expiry date'            => array( '', false, 'publish', 'publish' ),
			'expired but filled'        => array( '-1 day', true, 'publish', 'publish' ),
			'expired but still pending' => array( '-1 day', false, 'pending', 'pending' ),
		);
	}

	public function test_job_without_filled_meta_expires() {
		$job_id = $this->create_job( array( 'meta' => array( 'jb-expiry-date' => gmdate( 'Y-m-d', strtotime( '-3 days' ) ) ) ) );

		JB()->common()->job()->check_for_expired_jobs();

		$this->assertSame( 'jb-expired', get_post_status( $job_id ) );
		$this->assertTrue( JB()->common()->job()->is_expired( $job_id ) );
	}

	public function test_expired_action_fires_once_per_expired_job() {
		$expired = $this->create_job( array( 'meta' => array( 'jb-expiry-date' => gmdate( 'Y-m-d', strtotime( '-1 day' ) ) ) ) );
		$this->create_job( array( 'meta' => array( 'jb-expiry-date' => gmdate( 'Y-m-d', strtotime( '+5 days' ) ) ) ) );

		$fired = array();
		add_action(
			'jb_job_is_expired',
			static function ( $job_id ) use ( &$fired ) {
				$fired[] = $job_id;
			}
		);

		JB()->common()->job()->check_for_expired_jobs();
		// A second run doesn't touch jobs that are already expired.
		JB()->common()->job()->check_for_expired_jobs();

		$this->assertSame( array( $expired ), $fired );
	}
}
