<?php
/**
 * Site class
 *
 * @package   PopupMaker
 * @copyright Copyright (c) 2024, Code Atlantic LLC
 */

/**
 * Class PUM_Site
 */
class PUM_Site {

	/**
	 * Initializes frontend assets, popups, analytics and core content filters.
	 *
	 * @return void
	 */
	public static function init() {
		PUM_Site_Assets::init();
		PUM_Site_Popups::init();
		PUM_Analytics::init();

		self::add_core_content_filters();

		add_action( 'pum_styles', [ __CLASS__, 'overlay_zindex_css' ] );

		add_action( 'init', [ __CLASS__, 'actions' ] );
	}

	/**
	 * Default z-index applied to the popup overlay and container.
	 *
	 * Kept intentionally high so popups sit above most themes/plugins. The
	 * downside is that it also covers the logged-in admin bar; the
	 * `popup_maker/overlay_zindex` filter lets sites lower it (e.g. below the
	 * admin bar's 99999) when that trade-off is preferred. See issue #838.
	 */
	const DEFAULT_OVERLAY_ZINDEX = 1999999999;

	/**
	 * Print a z-index override for the popup overlay/container when the
	 * `popup_maker/overlay_zindex` filter changes it from the default.
	 *
	 * Hooked on `pum_styles`, which runs in both the cached and inline CSS
	 * paths, and after the core popup styles so this override wins. Nothing is
	 * printed at the default value, so existing sites are unaffected.
	 *
	 * @return void
	 */
	public static function overlay_zindex_css() {
		$zindex = (int) apply_filters( 'popup_maker/overlay_zindex', self::DEFAULT_OVERLAY_ZINDEX );

		// Only emit an override when a site actually changes the value.
		if ( self::DEFAULT_OVERLAY_ZINDEX === $zindex ) {
			return;
		}

		echo '.pum-overlay,.pum-container{z-index:' . esc_attr( $zindex ) . ';}';
	}

	/**
	 * Hook core filters into `pum_popup_content`.
	 */
	public static function add_core_content_filters() {
		global $wp_version;

		/**
		 * Copied from wp-includes/class-wp-embed.php:32:40
		 *
		 * @note Hack to get the [embed] shortcode to run before wpautop().
		 *
		 * @since 1.4 hooks & filters
		 */
		add_filter( 'pum_popup_content', [ $GLOBALS['wp_embed'], 'run_shortcode' ], 8 );
		add_filter( 'pum_popup_content', [ $GLOBALS['wp_embed'], 'autoembed' ], 8 );

		/**
		 * Copied & from wp-includes/default-filters.php:141:144.
		 *
		 * Format WordPress.
		 *
		 * @since 1.10.0
		 * @sinceWP 5.4
		 */
		foreach ( [ 'pum_popup_content', 'pum_popup_title' ] as $filter ) {
			add_filter( $filter, 'capital_P_dangit', 11 );
		}

		/**
		 * Copied & from wp-includes/default-filters.php:172:178.
		 *
		 * @since 1.10.0
		 * @sinceWP 5.4
		 */
		if ( version_compare( $wp_version, '5.0.0', '>=' ) ) {
			add_filter( 'pum_popup_content', [ __CLASS__, 'do_blocks' ], 9 );
		}
		add_filter( 'pum_popup_content', 'wptexturize' );
		add_filter( 'pum_popup_content', 'convert_smilies', 20 );
		add_filter( 'pum_popup_content', 'wpautop' );
		add_filter( 'pum_popup_content', 'shortcode_unautop' );
		add_filter( 'pum_popup_content', 'prepend_attachment' );
		if ( version_compare( $wp_version, '5.5', '>=' ) ) {
			add_filter( 'pum_popup_content', 'wp_filter_content_tags' );
		} else {
			add_filter( 'pum_popup_content', 'wp_make_content_images_responsive' );
		}

		/**
		 * Copied & from wp-includes/default-filters.php:172:178.
		 *
		 * @note Shortcodes must run AFTER wpautop().
		 *
		 * @since 1.10.0
		 * @sinceWP 5.4
		 */
		add_filter( 'pum_popup_content', [ __CLASS__, 'process_popup_shortcodes' ], 11 );
	}

