<?php

/**
 * OpenRegister AppImport stub.
 *
 * Declaration-only mirror of OpenRegister's app configuration import value,
 * the same discipline as the ExampleSetInstallInput stub beside it:
 * `OpenRegisterAppImport` builds it by its FQN behind a `class_exists()` guard
 * and is analysed without the openregister runtime present, so without a stub
 * psalm reports the construction as naming a class that does not exist. The
 * constructor and methods mirror the real ones verbatim; StubApiDriftTest
 * holds it to the real class.
 *
 * NOT psr-4 autoloadable: `tests/Stubs/` maps to `OCA\\Dossiq\\Tests\\`, so a
 * class under `tests/Stubs/OpenRegister/` resolves to no autoload path and
 * cannot collide with the real class.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec exclude A declaration-only mirror of another app's import contract, not
 * behaviour of this one: the dossiq side it lets the analysers see is
 * OpenRegisterAppImport's configuration import.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The app, its configuration data, the version it ships and whether the import is forced.
 */
final class AppImport {

	/**
	 * Constructor.
	 *
	 * @param string               $appId   The importing app.
	 * @param array<string, mixed> $data    The configuration data, as arrays.
	 * @param string               $version The configuration version.
	 * @param bool                 $force   Whether to import regardless of version.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly array $data,
		public readonly string $version,
		public readonly bool $force,
	) {
	}//end __construct()

	/**
	 * The `x-openregister` extension block, as declared.
	 *
	 * @return mixed
	 */
	public function extension(): mixed {
		return ($this->data['x-openregister'] ?? []);
	}//end extension()

	/**
	 * The OAS `info` block, as declared.
	 *
	 * @return mixed
	 */
	public function info(): mixed {
		return ($this->data['info'] ?? []);
	}//end info()
}//end class
