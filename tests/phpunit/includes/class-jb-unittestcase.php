<?php
/**
 * Base test case for JobBoardWP.
 *
 * @package JB\Tests
 */

/**
 * Class JB_UnitTestCase
 *
 * Every test runs inside a DB transaction (WP_UnitTestCase), so jobs, users and options created
 * here are rolled back. In-memory state that survives the rollback is reset in set_up().
 */
abstract class JB_UnitTestCase extends WP_UnitTestCase {

	/**
	 * Reset in-memory state that survives the DB rollback between tests.
	 */
	public function set_up() {
		parent::set_up();

		// `JB()->options()->update()` also writes to an in-memory cache that the DB rollback doesn't restore.
		JB()->options()->options = array();

		$this->reset_request_state();
		wp_set_current_user( 0 );
	}

	/**
	 * Restore in-memory state changed by the test.
	 */
	public function tear_down() {
		$this->reset_request_state();
		JB()->options()->options = array();

		parent::tear_down();
	}

	/**
	 * Clear the request superglobals.
	 */
	protected function reset_request_state() {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * Create a user with the JobBoardWP Employer role.
	 *
	 * @return int User ID.
	 */
	protected function create_employer() {
		return self::factory()->user->create( array( 'role' => 'jb_employer' ) );
	}

	/**
	 * Create a job.
	 *
	 * @param array $args Post args. `meta` is a shortcut for `meta_input`, e.g.
	 *                    `jb-expiry-date` (Y-m-d), `jb-is-filled`, `jb-is-featured`.
	 *
	 * @return int Job ID.
	 */
	protected function create_job( array $args = array() ) {
		$meta = isset( $args['meta'] ) ? $args['meta'] : array();
		unset( $args['meta'] );

		$args = array_merge(
			array(
				'post_type'   => 'jb-job',
				'post_status' => 'publish',
				'post_title'  => 'Test job',
				'meta_input'  => $meta,
			),
			$args
		);

		return self::factory()->post->create( $args );
	}

	/**
	 * Put a request into $_POST/$_REQUEST, the way an AJAX request from the front-end does.
	 *
	 * @param array       $data         Request data.
	 * @param string|null $nonce_action Nonce action to add as `nonce`, null for none.
	 */
	protected function set_request( array $data, $nonce_action = 'jb-frontend-nonce' ) {
		if ( null !== $nonce_action ) {
			$data['nonce'] = wp_create_nonce( $nonce_action );
		}

		$_POST    = $data;
		$_REQUEST = $data;
	}

	/**
	 * Run an AJAX handler and return its decoded JSON response.
	 *
	 * `wp_send_json_*()` ends with `wp_die()`; while the handler runs, it throws instead of exiting.
	 *
	 * @param callable $callback AJAX handler, e.g. array( JB()->ajax()->jobs(), 'delete_job' ).
	 *
	 * @return array|int Decoded JSON, or -1 when the handler died with `-1` (e.g. check_ajax_referer()).
	 */
	protected function call_ajax( callable $callback ) {
		$die_handler = static function () {
			return static function ( $message ) {
				throw new WPAjaxDieContinueException( is_scalar( $message ) ? (string) $message : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output.
			};
		};

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die_handler, PHP_INT_MAX );

		$ob_level = ob_get_level();
		ob_start();
		$message = '';
		try {
			$callback();
		} catch ( WPAjaxDieContinueException $e ) {
			$message = $e->getMessage();
		} finally {
			$output = '';
			while ( ob_get_level() > $ob_level ) {
				$output = ob_get_clean() . $output;
			}
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $die_handler, PHP_INT_MAX );
		}

		if ( '' === $output && '-1' === $message ) {
			return -1;
		}

		$this->assertJson( $output, 'The AJAX handler did not send JSON.' );
		return json_decode( $output, true );
	}
}
