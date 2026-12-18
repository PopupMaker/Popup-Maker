<?php
/**
 * Tests for popup settings sanitization on the REST path.
 *
 * @package Popup_Maker
 */

/**
 * Keep REST popup settings consistent with the classic editor save.
 */
class REST_PopupSettingsSanitize_Test extends WP_UnitTestCase {

	/**
	 * Controller under test.
	 *
	 * @var \PopupMaker\Controllers\RestAPI
	 */
	private $controller;

	/**
	 * Build the controller.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->controller = new \PopupMaker\Controllers\RestAPI( \PopupMaker\plugin() );
	}

	/**
	 * Known plain-string fields are sanitized like the classic editor.
	 */
	public function test_known_string_fields_are_sanitized() {
		$result = $this->controller->sanitize_popup_settings(
			[ 'size' => "  <script>alert(1)</script>large \n" ],
			1
		);

		$this->assertSame( 'large', $result['size'] );
	}

	/**
	 * The Custom Sound URL keeps percent-encoded octets.
	 */
	public function test_custom_sound_url_keeps_percent_encoding() {
		$result = $this->controller->sanitize_popup_settings(
			[ 'custom_sound' => '  https://example.com/a%20b.mp3 ' ],
			1
		);

		$this->assertSame( 'https://example.com/a%20b.mp3', $result['custom_sound'] );
	}

	/**
	 * The Custom Sound URL rejects markup and unsafe schemes.
	 */
	public function test_custom_sound_url_rejects_unsafe_values() {
		$result = $this->controller->sanitize_popup_settings(
			[ 'custom_sound' => '<script>alert(1)</script>https://example.com/a.mp3' ],
			1
		);
		$this->assertSame( '', $result['custom_sound'] );

		$result = $this->controller->sanitize_popup_settings( [ 'custom_sound' => 'javascript:alert(1)' ], 1 );
		$this->assertSame( '', $result['custom_sound'] );
	}

	/**
	 * Unknown keys and structured values are not modified.
	 */
	public function test_unknown_keys_and_arrays_are_preserved() {
		$input = [
			'my_extension_key' => '<b>kept</b>',
			'triggers'         => [ [ 'type' => 'click_open', 'settings' => [ 'extra_selectors' => '.a, .b' ] ] ],
			'zindex'           => 1999999999,
		];

		$this->assertSame( $input, $this->controller->sanitize_popup_settings( $input, 1 ) );
	}

	/**
	 * Non-array input is returned untouched.
	 */
	public function test_non_array_input_is_returned_unchanged() {
		$this->assertSame( 'x', $this->controller->sanitize_popup_settings( 'x', 1 ) );
	}
}
