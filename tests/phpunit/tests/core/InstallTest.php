<?php
/**
 * Plugin activation: version, default settings, the Employer role and capabilities, default job types,
 * predefined pages.
 *
 * @package JB\Tests
 */

/**
 * Class JB_Core_InstallTest
 *
 * @group core
 * @covers \jb\admin\Install
 */
class JB_Core_InstallTest extends JB_UnitTestCase {

	public function test_activation_stores_current_version() {
		$this->assertSame( JB_VERSION, JB()->options()->get( 'version' ) );
		$this->assertNotEmpty( JB()->options()->get( 'first_activation_date' ) );
	}

	public function test_activation_writes_default_settings() {
		foreach ( JB()->config()->get( 'defaults' ) as $key => $value ) {
			// Loose comparison: options read back from the DB are strings (false is stored as '').
			$this->assertEquals(
				$value,
				get_option( JB()->options()->get_key( $key ) ),
				"Default setting {$key} was not written on activation."
			);
		}
	}

	public function test_default_settings_do_not_overwrite_saved_settings() {
		JB()->options()->update( 'job-duration', 7 );

		JB()->install()->set_defaults( JB()->config()->get( 'defaults' ) );

		$this->assertSame( 7, (int) get_option( 'jb_job-duration' ) );
	}

	public function test_employer_role_is_created_with_job_caps_only() {
		$role = get_role( 'jb_employer' );

		$this->assertNotNull( $role, 'The jb_employer role does not exist.' );
		foreach ( array( 'edit_jb-job', 'read_jb-job', 'delete_jb-job' ) as $cap ) {
			$this->assertTrue( $role->has_cap( $cap ), "jb_employer lacks {$cap}." );
		}
		foreach ( array( 'edit_others_jb-jobs', 'publish_jb-jobs', 'delete_others_jb-jobs', 'manage_jb-job-types' ) as $cap ) {
			$this->assertFalse( $role->has_cap( $cap ), "jb_employer must not have {$cap}." );
		}
	}

	public function test_administrator_gets_all_job_caps() {
		$role = get_role( 'administrator' );

		foreach ( JB()->config()->get( 'capabilities_map' )['administrator'] as $cap ) {
			$this->assertTrue( $role->has_cap( $cap ), "administrator lacks {$cap}." );
		}
	}

	public function test_first_install_creates_default_job_types_with_colors() {
		// The WP test suite deletes all terms after each test class, so run the first install again.
		JB()->options()->delete( 'version' );
		JB()->install()->single_site_activation();

		$this->assertSame( JB_VERSION, JB()->options()->get( 'version' ) );

		$expected = array( 'full-time', 'part-time', 'internship', 'freelance', 'temporary', 'graduate', 'volunteer' );

		foreach ( $expected as $slug ) {
			$term = get_term_by( 'slug', $slug, 'jb-job-type' );
			$this->assertInstanceOf( WP_Term::class, $term, "Job type {$slug} was not created." );
			$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', get_term_meta( $term->term_id, 'jb-color', true ) );
			$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', get_term_meta( $term->term_id, 'jb-background', true ) );
		}
	}

	public function test_upgrade_does_not_recreate_deleted_job_types() {
		JB()->options()->update( 'version', '1.0.0' );

		JB()->install()->single_site_activation();

		$this->assertSame( JB_VERSION, JB()->options()->get( 'version' ) );
		$this->assertFalse( get_term_by( 'slug', 'full-time', 'jb-job-type' ) );
	}

	public function test_predefined_pages_are_created_once() {
		$this->act_as_admin();

		JB()->install()->predefined_pages();

		$ids = array();
		foreach ( JB()->config()->get( 'predefined_pages' ) as $slug => $data ) {
			$page_id = (int) JB()->options()->get( JB()->options()->get_predefined_page_option_key( $slug ) );
			$page    = get_post( $page_id );

			$this->assertInstanceOf( WP_Post::class, $page, "Predefined page {$slug} was not created." );
			$this->assertSame( 'page', $page->post_type );
			$this->assertSame( 'publish', $page->post_status );
			if ( ! empty( $data['content'] ) ) {
				$this->assertSame( $data['content'], $page->post_content );
			}
			$ids[ $slug ] = $page_id;
		}

		// A second run keeps the existing pages.
		JB()->install()->predefined_pages();
		foreach ( $ids as $slug => $page_id ) {
			$this->assertSame( $page_id, (int) JB()->options()->get( JB()->options()->get_predefined_page_option_key( $slug ) ) );
		}
	}

	/**
	 * Log in as a new administrator.
	 */
	private function act_as_admin() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}
}
