<?php

/**
 * Dossiq ClosingResultRemover
 *
 * Removes a result object a close wrote when the move it belonged to was refused.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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
 *
 * @spec openspec/specs/status-transition-engine/spec.md#REQ-STE-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Deletes one result object from the configured result schema.
 *
 * A free-form close saves the case with its result before OpenRegister
 * moves the status. When OpenRegister refuses the move the case is put
 * back, and the result it no longer points at goes with it.
 *
 * @spec openspec/specs/status-transition-engine/spec.md#REQ-STE-12
 */
class ClosingResultRemover {

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister + config.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
	}//end __construct()

	/**
	 * Remove one result object.
	 *
	 * @param string $resultId The result object's id
	 *
	 * @return void
	 *
	 * @throws \Throwable When OpenRegister cannot delete it; the caller decides whether that matters.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md#REQ-STE-12
	 */
	public function remove(string $resultId): void {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: 'result_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return;
		}

		$objectService->deleteObject(new ObjectDeletion(uuid: $resultId, target: new ObjectFindTarget(register: $register, schema: $schema)));
	}//end remove()
}//end class
