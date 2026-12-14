<?php
/**
 * Job status helpers: status slug/label, filled/expired flags, whether a job can be applied for,
 * expiry date calculation.
 *
 * @package JB\Tests
 */

/**
 * Class JB_Jobs_JobStatusTest
 *
 * @group jobs
 * @covers \jb\common\Job
 */
class JB_Jobs_JobStatusTest extends JB_UnitTestCase {

	/**
	 * @dataProvider data_status
	 *
	 * @param string $post_status   Job post status.
	 * @param bool   $filled        `jb-is-filled` meta.
	 * @param string $raw           Expected raw status.
	 * @param string $label         Expected status label.
	 * @param bool   $expired       Expected is_expired().
	 * @param bool   $can_be_applied Expected can_applied().
	 */
	public function test_status( $post_status, $filled, $raw, $label, $expired, $can_be_applied ) {
		$job_id = $this->create_job(
			array(
				'post_status' => $post_status,
				'meta'        => array( 'jb-is-filled' => $filled ),
			)
		);

		$this->assertSame( $raw, JB()->common()->job()->get_status( $job_id, true ) );
		$this->assertSame( $label, JB()->common()->job()->get_status( $job_id ) );
		$this->assertSame( $filled, JB()->common()->job()->is_filled( $job_id ) );
		$this->assertSame( $expired, JB()->common()->job()->is_expired( $job_id ) );
		$this->assertSame( $can_be_applied, JB()->common()->job()->can_applied( $job_id ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_status() {
		return array(
			'published, open'   => array( 'publish', false, 'not-filled', 'Not-filled', false, true ),
			'published, filled' => array( 'publish', true, 'filled', 'Filled', false, false ),
			'expired'           => array( 'jb-expired', false, 'jb-expired', 'Expired', true, false ),
			'pending review'    => array( 'pending', false, 'pending', 'Pending', false, true ),
			'preview'           => array( 'jb-preview', false, 'draft', 'Draft', false, false ),
		);
	}

	public function test_status_of_missing_job_is_empty() {
		$this->assertSame( '', JB()->common()->job()->get_status( PHP_INT_MAX ) );
		$this->assertFalse( JB()->common()->job()->is_expired( PHP_INT_MAX ) );
		$this->assertFalse( JB()->common()->job()->can_applied( PHP_INT_MAX ) );
	}

	public function test_featured_flag() {
		$featured = $this->create_job( array( 'meta' => array( 'jb-is-featured' => 1 ) ) );
		$regular  = $this->create_job();

		$this->assertTrue( JB()->common()->job()->is_featured( $featured ) );
		$this->assertFalse( JB()->common()->job()->is_featured( $regular ) );
	}

	public function test_expiry_is_job_duration_days_from_today() {
		JB()->options()->update( 'job-duration', 14 );

		$this->assertSame( gmdate( 'Y-m-d', strtotime( '+14 days' ) ), JB()->common()->job()->calculate_expiry() );
	}

	public function test_no_expiry_without_job_duration() {
		JB()->options()->update( 'job-duration', 0 );

		$this->assertSame( '', JB()->common()->job()->calculate_expiry() );
	}

	public function test_expiry_date_of_job() {
		$job_id = $this->create_job( array( 'meta' => array( 'jb-expiry-date' => '2030-05-01' ) ) );

		$this->assertSame( '2030-05-01', JB()->common()->job()->get_expiry_date_raw( $job_id ) );
		$this->assertNotSame( '', JB()->common()->job()->get_expiry_date( $job_id ) );
		$this->assertSame( '', JB()->common()->job()->get_expiry_date( $this->create_job() ) );
	}
}
