<?php
/**
 * Post type, taxonomies, post statuses, shortcodes and cron events registered on load.
 *
 * @package JB\Tests
 */

/**
 * Class JB_Core_RegistrationTest
 *
 * @group core
 * @covers \jb\common\CPT
 * @covers \jb\common\Cron
 */
class JB_Core_RegistrationTest extends JB_UnitTestCase {

	public function test_job_post_type_is_registered_with_own_capabilities() {
		$this->assertTrue( post_type_exists( 'jb-job' ) );

		$post_type = get_post_type_object( 'jb-job' );
		$this->assertTrue( $post_type->public );
		$this->assertTrue( $post_type->show_in_rest );
		$this->assertTrue( $post_type->map_meta_cap );
		$this->assertSame( 'edit_jb-jobs', $post_type->cap->edit_posts );
		$this->assertSame( 'create_jb-jobs', $post_type->cap->create_posts );
		$this->assertSame( 'job', $post_type->rewrite['slug'] );
	}

	public function test_job_taxonomies_are_registered() {
		$this->assertTrue( taxonomy_exists( 'jb-job-type' ) );
		$this->assertTrue( is_object_in_taxonomy( 'jb-job', 'jb-job-type' ) );
		$this->assertSame( 'manage_jb-job-types', get_taxonomy( 'jb-job-type' )->cap->manage_terms );

		// Job categories are on by default (`job-categories` setting).
		$this->assertTrue( taxonomy_exists( 'jb-job-category' ) );
		$this->assertTrue( is_object_in_taxonomy( 'jb-job', 'jb-job-category' ) );
	}

	public function test_job_categories_taxonomy_follows_setting() {
		JB()->options()->update( 'job-categories', false );
		$this->assertArrayNotHasKey( 'jb-job-category', JB()->common()->cpt()->get_taxonomies() );

		JB()->options()->update( 'job-categories', true );
		$this->assertArrayHasKey( 'jb-job-category', JB()->common()->cpt()->get_taxonomies() );
	}

	public function test_custom_post_statuses_are_registered() {
		$expired = get_post_status_object( 'jb-expired' );
		$preview = get_post_status_object( 'jb-preview' );

		$this->assertNotNull( $expired );
		$this->assertTrue( $expired->public );
		$this->assertTrue( $expired->exclude_from_search );

		$this->assertNotNull( $preview );
		$this->assertFalse( $preview->public, 'Job previews must not be public.' );
	}

	/**
	 * @dataProvider data_shortcodes
	 *
	 * @param string $tag Shortcode tag.
	 */
	public function test_shortcode_is_registered( $tag ) {
		$this->assertTrue( shortcode_exists( $tag ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_shortcodes() {
		return array(
			'post job'        => array( 'jb_post_job' ),
			'single job'      => array( 'jb_job' ),
			'jobs list'       => array( 'jb_jobs' ),
			'jobs dashboard'  => array( 'jb_jobs_dashboard' ),
			'categories list' => array( 'jb_job_categories_list' ),
			'recent jobs'     => array( 'jb_recent_jobs' ),
		);
	}

	/**
	 * @dataProvider data_cron_events
	 *
	 * @param string $hook Cron hook.
	 */
	public function test_maintenance_cron_events_are_scheduled( $hook ) {
		JB()->common()->cron()->maybe_schedule_tasks();

		$this->assertNotFalse( wp_next_scheduled( $hook ), "Cron event {$hook} is not scheduled." );
		$this->assertNotFalse( has_action( $hook ), "Cron event {$hook} has no handler." );
	}

	/**
	 * @return array[]
	 */
	public static function data_cron_events() {
		return array(
			'expire jobs'        => array( 'jb_check_for_expired_jobs' ),
			'expiry reminders'   => array( 'jb_check_for_reminder_expired_jobs' ),
			'delete old preview' => array( 'jb_delete_old_previews' ),
			'delete temp files'  => array( 'jb_delete_temp_files' ),
		);
	}

	public function test_deactivation_unschedules_cron_events() {
		JB()->common()->cron()->maybe_schedule_tasks();
		JB()->common()->cron()->unschedule_tasks();

		$this->assertFalse( wp_next_scheduled( 'jb_check_for_expired_jobs' ) );
		$this->assertFalse( wp_next_scheduled( 'jb_delete_old_previews' ) );
	}
}
