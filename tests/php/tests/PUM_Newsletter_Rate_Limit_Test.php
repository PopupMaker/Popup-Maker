<?php
/**
 * Public newsletter submission abuse regression tests.
 *
 * @package PopupMaker
 */

/** @group ajax */
class PUM_Newsletter_Rate_Limit_Test extends WP_Ajax_UnitTestCase {
	private $old_ip;
	private $overrides         = 0;
	private $simulate_existing = false;

	public function set_up() {
		parent::set_up();
		$this->old_ip           = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null;
		$_SERVER['REMOTE_ADDR'] = '192.0.2.23';
		delete_transient( 'pum_sub_rl_' . wp_hash( '192.0.2.23' ) );
		add_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'limit' ] );
		add_filter( 'pum_sub_form_validation', [ $this, 'stop_before_provider' ], 999 );
		add_action( 'pum_sub_form_ajax_override', [ $this, 'record_override' ] );
		add_action( 'wp_ajax_pum_sub_form', [ 'PUM_Newsletters', 'ajax_request' ] );
	}

	public function tear_down() {
		delete_transient( 'pum_sub_rl_' . wp_hash( '192.0.2.23' ) );
		delete_transient( 'pum_sub_rl_' . wp_hash( '192.0.2.23' ) );
		delete_transient( 'pum_sub_em_' . wp_hash( 'test@example.org' ) );
		if ( null === $this->old_ip ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->old_ip;
		}
		remove_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'limit' ] );
		remove_filter( 'popup_maker/newsletter/email_rate_limit', [ $this, 'limit' ] );
		remove_filter( 'pum_sub_form_validation', [ $this, 'stop_before_provider' ], 999 );
		remove_action( 'pum_sub_form_ajax_override', [ $this, 'record_override' ] );
		remove_action( 'wp_ajax_pum_sub_form', [ 'PUM_Newsletters', 'ajax_request' ] );
		parent::tear_down();
	}

	public function test_network_and_email_counters_keep_their_original_deadline() {
		wp_set_current_user( 0 );
		remove_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'limit' ] );
		$keys     = [ 'pum_sub_rl_' . wp_hash( '192.0.2.23' ), 'pum_sub_em_' . wp_hash( 'test@example.org' ) ];
		$deadline = time() + 60;
		foreach ( $keys as $key ) {
			set_transient( $key, [
				'count'   => 1,
				'expires' => $deadline,
			], 60 );
		}
		$_POST = [
			'values' => [
				'email'    => 'test@example.org',
				'provider' => 'none',
			],
		];
		$this->submit();
		foreach ( $keys as $key ) {
			$state = get_transient( $key );
			$this->assertSame( 2, $state['count'] );
			$this->assertSame( $deadline, $state['expires'] );
		}
	}

	public function limit() {
		return [
			'max'    => 1,
			'window' => 600,
		];
	}

	public function stop_before_provider( $errors ) {
		$errors->add( 'test_stop', 'Stopped before provider.' );
		return $errors;
	}

	public function record_override() {
		++$this->overrides;
	}

	public function simulate_provider( $values, &$response, &$errors ) {
		if ( $this->simulate_existing ) {
			$response['already_subscribed'] = true;
			$errors->add( 'already_subscribed', 'Already subscribed.' );
		}
	}

	public function no_limit() {
		return [
			'max'    => 0,
			'window' => 600,
		];
	}

	public function test_repeated_public_submissions_are_throttled() {
		wp_set_current_user( 0 );
		$_POST = [
			'values' => [
				'email'    => 'test@example.org',
				'provider' => 'none',
			],
		];
		$first = $this->submit();
		$this->assertSame( 'test_stop', $first['data']['errors'][0]['code'] );
		$second = $this->submit();
		$this->assertSame( 'rate_limited', $second['data']['errors'][0]['code'] );
		$this->assertSame( 1, $this->overrides );
	}

	public function test_query_string_and_array_share_the_email_limit() {
		remove_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'limit' ] );
		add_filter( 'popup_maker/newsletter/email_rate_limit', [ $this, 'limit' ] );
		wp_set_current_user( 0 );
		$_POST = [ 'values' => 'Email=test%40example.org&provider=none' ];
		$this->assertSame( 'test_stop', $this->submit()['data']['errors'][0]['code'] );
		$_POST['values'] = [ 'email' => 'test@example.org' ];
		$this->assertSame( 'rate_limited', $this->submit()['data']['errors'][0]['code'] );
		$this->assertSame( 1, $this->overrides );
	}

	public function test_same_email_is_throttled_across_network_addresses() {
		add_filter( 'popup_maker/newsletter/email_rate_limit', [ $this, 'limit' ] );
		wp_set_current_user( 0 );
		$_POST = [
			'values' => [
				'email'    => 'Test@example.org',
				'provider' => 'none',
			],
		];
		$this->assertSame( 'test_stop', $this->submit()['data']['errors'][0]['code'] );
		$_SERVER['REMOTE_ADDR'] = '192.0.2.24';
		$_POST['values']        = [
			'Email'    => 'test@example.org',
			'provider' => 'none',
		];
		$this->assertSame( 'rate_limited', $this->submit()['data']['errors'][0]['code'] );
		$this->assertSame( 1, $this->overrides );
	}

	public function test_existing_and_new_addresses_receive_the_same_response() {
		remove_filter( 'pum_sub_form_validation', [ $this, 'stop_before_provider' ], 999 );
		remove_action( 'pum_sub_form_success', [ 'PUM_Newsletters', 'record_submission' ], 0 );
		remove_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'limit' ] );
		add_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'no_limit' ] );
		add_filter( 'popup_maker/newsletter/email_rate_limit', [ $this, 'no_limit' ] );
		add_action( 'pum_sub_form_submission', [ $this, 'simulate_provider' ], 10, 3 );
		wp_set_current_user( 0 );
		$_POST = [
			'values' => [
				'email'    => 'test@example.org',
				'provider' => 'none',
			],
		];
		try {
			$new                     = $this->submit();
			$this->simulate_existing = true;
			$existing                = $this->submit();
			$this->assertTrue( $new['success'] );
			$this->assertSame( $new, $existing );
			$this->assertArrayNotHasKey( 'already_subscribed', $existing['data'] );
		} finally {
			remove_action( 'pum_sub_form_submission', [ $this, 'simulate_provider' ], 10 );
			remove_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'no_limit' ] );
			remove_filter( 'popup_maker/newsletter/email_rate_limit', [ $this, 'no_limit' ] );
			add_filter( 'popup_maker/newsletter/rate_limit', [ $this, 'limit' ] );
			add_action( 'pum_sub_form_success', [ 'PUM_Newsletters', 'record_submission' ], 0 );
			add_filter( 'pum_sub_form_validation', [ $this, 'stop_before_provider' ], 999 );
		}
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
