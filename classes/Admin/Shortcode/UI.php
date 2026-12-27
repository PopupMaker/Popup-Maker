<?php
/**
 * Admin Shortcode UI Handler
 *
 * @package   PopupMaker
 * @copyright Copyright (c) 2024, Code Atlantic LLC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PUM_Admin_Shortcode_UI
 *
 * This class maintains a global set of all registered PUM shortcodes.
 *
 * @since 1.7.0
 */
class PUM_Admin_Shortcode_UI {

	private static $initialized = false;

	/**
	 * Here for backward compatibility with 3rd party plugins.
	 *
	 * @deprecated 1.7.0
	 */
	public static function instance() {
		self::init();
	}

	/**
	 * Hooks up the shortcode UI once per request.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! self::$initialized ) {
			add_action( 'admin_init', [ __CLASS__, 'init_editor' ], 20 );
			self::$initialized = true;
		}
	}

	/**
	 * Initialize the editor button when needed.
	 */
	public static function init_editor() {
		/*
		 * Check if the logged in WordPress User can edit Posts or Pages.
		 */
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
			return;
		}

		/*
		 * Check if the logged in WordPress User has the Visual Editor enabled.
		 */
		if ( get_user_option( 'rich_editing' ) !== 'true' ) {
			return;
		}

		/*
		 * Check if the shortcode ui disabled.
		 */
		if ( apply_filters( 'pum_disable_shortcode_ui', false ) || pum_get_option( 'disable_shortcode_ui' ) ) {
			return;
		}

		// Add shortcode ui button & js.
		add_filter( 'mce_buttons', [ __CLASS__, 'mce_buttons' ] );
		add_filter( 'mce_external_plugins', [ __CLASS__, 'mce_external_plugins' ] );

		// Load plugin editor styles without registering remote theme styles.
		add_filter( 'mce_css', [ __CLASS__, 'mce_css' ] );
		add_filter( 'block_editor_settings_all', [ __CLASS__, 'block_editor_settings' ], 10, 2 );

