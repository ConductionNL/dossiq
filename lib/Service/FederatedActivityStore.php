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

use OCA\Dossiq\Service\Sharing\RunsAsTokenHolder;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The object service with the register and the share and activity schemas a federated activity stream is kept in.
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md#shared-activity-stream-is-async-append-only-scoped-to-one-federated-share
 */
final class FederatedActivityStore {
	use RunsAsTokenHolder;

	/**
	 * Constructor.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param string $register The register id
	 * @param string $shareSchema The caseFederatedShare schema id
	 * @param string $activitySchema The caseFederatedActivity schema id
	 */
	public function __construct(
		public readonly object $objectService,
		public readonly string $register,
		public readonly string $shareSchema,
		public readonly string $activitySchema,
	) {
	}//end __construct()

	/**
	 * The federated share, or null when OpenRegister does not hold it.
	 *
	 * OpenRegister throws for an id it does not hold; that is "not found" to
	 * the caller, not a 500 (dossiq#1296).
	 *
	 * @param string $federatedShareId The caseFederatedShare UUID.
	 *
	 * @return mixed The share as OpenRegister answers it, or null.
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#shared-activity-stream-is-async-append-only-scoped-to-one-federated-share
	 */
	public function findShare(string $federatedShareId): mixed {
		try {
			return $this->objectService->find(
				$federatedShareId,
				new ObjectFindOptions(register: (int)$this->register, schema: (int)$this->shareSchema)
			);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end findShare()
}//end class
