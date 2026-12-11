<?php

/**
 * A test double for CaseAccessQuestion that answers as the case's declared block does for a case without teams.
 *
 * Administrators and the case's assignee read and handle; anyone else does
 * not; no OpenRegister, no configured case schema or no case is no for
 * everyone (the block's `onUndecidable: closed`). The full matrix, teams and
 * the assignedGroup rows included, is tests/Unit/Access/CaseAccessParityTest;
 * the real evaluator answers `handle` in
 * CaseTypeRightsEnforcedAccessTest::testOnlyTheAssigneeHandles.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IGroupManager;
use OCP\IUser;
use Throwable;

/**
 * Admin or assignee, over the case the settings' object service finds.
 */
final class DeclaredCaseAccess implements CaseAccessQuestionInterface {

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Finds OpenRegister and the case schema.
	 * @param IGroupManager   $groupManager    Says who is an administrator.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Read: admin or assignee.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The user.
	 *
	 * @return bool The answer.
	 */
	public function allowsRead(string $caseId, IUser $user): bool {
		return $this->admits(caseId: $caseId, uid: $user->getUID());
	}//end allowsRead()

	/**
	 * Handle: admin or assignee.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The user.
	 *
	 * @return bool The answer.
	 */
	public function allowsHandle(string $caseId, IUser $user): bool {
		return $this->admits(caseId: $caseId, uid: $user->getUID());
	}//end allowsHandle()

	/**
	 * Handle, by uid.
	 *
	 * @param string $caseId The case.
	 * @param string $userId The uid.
	 *
	 * @return bool The answer.
	 */
	public function allowsUserToHandle(string $caseId, string $userId): bool {
		return $this->admits(caseId: $caseId, uid: $userId);
	}//end allowsUserToHandle()

	/**
	 * Refuse unless handle is allowed.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The user.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When refused.
	 */
	public function assertAllowsHandle(string $caseId, IUser $user): void {
		if ($this->allowsHandle(caseId: $caseId, user: $user) === false) {
			throw new OCSForbiddenException('Not authorized to modify case ' . $caseId);
		}
	}//end assertAllowsHandle()

	/**
	 * The declared answer for a case without teams.
	 *
	 * @param string $caseId The case.
	 * @param string $uid    The uid.
	 *
	 * @return bool The answer.
	 */
	private function admits(string $caseId, string $uid): bool {
		$objectService = $this->settingsService->getObjectService();
		if ($uid === '' || $caseId === '' || $objectService === null) {
			return false;
		}

		try {
			$case = $objectService->find(
				id: $caseId,
				options: new ObjectFindOptions(
					register: (string)$this->settingsService->getConfigValue('register'),
					schema: (string)$this->settingsService->getConfigValue('case_schema')
				)
			);
		} catch (Throwable) {
			return false;
		}

		if (is_object($case) === true && method_exists($case, 'jsonSerialize') === true) {
			$case = $case->jsonSerialize();
		}

		if (is_array($case) === false) {
			return false;
		}

		return ($this->groupManager->isAdmin($uid) === true || (string)($case['assignee'] ?? '') === $uid);
	}//end admits()
}//end class
