<?php

/**
 * Pass-through shadows of built-ins in the lib namespaces whose tests need them.
 *
 * Each forwards to FunctionShadow::call(), which calls the global function
 * unless a test set an override. Loaded from tests/bootstrap.php; see
 * FunctionShadow for why it has to be loaded that early.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable

declare(strict_types=1);

namespace OCA\Dossiq\Repair {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed
	 */
	function file_get_contents(mixed ...$args): mixed {
		return FunctionShadow::call('file_get_contents', $args);
	}

	/**
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed
	 */
	function is_readable(mixed ...$args): mixed {
		return FunctionShadow::call('is_readable', $args);
	}
}

namespace OCA\Dossiq\Controller {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed
	 */
	function file_get_contents(mixed ...$args): mixed {
		return FunctionShadow::call('file_get_contents', $args);
	}

	/**
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed
	 */
	function is_readable(mixed ...$args): mixed {
		return FunctionShadow::call('is_readable', $args);
	}

	/**
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed
	 */
	function is_file(mixed ...$args): mixed {
		return FunctionShadow::call('is_file', $args);
	}
}

namespace OCA\Dossiq\Controller\Support {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed
	 */
	function file_get_contents(mixed ...$args): mixed {
		return FunctionShadow::call('file_get_contents', $args);
	}

	/**
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed
	 */
	function is_readable(mixed ...$args): mixed {
		return FunctionShadow::call('is_readable', $args);
	}
}
