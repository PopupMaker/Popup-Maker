<?php
/**
 * Object search visibility regression tests.
 *
 * @package Popup_Maker
 */

/**
 * Protect search results, includes, totals and per-user caches.
 */
class Object_Search_Visibility_Test extends WP_UnitTestCase {

	/**
	 * Unpublished records belonging to other authors stay out of pages and totals.
	 */
	public function test_visibility_and_cache_are_scoped_to_the_requesting_user() {
		$admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$author = self::factory()->user->create( [ 'role' => 'contributor' ] );
		$ids    = [];
		foreach ( [ 'publish', 'private', 'draft', 'pending', 'future' ] as $status ) {
			$ids[] = self::factory()->post->create( [
				'post_author' => $admin,
				'post_status' => $status,
				'post_date'   => 'future' === $status ? '2030-01-01 00:00:00' : '2020-01-01 00:00:00',
			] );
		}
		$own  = self::factory()->post->create( [
			'post_author' => $author,
			'post_status' => 'draft',
		] );
		$args = [
			'post__in'       => array_merge( $ids, [ $own ] ),
			'posts_per_page' => -1,
		];

		wp_set_current_user( $admin );
		$admin_results = PUM_Helpers::object_search_post_type_query( 'post', $args, true );
		$this->assertCount( 6, $admin_results['items'] );

		wp_set_current_user( $author );
		$results = PUM_Helpers::object_search_post_type_query( 'post', $args, true );
		$this->assertSame( 2, (int) $results['total_count'] );
		$this->assertEqualsCanonicalizing( [ $ids[0], $own ], array_keys( $results['items'] ) );

		$args['posts_per_page'] = 1;
		$results                = PUM_Helpers::object_search_post_type_query( 'post', $args, true );
		$this->assertCount( 1, $results['items'] );
		$this->assertSame( 2, (int) $results['total_count'] );
	}

	/**
	 * Registered workflow statuses remain available without leaking protected records.
	 */
	public function test_custom_statuses_and_capability_changes() {
		register_post_status( 'pum_workflow', [
			'public'   => false,
			'internal' => false,
		] );
		register_post_status( 'pum_public', [
			'public'   => true,
			'internal' => false,
		] );
		$owner = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$user  = self::factory()->user->create( [ 'role' => 'contributor' ] );
		$ids   = [];
		foreach ( [ 'private', 'pum_workflow', 'pum_public' ] as $status ) {
			$ids[] = self::factory()->post->create( [
				'post_author' => $owner,
				'post_status' => $status,
			] );
		}
		$args = [
			'post__in'       => $ids,
			'posts_per_page' => -1,
		];
		try {
			wp_set_current_user( $owner );
			$this->assertCount( 3, PUM_Helpers::object_search_post_type_query( 'post', $args ) );
			wp_set_current_user( $user );
			$this->assertSame( [ $ids[2] ], array_keys( PUM_Helpers::object_search_post_type_query( 'post', $args ) ) );
			wp_get_current_user()->add_cap( 'read_private_posts' );
			$this->assertCount( 2, PUM_Helpers::object_search_post_type_query( 'post', $args ) );
			wp_get_current_user()->remove_cap( 'read_private_posts' );
			$this->assertSame( [ $ids[2] ], array_keys( PUM_Helpers::object_search_post_type_query( 'post', $args ) ) );
		} finally {
			unset( $GLOBALS['wp_post_statuses']['pum_workflow'], $GLOBALS['wp_post_statuses']['pum_public'] );
		}
	}

	/**
	 * Single-key validation rejects list and wildcard keys, and media needs upload access.
	 */
	public function test_denied_types_and_media_return_no_records() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );
		foreach ( [ 'popup', 'page', 'attachment', 'any', 'post,page', 'missing_type' ] as $type ) {
			$this->assertSame( [
				'items'       => [],
				'total_count' => 0,
			], PUM_Helpers::object_search_post_type_query( $type, [], true ) );
		}
	}
}
