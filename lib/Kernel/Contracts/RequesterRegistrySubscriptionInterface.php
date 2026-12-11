<?php

/**
 * Contract of RequesterRegistrySubscription
 *
 * The public surface of RequesterRegistrySubscription that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * Contract of RequesterRegistrySubscription.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface RequesterRegistrySubscriptionInterface {

	/**
	 * Request a registry subscription for the object a case names as requester.
	 *
	 * @param string $objectUuid The requester's object uuid.
	 *
	 * @return array{requested: bool, reason: string} Whether a request went out, and why not.
	 *
	 * @spec openspec/changes/archive/2026-12-07-contacts-domain/tasks.md#4-the-contact-reference-on-a-contact-moment
	 */
	public function subscribe(string $objectUuid): array;
}//end interface
