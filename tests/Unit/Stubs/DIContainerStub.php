<?php

/**
 * A stand-in for Nextcloud's app container, which this test environment cannot load.
 *
 * `OCP\AppFramework\App` keeps its container in a private property typed
 * `OC\AppFramework\DependencyInjection\DIContainer`, a server-internal class the
 * nextcloud/ocp package does not ship. A test that runs `Application::register()`
 * on an instance built without its constructor needs something of that type in
 * the property. This stand-in is a bare PSR container and deliberately NOT an
 * `OCP\IContainer`: ContractBindings then takes its alias path instead of
 * installing a process-wide autoloader. Nothing under lib/ checks whether this
 * class exists. Loaded only by the tests that need it, and only when the real
 * class is not autoloadable.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable

declare(strict_types=1);

namespace OC\AppFramework\DependencyInjection;

use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * An empty app container.
 */
class DIContainer implements ContainerInterface {

	/**
	 * Nothing is registered.
	 *
	 * @param string $id The service id.
	 *
	 * @return mixed Never returns.
	 */
	public function get(string $id): mixed {
		throw new RuntimeException('No service ' . $id . ' in the test container');
	}//end get()

	/**
	 * Nothing is registered.
	 *
	 * @param string $id The service id.
	 *
	 * @return bool False.
	 */
	public function has(string $id): bool {
		return false;
	}//end has()
}//end class