	/**
	 * Expand shortcodes only when the builder left the content for us to render.
	 *
	 * @param string $content Popup content.
	 * @return string
	 */
	public static function process_popup_shortcodes( $content ) {
		$depth = count( $GLOBALS['wp_current_filter'] );
		if ( isset( self::$builder_output[ $depth ] ) ) {
			unset( self::$builder_output[ $depth ] );
			return $content;
		}

		return pum_get_option( 'disable_shortcode_compatibility_mode' )
			? do_shortcode( $content )
			: PUM_Helpers::do_shortcode( $content );
	}

	/**
	 * Finished documents by filter depth, so nested popups stay independent.
	 *
	 * @var array<int,bool>
	 */
	private static $builder_output = [];

	/**
	 * Track only the current rendering pass, never the popup ID across calls.
	 *
	 * @param bool $rendered Whether a builder supplied finished HTML.
	 * @return void
	 */
	public static function set_builder_output( $rendered ) {
		if ( 'pum_popup_content' !== current_filter() ) {
			return;
		}

		$depth = count( $GLOBALS['wp_current_filter'] );
		if ( $rendered ) {
			self::$builder_output[ $depth ] = true;
		} else {
			unset( self::$builder_output[ $depth ] );
		}
	}

	/**
	 * Parses dynamic blocks out of `post_content` and re-renders them.
	 *
	 * @since 1.10.0
	 * @sinceWP 5.0.0
	 *
	 * @param string $content Post content.
	 * @return string Updated post content.
	 */
	public static function do_blocks( $content ) {
		$blocks = parse_blocks( $content );
		$output = '';

		foreach ( $blocks as $block ) {
			$output .= render_block( $block );
		}

		// If there are blocks in this content, we shouldn't run wpautop() on it later.
		$priority = has_filter( 'pum_popup_content', 'wpautop' );
		if ( false !== $priority && doing_filter( 'pum_popup_content' ) && function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			remove_filter( 'pum_popup_content', 'wpautop', $priority );
			add_filter( 'pum_popup_content', [ __CLASS__, 'restore_wpautop_hook' ], $priority + 1 );
		}

		return $output;
	}

	/**
	 * If do_blocks() needs to remove wpautop() from the `pum_popup_content` filter, this re-adds it afterwards,
	 * for subsequent `pum_popup_content` usage.
	 *
	 * @access private
	 *
	 * @since 1.10.0
	 * @sinceWP 5.0.0
	 *
	 * @param string $content The post content running through this filter.
	 * @return string The unmodified content.
	 */
	public static function restore_wpautop_hook( $content ) {
		$current_priority = has_filter( 'pum_popup_content', [ __CLASS__, 'restore_wpautop_hook' ] );

		add_filter( 'pum_popup_content', 'wpautop', $current_priority - 1 );
		remove_filter( 'pum_popup_content', [ __CLASS__, 'restore_wpautop_hook' ], $current_priority );

		return $content;
	}

	/**
	 * Hooks Popup Maker actions, when present in the $_GET superglobal. Every popmake_action
	 * present in $_GET is called using WordPress's do_action function. These
	 * functions are called on init.
	 */
	public static function actions() {
		// Ignored because this is validated against an explicit whitelist of actions.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_REQUEST['pum_action'] ) ? (string) sanitize_key( wp_unslash( $_REQUEST['pum_action'] ) ) : '';

		if ( empty( $action ) ) {
			return;
		}

		// Ignored because this data is sanitized before usage further down.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$request = ! empty( $_REQUEST ) ? wp_unslash( $_REQUEST ) : '';

		$valid_actions = apply_filters(
			'pum_valid_request_actions',
			[
				'save_enabled_betas',
				'download_batch_export',
				'empty_error_log',
			]
		);

		if ( ! in_array( $action, $valid_actions, true ) || ! has_action( 'pum_' . $action ) ) {
			return;
		}

		do_action( 'pum_' . $action, $request );
	}
}
