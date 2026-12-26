<?php
/**
 * Security tests for the legacy upgrade request.
 *
 * @package PopupMaker
 */

/** @group ajax */
class PUM_Legacy_Upgrade_Security_Test extends WP_Ajax_UnitTestCase {
	public function set_up() {
		parent::set_up();
		require_once dirname( __DIR__, 3 ) . '/includes/admin/class-pum-admin-upgrades.php';
		delete_option( 'pum_doing_upgrade' );
		add_filter( 'wp_doing_ajax', '__return_true' );
	}

	public function tear_down() {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		parent::tear_down();
	}

	public function test_upgrade_state_requires_capability_and_nonce() {
		$upgrades = new PUM_Admin_Upgrades();
		$this->_setRole( 'subscriber' );
		$_REQUEST = [
			'action' => 'pum_trigger_upgrades',
			'step'   => 9,
			'nonce'  => wp_create_nonce( 'pum_trigger_upgrades' ),
		];
		$upgrades->process_upgrade_args();
		$this->assertFalse( get_option( 'pum_doing_upgrade' ) );

		$this->_setRole( 'administrator' );
		$_REQUEST['nonce'] = 'invalid';
		$upgrades->process_upgrade_args();
		$this->assertFalse( get_option( 'pum_doing_upgrade' ) );

		$_REQUEST['nonce']  = wp_create_nonce( 'pum_trigger_upgrades' );
		$_REQUEST['number'] = 0;
		$upgrades->process_upgrade_args();
		$state = get_option( 'pum_doing_upgrade' );
		$this->assertSame( 9, $state['step'] );
		$this->assertSame( 1, $state['number'] );
	}

	public function test_admin_page_resumes_saved_state_and_ignores_query_arguments() {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->_setRole( 'administrator' );
		update_option( 'pum_doing_upgrade', [
			'pum-upgrade' => '6',
			'step'        => 3,
			'number'      => 20,
		] );
		$_GET     = [ 'page' => 'pum-upgrades' ];
		$_REQUEST = [
			'page' => 'pum-upgrades',
			'step' => 999,
		];
		$upgrades = new PUM_Admin_Upgrades();
		$upgrades->process_upgrade_args();
		$this->assertSame( 3, $upgrades->get_arg( 'step' ) );
		$this->assertSame( 20, $upgrades->get_arg( 'number' ) );
		$this->assertSame( 3, get_option( 'pum_doing_upgrade' )['step'] );
	}

	public function test_upgrade_endpoint_rejects_invalid_nonce() {
		$this->_setRole( 'administrator' );
		$upgrades = new PUM_Admin_Upgrades();
		add_action( 'wp_ajax_pum_trigger_upgrades', [ $upgrades, 'trigger_upgrades' ] );
		$_POST = [ 'nonce' => 'invalid' ];
		try {
			$this->_handleAjax( 'pum_trigger_upgrades' );
			$this->fail( 'Upgrade request did not terminate.' );
		} catch ( WPAjaxDieStopException $exception ) {
			$this->assertSame( '-1', $exception->getMessage() );
		} finally {
			remove_action( 'wp_ajax_pum_trigger_upgrades', [ $upgrades, 'trigger_upgrades' ] );
		}
	}
}
