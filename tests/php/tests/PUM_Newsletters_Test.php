<?php
/**
 * Newsletter submission tests.
 *
 * @package Popup_Maker
 */

/**
 * Verify newsletter submission sanitization.
 */
class PUM_Newsletters_Test extends WP_UnitTestCase {

	/**
	 * Subscriber fixture IDs.
	 *
	 * @var int[]
	 */
	private $subscriber_ids = [];

	/**
	 * Remove subscriber fixtures from the custom table.
	 */
	public function tearDown(): void {
		foreach ( $this->subscriber_ids as $subscriber_id ) {
			PUM_DB_Subscribers::instance()->delete( $subscriber_id );
		}

		parent::tearDown();
	}

	/**
	 * Mixed-case subscriber keys must be normalized before sanitization.
	 */
	public function test_sanitization_normalizes_mixed_case_subscriber_keys() {
		$payload = '<div class="contextual-help-tabs"><a href="&lt;img src=x onerror=alert(document.domain)&gt;">marker</a></div>';
		$values  = PUM_Newsletters::sanitization(
			[
				'Email' => 'subscriber@example.com',
				'Name'  => $payload,
			]
		);

		$this->assertArrayNotHasKey( 'Email', $values );
		$this->assertArrayNotHasKey( 'Name', $values );
		$this->assertSame( 'subscriber@example.com', $values['email'] );
		$this->assertSame( 'marker', $values['name'] );
		$this->assertStringNotContainsString( '<', $values['name'] );
		$this->assertStringNotContainsString( 'onerror', $values['name'] );
	}

	/**
	 * Canonical keys win when a mixed-case duplicate is submitted.
	 */
	public function test_sanitization_prefers_canonical_subscriber_keys() {
		$values = PUM_Newsletters::sanitization(
			[
				'email' => 'canonical@example.com',
				'Email' => 'duplicate@example.com',
				'name'  => 'Canonical Name',
				'Name'  => '<b>Duplicate Name</b>',
			]
		);

		$this->assertSame( 'canonical@example.com', $values['email'] );
		$this->assertSame( 'Canonical Name', $values['name'] );
	}

	/**
	 * Provider-specific field names retain their original case.
	 */
	public function test_sanitization_preserves_custom_field_key_case() {
		$values = PUM_Newsletters::sanitization(
			[
				'email'       => 'subscriber@example.com',
				'CustomField' => 'provider-value',
			]
		);

		$this->assertSame( 'provider-value', $values['CustomField'] );
	}

	/**
	 * The persistence boundary ignores mixed-case keys and sanitizes canonical values.
	 */
	public function test_record_submission_enforces_canonical_sanitized_values() {
		$email   = 'persistence-boundary@example.com';
		$payload = '<div class="contextual-help-tabs"><a href="&lt;img src=x onerror=alert(document.domain)&gt;">payload</a></div>';
		$db      = PUM_DB_Subscribers::instance();

		$db->create_table();

		PUM_Newsletters::record_submission(
			[
				'email'   => $email,
				'name'    => '<strong>Canonical Name</strong>',
				'Name'    => $payload,
				'Fname'   => $payload,
				'user_id' => 999,
			]
		);

		$rows = $db->query( [ 'where' => [ 'email' => $email ] ], 'ARRAY_A' );

		$this->assertCount( 1, $rows );
		$this->subscriber_ids[] = (int) $rows[0]['ID'];
		$this->assertSame( 'Canonical Name', $rows[0]['name'] );
		$this->assertSame( '', $rows[0]['fname'] );
		$this->assertSame( '0', $rows[0]['user_id'] );
		$this->assertStringNotContainsString( 'onerror', $rows[0]['name'] );
	}

	/**
	 * Builds the consent_args value the way the subscribe form renders it.
	 *
	 * The AJAX handler unslashes the request first, so sanitization() receives
	 * exactly the JSON from the form's hidden consent_args field.
	 *
	 * @param string $text     Consent label.
	 * @param bool   $required Whether consent is required.
	 *
	 * @return string
	 */
	private function consent_args_json( $text, $required = false ) {
		return PUM_Utils_Array::safe_json_encode(
			[
				'enabled'  => 'yes',
				'required' => $required,
				'text'     => $text,
			]
		);
	}

