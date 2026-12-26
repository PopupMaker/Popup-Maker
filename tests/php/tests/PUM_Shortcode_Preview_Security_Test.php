<?php
/**
 * Security tests for shortcode previews.
 *
 * @package PopupMaker
 */

/** @group ajax */
class PUM_Shortcode_Preview_Security_Test extends WP_Ajax_UnitTestCase {
	private $calls = 0;

	public function set_up() {
		parent::set_up();
		$this->_setRole( 'contributor' );
		add_action( 'wp_ajax_pum_do_shortcode', [ 'PUM_Admin_Shortcode_UI', 'do_shortcode' ] );
		add_shortcode( 'pum_test_side_effect', [ $this, 'side_effect' ] );
	}

	public function tear_down() {
		remove_action( 'wp_ajax_pum_do_shortcode', [ 'PUM_Admin_Shortcode_UI', 'do_shortcode' ] );
		remove_shortcode( 'pum_test_side_effect' );
		parent::tear_down();
	}

	public function side_effect() {
		++$this->calls;
		return 'unexpected';
	}

	public function test_rejects_mismatched_shortcode_before_execution() {
		$response = $this->preview( '[pum_test_side_effect]' );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 0, $this->calls );
	}

	public function test_valid_preview_cannot_execute_nested_shortcode() {
		$response = $this->preview( '[popup_close][pum_test_side_effect][/popup_close]' );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 0, $this->calls );
		$this->assertStringContainsString( '[pum_test_side_effect]', $response['data'] );
	}

	public function test_trusted_editor_can_preview_nested_shortcodes() {
		$this->_setRole( 'administrator' );
		$response = $this->preview( '[popup_close][pum_test_side_effect][/popup_close]' );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 1, $this->calls );
		$this->assertStringContainsString( 'unexpected', $response['data'] );
	}

	public function test_valid_preview_still_renders() {
		$response = $this->preview( '[popup_close]Close[/popup_close]' );
		$this->assertTrue( $response['success'] );
		$this->assertStringContainsString( 'Close', $response['data'] );
	}

	private function preview( $shortcode ) {
		$post_id = self::factory()->post->create( [
			'post_author' => get_current_user_id(),
			'post_status' => 'draft',
		] );
		$_POST   = [
			'nonce'     => wp_create_nonce( 'pum-shortcode-ui-nonce' ),
			'tag'       => 'popup_close',
			'shortcode' => $shortcode,
			'post_id'   => $post_id,
		];
		try {
			$this->_handleAjax( 'pum_do_shortcode' );
			$this->fail( 'Preview did not terminate.' );
		} catch ( WPAjaxDieContinueException $exception ) {
			return json_decode( $this->_last_response, true );
		}
	}
}