		// Process live previews.
		add_action( 'wp_ajax_pum_do_shortcode', [ __CLASS__, 'do_shortcode' ] );
		// add_action( 'wp_ajax_pum_do_shortcode', array( __CLASS__, 'wp_ajax_pum_do_shortcode' ) );
	}

	/**
	 * Adds our tinymce button
	 *
	 * @param  array $buttons
	 *
	 * @return array
	 */
	public static function mce_buttons( $buttons ) {
		// Enqueue scripts when editor is detected.

		if ( ! did_action( 'admin_enqueue_scripts' ) ) {
			add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_scripts' ], 120 ); // 120 because core styles are registered at 100 for some reason.
		} else {
			self::enqueue_scripts();
		}

		array_push( $buttons, 'pum_shortcodes' );

		return $buttons;
	}

	/**
	 * Enqueues needed assets.
	 */
	public static function enqueue_scripts() {
		wp_enqueue_style( 'pum-admin-shortcode-ui' );
		wp_enqueue_script( 'pum-admin-shortcode-ui' );
		wp_localize_script(
			'pum-admin-shortcode-ui',
			'pum_shortcode_ui_vars',
			apply_filters(
				'pum_shortcode_ui_vars',
				[
					'nonce'      => wp_create_nonce( 'pum-shortcode-ui-nonce' ),
					'I10n'       => [
						'insert'                          => __( 'Insert', 'popup-maker' ),
						'cancel'                          => __( 'Cancel', 'popup-maker' ),
						'shortcode_ui_button_tooltip'     => __( 'Popup Maker Shortcodes', 'popup-maker' ),
						'error_loading_shortcode_preview' => __( 'There was an error in generating the preview', 'popup-maker' ),
					],
					'shortcodes' => self::shortcode_ui_var(),
				]
			)
		);
	}

	/**
	 * Add Popup Maker styles to TinyMCE and Classic blocks.
	 *
	 * @param string $stylesheets Comma-separated stylesheet URLs.
	 * @return string
	 */
	public static function mce_css( $stylesheets = '' ) {
		$stylesheets = is_string( $stylesheets ) ? array_filter( array_map( 'trim', explode( ',', $stylesheets ) ) ) : [];

		foreach ( self::editor_stylesheets() as $stylesheet ) {
			$stylesheets[] = $stylesheet['url'];
		}

		return implode( ',', array_unique( $stylesheets ) );
	}

	/**
	 * Add Popup Maker styles to the block editor from local files.
	 *
	 * WordPress fetches absolute URLs registered through add_editor_style()
	 * over HTTP while rendering the editor. Reading plugin-owned files directly
	 * avoids that request while retaining the same CSS in editor settings.
	 *
	 * @param array $settings Block editor settings.
	 * @param mixed $context Block editor context.
	 * @return array
	 */
	public static function block_editor_settings( $settings, $context = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! is_array( $settings ) ) {
			return $settings;
		}

		if ( ! isset( $settings['styles'] ) || ! is_array( $settings['styles'] ) ) {
			$settings['styles'] = [];
		}

		foreach ( self::editor_stylesheets() as $stylesheet ) {
			if ( ! is_readable( $stylesheet['path'] ) ) {
				continue;
			}

			$css = file_get_contents( $stylesheet['path'] );

			if ( ! is_string( $css ) || '' === $css ) {
				continue;
			}

			$settings['styles'][] = [
				'css'            => $css,
				'__unstableType' => 'theme',
				'isGlobalStyles' => false,
			];
		}

		return $settings;
	}

	/**
	 * Get Popup Maker editor stylesheet paths and URLs.
	 *
	 * @return array<int,array{path:string,url:string}>
	 */
	private static function editor_stylesheets() {
		$suffix = is_rtl() ? '-rtl' : '';

		return [
			[
				'path' => Popup_Maker::$DIR . "dist/assets/site{$suffix}.css",
				'url'  => Popup_Maker::$URL . "dist/assets/site{$suffix}.css",
			],
			[
				'path' => Popup_Maker::$DIR . "dist/assets/admin-editor-styles{$suffix}.css",
				'url'  => Popup_Maker::$URL . "dist/assets/admin-editor-styles{$suffix}.css",
			],
		];
	}

	/**
	 * Generates a json object variable to pass to the Shortcode UI front end.
	 *
	 * @return array
	 */
	public static function shortcode_ui_var() {
		$type = pum_typenow();

		$shortcodes = [];

		foreach ( PUM_Shortcodes::instance()->get_shortcodes() as $tag => $shortcode ) {
			$post_types = apply_filters( 'pum_shortcode_post_types', $shortcode->post_types(), $shortcode );

			/**
			 * @var $shortcode PUM_Shortcode
			 */
			if ( ! in_array( '*', $post_types, true ) && ! in_array( $type, $post_types, true ) ) {
				continue;
			}

			$shortcodes[ $tag ] = [
				'version'        => $shortcode->version,
				'label'          => $shortcode->label(),
				'description'    => $shortcode->description(),
				'tabs'           => $shortcode->_tabs(),
				'sections'       => $shortcode->_subtabs(),
				'fields'         => $shortcode->_fields(),
				'has_content'    => $shortcode->has_content,
				'ajax_rendering' => $shortcode->ajax_rendering,
			];
		}

		return $shortcodes;
	}

	/**
	 * Adds our tinymce plugin js
	 *
	 * @param  array $plugin_array
	 *
	 * @return array
	 */
	public static function mce_external_plugins( $plugin_array ) {
		if ( ! is_array( $plugin_array ) ) {
			$plugin_array = [];
		}

		return array_merge(
			$plugin_array,
			[
				'pum_shortcodes' => add_query_arg( [ 'version' => Popup_Maker::$VER ], PUM_Admin_Assets::$js_url . 'mce-buttons.js' ),
			]
		);
	}

	/**
	 * AJAX handler that renders a shortcode preview for the shortcode UI.
	 *
	 * @return string|void Error message when the user cannot edit the post, otherwise ends the request with a JSON response.
	 */
	public static function do_shortcode() {

		check_ajax_referer( 'pum-shortcode-ui-nonce', 'nonce' );

		$tag       = ! empty( $_REQUEST['tag'] ) ? sanitize_key( $_REQUEST['tag'] ) : false;
		$shortcode = ! empty( $_REQUEST['shortcode'] ) ? stripslashes( sanitize_text_field( wp_unslash( $_REQUEST['shortcode'] ) ) ) : null;
		$post_id   = isset( $_REQUEST['post_id'] ) ? intval( $_REQUEST['post_id'] ) : null;

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( esc_html__( 'You do not have access to preview this post.', 'popup-maker' ) );
		}

		/** @var PUM_Shortcode $shortcode */
		$shortcode_object = PUM_Shortcodes::instance()->get_shortcode( $tag );
		if ( ! $shortcode_object || ! is_string( $shortcode ) ) {
			wp_send_json_error();
		}
		$pattern = get_shortcode_regex( [ $tag ] );
		if ( ! preg_match( '/^' . $pattern . '$/s', $shortcode, $matches ) || $matches[2] !== $tag || '[' === $matches[1] ) {
			wp_send_json_error();
		}

		if ( ! defined( 'PUM_DOING_PREVIEW' ) ) {
			define( 'PUM_DOING_PREVIEW', true );
		}

		/**
		 * Often the global $post is not set yet. Set it in case for proper rendering.
		 */
		if ( ! empty( $post_id ) ) {
			global $post;
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$post = get_post( $post_id );
			setup_postdata( $post );
		}

		/** @var string $content Rendered shortcode content. */
		$restrict_preview = static function ( $output, $shortcode_tag, $attributes, $shortcode_match ) use ( $tag ) {
			if ( $shortcode_tag === $tag || current_user_can( 'unfiltered_html' ) ) {
				return $output;
			}

			// Keep nested shortcode text visible without running untrusted callbacks.
			return esc_html( $shortcode_match[0] );
		};
		add_filter( 'pre_do_shortcode_tag', $restrict_preview, 10, 4 );
		try {
			$content = PUM_Helpers::do_shortcode( $shortcode );
		} finally {
			remove_filter( 'pre_do_shortcode_tag', $restrict_preview, 10 );
		}

		/** If no matching tag or $content wasn't rendered die. */
		if ( $content === $shortcode ) {
			wp_send_json_error();
		}

		/** Generate inline styles when needed. */
		$styles = '<style>' . $shortcode_object->get_template_styles() . '</style>';

		wp_send_json_success( $styles . $content );
	}
}
