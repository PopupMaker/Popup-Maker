<?php
/**
 * Main plugin container.
 *
 * @package   PopupMaker
 * @copyright Copyright (c) 2024, Code Atlantic LLC
 */

namespace PopupMaker\Plugin;

use PopupMaker\Base\Controller;

/**
 * Main plugin container.
 */
class Container extends \PopupMaker\Base\Container {

	/**
	 * Array of controllers.
	 *
	 * Useful to unhook actions/filters from global space.
	 *
	 * @var \PopupMaker\Base\Container
	 */
	public $controllers;

	/**
	 * Initiate the plugin.
	 *
	 * @param array<string,string|bool> $config Configuration variables passed from main plugin file.
	 */
	public function __construct( $config ) {
		parent::__construct( $config );

		$this->controllers = new \PopupMaker\Base\Container();

		$this->register_services();
		$this->initiate_controllers();
	}

	/**
	 * Register services.
	 *
	 * @return void
	 */
	protected function register_services() {
		// Override in child class if needed.
	}

	/**
	 * Update & track version info.
	 *
	 * @return array<string,\PopupMaker\Base\Controller>
	 */
	protected function registered_controllers() {
		return [];
	}

	/**
	 * Register controllers.
	 *
	 * @param array<string,\PopupMaker\Interfaces\Controller> $controllers Array of controllers.
	 * @return void
	 */
	public function register_controllers( $controllers = [] ) {
		foreach ( $controllers as $name => $controller ) {
			if ( $controller instanceof \PopupMaker\Interfaces\Controller ) {
				$this->controllers->set( $name, $controller );
			}
		}

		foreach ( $controllers as $name => $controller ) {
			if ( $controller instanceof \PopupMaker\Interfaces\Controller && $controller->controller_enabled() ) {
				$controller->init();
			}
		}
	}

	/**
	 * Initiate internal components.
	 *
	 * @return void
	 */
	protected function initiate_controllers() {
		$this->register_controllers( $this->registered_controllers() );
	}

	/**
	 * Get a controller.
	 *
	 * @param string $name Controller name.
	 *
	 * @return Controller|null
	 */
	public function get_controller( $name ) {
		if ( ! $this->controllers->offsetExists( $name ) ) {
			return null;
		}

		$controller = $this->controllers->get( $name );

		// Match the registration check so controllers that implement the interface
		// without extending Base\Controller remain retrievable.
		if ( $controller instanceof \PopupMaker\Interfaces\Controller ) {
			return $controller;
		}

		return null;
	}

	/**
	 * Checks whether a service or controller exists with the given ID.
	 *
	 * @param string $id Service or controller ID.
	 *
	 * @return bool
	 */
	public function offsetExists( $id ) {
		if ( parent::offsetExists( $id ) ) {
			return true;
		}

		if ( $this->controllers->offsetExists( $id ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Gets a service by ID.
	 *
	 * Controllers are still returned for backward compatibility but should be fetched with get_controller().
	 *
	 * @param string $id Service or controller ID.
	 *
	 * @return mixed
	 */
	public function get( $id ) {
		// 1. Check if the item exists in the controllers container.
		if ( $this->controllers->offsetExists( $id ) ) {
			// Doing it wrong. Use get_controller() instead.
			_deprecated_function( __METHOD__, 'X.X.X', __CLASS__ . '::get_controller()' );
			return $this->controllers->get( $id );
		}

		return parent::get( $id );
	}

	/**
	 * Utility method to get a path.
	 *
	 * @param string $path Subpath to return.
	 * @return string
	 */
	public function get_path( $path = '' ) {
		return $this->get( 'path' ) . $path;
	}

	/**
	 * Utility method to get a url.
	 *
	 * @param string $path Sub url to return.
	 * @return string
	 */
	public function get_url( $path = '' ) {
		return $this->get( 'url' ) . $path;
	}
}
