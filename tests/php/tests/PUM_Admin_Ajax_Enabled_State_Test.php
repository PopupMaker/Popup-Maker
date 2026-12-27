<?php
/**
 * Regression tests for the popup enabled-state endpoint.
 *
 * @package Popup_Maker
 */

/**
 * Verify enabled-state changes and repeat requests.
 *
 * @group ajax
 */
class PUM_Admin_Ajax_Enabled_State_Test extends WP_Ajax_UnitTestCase {

	/**
	 * Test strict request validation and legacy popup state.
	 *
	 * @dataProvider enabled_state_cases
	 * @param string|null $previous Previously saved state.
	 * @param mixed       $requested Requested state, or null to omit it.
	 * @param bool        $success Expected response.
	 * @param string      $stored Expected final stored state.
	 * @param string      $failure Optional failure to simulate.
	 */
	public function test_enabled_state( $previous, $requested, $success, $stored, $failure = '' ) {
		$this->_setRole( 'administrator' );
		$popup_id = self::factory()->post->create( [ 'post_type' => 'popup' ] );
		$popup    = pum_get_popup( $popup_id );

		if ( null === $previous ) {
			$popup->delete_meta( 'enabled' );
		} else {
			$popup->update_meta( 'enabled', $previous );
		}

		if ( 'permission' === $failure ) {
			$this->_setRole( 'subscriber' );
		}

		if ( 'update' === $failure ) {
			add_filter( 'update_post_metadata', '__return_false' );
		}

		add_action( 'wp_ajax_pum_save_enabled_state', [ 'PUM_Admin_Ajax', 'save_popup_enabled_state' ] );
		$_POST = [
			'nonce'   => 'nonce' === $failure ? 'invalid' : wp_create_nonce( 'pum_save_enabled_state' ),
			'popupID' => $popup_id,
		];

		if ( null !== $requested ) {
			$_POST['enabled'] = $requested;
		}

		try {
			$this->_handleAjax( 'pum_save_enabled_state' );
			$this->fail( 'The AJAX endpoint did not terminate the request.' );
		} catch ( WPAjaxDieContinueException $exception ) {
			$response = json_decode( $this->_last_response, true );
		} finally {
			remove_filter( 'update_post_metadata', '__return_false' );
			remove_action( 'wp_ajax_pum_save_enabled_state', [ 'PUM_Admin_Ajax', 'save_popup_enabled_state' ] );
		}

		$this->assertSame( $success, $response['success'] );
		$this->assertSame( $stored, $popup->get_meta( 'enabled' ) );
	}

	/**
	 * Request cases for existing and missing meta.
	 *
	 * @return array
	 */
	public static function enabled_state_cases() {
		return [
			'missing enabled'   => [ '1', null, false, '1' ],
			'invalid text'      => [ '1', 'true', false, '1' ],
			'invalid array'     => [ '1', [ '0' ], false, '1' ],
			'invalid number'    => [ '1', '2', false, '1' ],
			'disable'           => [ '1', '0', true, '0' ],
			'enable'            => [ '0', '1', true, '1' ],
			'already disabled'  => [ '0', '0', true, '0' ],
			'already enabled'   => [ '1', '1', true, '1' ],
			'disable legacy'    => [ null, '0', true, '0' ],
			'initialize legacy' => [ null, '1', true, '1' ],
			'invalid nonce'     => [ '1', '0', false, '1', 'nonce' ],
			'permission denied' => [ '1', '0', false, '1', 'permission' ],
			'failed update'     => [ '1', '0', false, '1', 'update' ],
		];
	}
}
