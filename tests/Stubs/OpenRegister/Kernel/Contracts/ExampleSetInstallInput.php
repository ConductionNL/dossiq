<?php

/**
 * OpenRegister ExampleSetInstallInput stub.
 *
 * Declaration-only mirror of OpenRegister's example-set install input, the
 * same discipline as the event stubs beside it: `ExampleSetLoader` builds it by
 * its FQN behind a `class_exists()` guard and is analysed without the
 * openregister runtime present, so without a stub psalm reports the
 * construction as naming a class that does not exist. The constructor mirrors
 * the real one verbatim; StubApiDriftTest holds it to the real class.
 *
 * NOT psr-4 autoloadable: `tests/Stubs/` maps to `OCA\\Dossiq\\Tests\\`, so a
 * class under `tests/Stubs/OpenRegister/` resolves to no autoload path and
 * cannot collide with the real class.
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
 * @spec exclude A declaration-only mirror of another app's install contract, not
 * behaviour of this one: the dossiq side it lets the analysers see is
 * ExampleSetLoader's example-set install.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateTimeImmutable;

/**
 * The input of one example-set install: a gathered plan and the administrator's choices.
 */
final class ExampleSetInstallInput {

	/**
	 * Constructor
	 *
	 * @param array<string, mixed>   $plan     A plan from ExampleSetCatalogue::gather().
	 * @param array<int, string>     $adopt    Account ids the administrator lets the set use although it did not create them.
	 * @param string                 $password One password for every new account; '' makes one per account.
	 * @param DateTimeImmutable|null $today    The install day; now in the set's time zone when null.
	 */
	public function __construct(
		public readonly array $plan,
		public readonly array $adopt=[],
		public readonly string $password='',
		public readonly ?DateTimeImmutable $today=null,
	) {
	}//end __construct()
}//end class
