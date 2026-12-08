<?php

/**
 * The object service with the register and the share and activity schemas a federated activity stream is kept in.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The object service with the register and the share and activity schemas a federated activity stream is kept in.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class FederatedActivityStore {
	/**
	 * Constructor.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param string $register The register id
	 * @param string $shareSchema The caseFederatedShare schema id
	 * @param string $activitySchema The caseFederatedActivity schema id
	 * @param array<string, bool> $scope The scope-lifting flags its reads and writes carry, or none
	 */
	public function __construct(
		public readonly object $objectService,
		public readonly string $register,
		public readonly string $shareSchema,
		public readonly string $activitySchema,
		public readonly array $scope = [],
	) {
	}//end __construct()

	/**
	 * The caseFederatedShare object, read in this store's scope; null when the store does not find it.
	 *
	 * OpenRegister throws for an object the caller may not read, which is what
	 * an anonymous caller meets without the lifted scope; that is a share not
	 * found, never a server error.
	 *
	 * @param string $federatedShareId The caseFederatedShare UUID
	 *
	 * @return mixed The share object, or null
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	public function shareObject(string $federatedShareId): mixed {
		try {
			return $this->objectService->find(
				$federatedShareId,
				new ObjectFindOptions(register: (int)$this->register, schema: (int)$this->shareSchema),
				...$this->scope
			);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end shareObject()
}//end class
