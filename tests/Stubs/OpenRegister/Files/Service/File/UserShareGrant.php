<?php

/**
 * OpenRegister UserShareGrant stub.
 *
 * Declaration-only mirror of OpenRegister's user share grant, the same
 * discipline as the other OpenRegister stubs: `EditShare` builds it by its FQN
 * (a missing class is caught there) and is analysed without the openregister
 * runtime present, so without a stub psalm reports the construction as naming
 * a class that does not exist. The constructor mirrors the real one verbatim;
 * StubApiDriftTest holds it to the real class.
 *
 * NOT psr-4 autoloadable: `tests/Stubs/` maps to `OCA\\Dossiq\\Tests\\`, so a
 * class under `tests/Stubs/OpenRegister/` resolves to no autoload path and
 * cannot collide with the real class.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Files\Service\File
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
 * @spec exclude A declaration-only mirror of another app's file-sharing contract,
 * not behaviour of this one: the dossiq side it lets the analysers see is
 * EditShare's case-file editing share.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCP\Files\Node;

/**
 * One user share to grant.
 */
final class UserShareGrant {
	/**
	 * Constructor.
	 *
	 * @param Node   $node        The file or folder to share.
	 * @param string $userId      The user it is shared with.
	 * @param int    $permissions The permissions granted (31 = all).
	 */
	public function __construct(
		public readonly Node $node,
		public readonly string $userId,
		public readonly int $permissions = 31,
	) {
	}//end __construct()
}//end class