	/**
	 * Consent labels that the form renders, including quotes, backslashes and links.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function consent_label_provider() {
		return [
			'plain label'    => [ 'I agree to the Privacy Policy' ],
			'double quote'   => [ 'I agree to the "Privacy Policy"' ],
			'backslash'      => [ 'I agree to the terms \\ conditions' ],
			'link with href' => [ 'I agree to the <a href="https://example.com/privacy/">privacy policy</a>' ],
		];
	}

	/**
	 * A "no" answer to optional consent is anonymized whatever the label says.
	 *
	 * @dataProvider consent_label_provider
	 *
	 * @param string $label Consent label.
	 */
	public function test_sanitization_anonymizes_declined_optional_consent( $label ) {
		$values = PUM_Newsletters::sanitization(
			[
				'email'        => 'declined@example.com',
				'name'         => 'Declined Visitor',
				'consent'      => 'no',
				'consent_args' => $this->consent_args_json( $label ),
			]
		);

		$this->assertSame( 'yes', $values['consent_args']['enabled'] );
		$this->assertSame( $label, $values['consent_args']['text'] );
		$this->assertSame( '', $values['name'] );
		$this->assertNotSame( 'declined@example.com', $values['email'] );
	}

	/**
	 * A "no" answer to required consent is refused whatever the label says.
	 *
	 * @dataProvider consent_label_provider
	 *
	 * @param string $label Consent label.
	 */
	public function test_validation_refuses_declined_required_consent( $label ) {
		$values = PUM_Newsletters::sanitization(
			[
				'email'        => 'required@example.com',
				'consent'      => 'no',
				'consent_args' => $this->consent_args_json( $label, true ),
			]
		);

		$errors = PUM_Newsletters::validation( new WP_Error(), $values );

		$this->assertContains( 'consent_required', $errors->get_error_codes() );
	}

	/**
	 * A "yes" answer keeps the subscriber's details.
	 */
	public function test_sanitization_keeps_details_when_consent_given() {
		$values = PUM_Newsletters::sanitization(
			[
				'email'        => 'agreed@example.com',
				'name'         => 'Agreed Visitor',
				'consent'      => 'yes',
				'consent_args' => $this->consent_args_json( 'I agree to the "Privacy Policy"', true ),
			]
		);

		$errors = PUM_Newsletters::validation( new WP_Error(), $values );

		$this->assertSame( 'agreed@example.com', $values['email'] );
		$this->assertSame( 'Agreed Visitor', $values['name'] );
		$this->assertNotContains( 'consent_required', $errors->get_error_codes() );
	}

	/**
	 * A consent_args string that still carries request slashes keeps decoding.
	 */
	public function test_sanitization_decodes_slashed_consent_args() {
		$values = PUM_Newsletters::sanitization(
			[
				'email'        => 'slashed@example.com',
				'name'         => 'Slashed Visitor',
				'consent'      => 'no',
				'consent_args' => wp_slash( $this->consent_args_json( 'I agree to the "Privacy Policy"' ) ),
			]
		);

		$this->assertSame( 'yes', $values['consent_args']['enabled'] );
		$this->assertSame( 'I agree to the "Privacy Policy"', $values['consent_args']['text'] );
		$this->assertSame( '', $values['name'] );
	}

	/**
	 * A consent_args string with an invalid JSON escape still decodes after unslashing.
	 */
	public function test_sanitization_decodes_consent_args_with_invalid_escape() {
		$values = PUM_Newsletters::sanitization(
			[
				'email'        => 'invalid-escape@example.com',
				'consent'      => 'no',
				'consent_args' => '{"enabled":"yes","required":true,"text":"I agree \p"}',
			]
		);

		$errors = PUM_Newsletters::validation( new WP_Error(), $values );

		$this->assertSame( 'yes', $values['consent_args']['enabled'] );
		$this->assertContains( 'consent_required', $errors->get_error_codes() );
	}

	/**
	 * Missing, empty or invalid consent_args values.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function empty_consent_args_provider() {
		return [
			'missing'      => [ null ],
			'empty string' => [ '' ],
			'json null'    => [ 'null' ],
			'not json'     => [ 'not json' ],
		];
	}

	/**
	 * Missing, empty or invalid consent_args fall back to consent disabled.
	 *
	 * @dataProvider empty_consent_args_provider
	 *
	 * @param mixed $consent_args Submitted consent_args.
	 */
	public function test_sanitization_defaults_without_consent_args( $consent_args ) {
		$submitted = [
			'email'   => 'no-consent-args@example.com',
			'name'    => 'No Args',
			'consent' => 'no',
		];

		if ( null !== $consent_args ) {
			$submitted['consent_args'] = $consent_args;
		}

		$values = PUM_Newsletters::sanitization( $submitted );

		$this->assertSame( 'no', $values['consent_args']['enabled'] );
		$this->assertSame( 'no-consent-args@example.com', $values['email'] );
	}

	/**
	 * The fallback consent-required message is about consent, not the email address.
	 */
	public function test_default_consent_required_message() {
		pum_delete_option( 'default_consent_required_message' );

		$this->assertSame( 'You must agree to continue.', pum_get_newsletter_default_messages( 'consent_required' ) );
	}
}
