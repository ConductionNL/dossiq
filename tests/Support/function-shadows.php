<?php

/**
 * Pass-through shadows of global functions, in the namespaces of the lib/ code that calls them.
 *
 * Loaded from tests/bootstrap.php (and require_once'd by the test files that
 * use them), so the shadows exist before any test runs: PHP caches which
 * function an unqualified call resolved to, so a shadow defined after the
 * first call would never be seen, whatever order the tests run in.
 * Each shadow answers through {@see \OCA\Dossiq\Tests\Support\FunctionShadow},
 * which calls the real global function unless a test overrides it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()

	/**
	 * Shadow of is_readable().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function is_readable(...$args): bool {
		return FunctionShadow::call('is_readable', $args);
	}//end is_readable()

	/**
	 * Shadow of file_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function file_exists(...$args): bool {
		return FunctionShadow::call('file_exists', $args);
	}//end file_exists()

	/**
	 * Shadow of file_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(...$args): string|false {
		return FunctionShadow::call('file_get_contents', $args);
	}//end file_get_contents()

	/**
	 * Shadow of is_file().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function is_file(...$args): bool {
		return FunctionShadow::call('is_file', $args);
	}//end is_file()

	/**
	 * Shadow of tempnam().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function tempnam(...$args): string|false {
		return FunctionShadow::call('tempnam', $args);
	}//end tempnam()
}

namespace OCA\Dossiq\Service\Access {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of file_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(...$args): string|false {
		return FunctionShadow::call('file_get_contents', $args);
	}//end file_get_contents()
}

namespace OCA\Dossiq\Service\CaseDocuments {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of is_file().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function is_file(...$args): bool {
		return FunctionShadow::call('is_file', $args);
	}//end is_file()

	/**
	 * Shadow of unlink().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function unlink(...$args): bool {
		return FunctionShadow::call('unlink', $args);
	}//end unlink()
}

namespace OCA\Dossiq\Service\DecisionDocument {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()

	/**
	 * Shadow of file_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(...$args): string|false {
		return FunctionShadow::call('file_get_contents', $args);
	}//end file_get_contents()

	/**
	 * Shadow of tempnam().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function tempnam(...$args): string|false {
		return FunctionShadow::call('tempnam', $args);
	}//end tempnam()
}

namespace OCA\Dossiq\Service\Email {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()

	/**
	 * Shadow of property_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function property_exists(...$args): bool {
		return FunctionShadow::call('property_exists', $args);
	}//end property_exists()
}

namespace OCA\Dossiq\Service\Flow {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()
}

namespace OCA\Dossiq\Service\Inspection {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()
}

namespace OCA\Dossiq\Service\Kcc {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()
}

namespace OCA\Dossiq\Service\Objection {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()
}

namespace OCA\Dossiq\Service\Outbound {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of dns_get_record().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return array<int, mixed>|false
	 */
	function dns_get_record(...$args): array|false {
		return FunctionShadow::call('dns_get_record', $args);
	}//end dns_get_record()

	/**
	 * Shadow of gethostbynamel().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return array<int, mixed>|false
	 */
	function gethostbynamel(...$args): array|false {
		return FunctionShadow::call('gethostbynamel', $args);
	}//end gethostbynamel()
}

namespace OCA\Dossiq\Service\Settings {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of file_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function file_exists(...$args): bool {
		return FunctionShadow::call('file_exists', $args);
	}//end file_exists()

	/**
	 * Shadow of file_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return string|false
	 */
	function file_get_contents(...$args): string|false {
		return FunctionShadow::call('file_get_contents', $args);
	}//end file_get_contents()

	/**
	 * Shadow of function_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function function_exists(...$args): bool {
		return FunctionShadow::call('function_exists', $args);
	}//end function_exists()

	/**
	 * Shadow of glob().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return array<int, string>|false
	 */
	function glob(...$args): array|false {
		return FunctionShadow::call('glob', $args);
	}//end glob()
}

namespace OCA\Dossiq\Service\Task {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()
}

namespace OCA\Dossiq\Support {

	use OCA\Dossiq\Tests\Support\FunctionShadow;

	/**
	 * Shadow of class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function class_exists(...$args): bool {
		return FunctionShadow::call('class_exists', $args);
	}//end class_exists()

	/**
	 * Shadow of interface_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return bool
	 */
	function interface_exists(...$args): bool {
		return FunctionShadow::call('interface_exists', $args);
	}//end interface_exists()
}
