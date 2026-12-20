<?php
/**
 * Post repository lookup tests.
 *
 * @package Popup_Maker
 */

/**
 * Verify PUM_Abstract_Repository_Posts::get_item_by().
 */
class PUM_Repository_Posts_Test extends WP_UnitTestCase {

	/**
	 * Popup repository under test.
	 *
	 * @var PUM_Repository_Popups
	 */
	private $popups;

	/**
	 * Create the repository.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->popups = new PUM_Repository_Popups();
	}

	/**
	 * A popup is found by its slug.
	 */
	public function test_get_item_by_finds_popup_by_post_name() {
		$popup_id = self::factory()->post->create(
			[
				'post_type'  => 'popup',
				'post_title' => 'Repository Lookup Popup',
			]
		);
		$slug = get_post_field( 'post_name', $popup_id );

		$popup = $this->popups->get_item_by( 'post_name', $slug );

		$this->assertSame( $popup_id, (int) $popup->ID );
	}

	/**
	 * A post of another type with the same slug does not hide the popup.
	 */
	public function test_get_item_by_ignores_other_post_types() {
		self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_name' => 'shared-lookup-slug',
			]
		);
		// Popup slugs follow the title, so the title gives the popup the page's slug.
		$popup_id = self::factory()->post->create(
			[
				'post_type'  => 'popup',
				'post_title' => 'Shared Lookup Slug',
			]
		);

		$this->assertSame( 'shared-lookup-slug', get_post_field( 'post_name', $popup_id ) );

		$popup = $this->popups->get_item_by( 'post_name', 'shared-lookup-slug' );

		$this->assertSame( $popup_id, (int) $popup->ID );
	}

	/**
	 * A value equal to the field name does not match an arbitrary row.
	 */
	public function test_get_item_by_does_not_compare_field_name_as_value() {
		self::factory()->post->create( [ 'post_type' => 'popup' ] );

		$this->expectException( InvalidArgumentException::class );

		$this->popups->get_item_by( 'post_name', 'post_name' );
	}

	/**
	 * A field that is not a posts table column is refused.
	 */
	public function test_get_item_by_refuses_unknown_field() {
		self::factory()->post->create(
			[
				'post_type'  => 'popup',
				'post_title' => 'Unknown Field Popup',
			]
		);

		$this->expectException( InvalidArgumentException::class );

		$this->popups->get_item_by( 'not_a_column', 'unknown-field-popup' );
	}
}
