<?php
/** Public newsletter submission abuse regression tests. */

/** @group ajax */
class PUM_Newsletter_Rate_Limit_Test extends WP_Ajax_UnitTestCase {
	private $old_ip;
	private $overrides = 0;

	public function set_up() {
		parent::set_up();
		$this->old_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null;
		$_SERVER['REMOTE_ADDR'] = '192.0.2.23';
		delete_transient( 'pum_sub_rl_' . wp_hash( $_SERVER['REMOTE_ADDR'] ) );
		add_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'limit' ] );
		add_filter( 'pum_sub_form_validation', [ $this, 'stop_before_provider' ], 999 );
		add_action( 'pum_sub_form_ajax_override', [ $this, 'record_override' ] );
		add_action( 'wp_ajax_pum_sub_form', [ 'PUM_Newsletters', 'ajax_request' ] );
	}

	public function tear_down() {
		delete_transient( 'pum_sub_rl_' . wp_hash( $_SERVER['REMOTE_ADDR'] ) );
		if ( null === $this->old_ip ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->old_ip;
		}
		remove_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'limit' ] );
		remove_filter( 'pum_sub_form_validation', [ $this, 'stop_before_provider' ], 999 );
		remove_action( 'pum_sub_form_ajax_override', [ $this, 'record_override' ] );
		remove_action( 'wp_ajax_pum_sub_form', [ 'PUM_Newsletters', 'ajax_request' ] );
		parent::tear_down();
	}

	public function limit() {
		return [ 'max' => 1, 'window' => 600 ];
	}

	public function stop_before_provider( $errors ) {
		$errors->add( 'test_stop', 'Stopped before provider.' );
		return $errors;
	}

	public function record_override() {
		++$this->overrides;
	}

	public function test_repeated_public_submissions_are_throttled() {
		wp_set_current_user( 0 );
		$_POST = [ 'values' => [ 'email' => 'test@example.org', 'provider' => 'none' ] ];
		$first = $this->submit();
		$this->assertSame( 'test_stop', $first['data']['errors'][0]['code'] );
		$second = $this->submit();
		$this->assertSame( 'rate_limited', $second['data']['errors'][0]['code'] );
		$this->assertSame( 1, $this->overrides );
	}

	private function submit() {
		$this->_last_response = '';
		try {
			$this->_handleAjax( 'pum_sub_form' );
			$this->fail( 'Submission did not terminate.' );
		} catch ( WPAjaxDieContinueException $exception ) {
			return json_decode( $this->_last_response, true );
		}
	}
}
