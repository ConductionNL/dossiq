<?php

/**
 * OpenRegister ExampleSetInstallInput stub.
 *
 * Declaration-only mirror of OpenRegister's example-set install input
 * (`lib/Kernel/Contracts/ExampleSetInstallInput.php`), the same discipline as
 * the event stubs beside it: dossiq's ExampleSetLoader builds this input by
 * name and is analysed without the openregister runtime present, so without a
 * stub psalm reports the class as undefined.
 *
 * NOT psr-4 autoloadable: `tests/Stubs/` maps to `OCA\\OpenRegister\\`, so a
 * class under `tests/Stubs/OpenRegister/` resolves to no autoload path and
 * cannot collide with the real class. Only psalm reads it (psalm.xml
 * <stubs>): tests/bootstrap.php does NOT include it, because ExampleSetLoader
 * reports OpenRegister without example sets when this class is absent, and the
 * unit tests cover that path.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Kernel\Contracts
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
 * @spec exclude A declaration-only mirror of another app's contract, not
 * behaviour of this one: the requirement it serves is OpenRegister's example
 * sets.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateTimeImmutable;

/**
 * What one example-set install is asked to do (OpenRegister contract).
 */
final class ExampleSetInstallInput {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>    $plan     The gathered plan.
	 * @param array<int, string>      $adopt    Records to adopt instead of create.
	 * @param string                  $password The password for created accounts.
	 * @param DateTimeImmutable|null  $today    The day the set is installed on.
	 */
	public function __construct(
		public readonly array $plan,
		public readonly array $adopt=[],
		public readonly string $password='',
		public readonly ?DateTimeImmutable $today=null,
	) {
	}//end __construct()
}//end class
