<?php

/**
 * Asks OpenRegister what a user may do to a case.
 *
 * The case schema's `authorization` block decides: `read` (the assignee, the
 * handling teams the case type names, the assignedGroup matrix rows and every
 * OpenRegister grant, inherited over the case hierarchy) and the declared
 * `handle` verb (the assignee). Dossiq adds no rule of its own; this class only
 * finds the case and puts the question.
 *
 * Fail closed: OpenRegister absent, the case schema not configured, the case
 * missing or a throw all answer `false`, the posture the case schema declares
 * with `onUndecidable: closed`.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * What a user may do to a case, as the case schema declares it.
 *
 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
 */
class CaseAccessQuestion implements CaseAccessQuestionInterface {

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settingsService Finds OpenRegister and the case schema.
	 * @param ObjectActionRight $right           Puts the question to OpenRegister.
	 * @param LoggerInterface   $logger          Records why no answer could be had.
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ObjectActionRight $right,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the user may read the case.
	 *
	 * @param string $caseId The case UUID.
	 * @param IUser  $user   The user asked about.
	 *
	 * @return bool False also when OpenRegister cannot answer.
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	#[Override]
	public function allowsRead(string $caseId, IUser $user): bool {
		return $this->asks(caseId: $caseId, uid: $user->getUID(), action: 'read');
	}//end allowsRead()

	/**
	 * Whether the user may act on the case.
	 *
	 * @param string $caseId The case UUID.
	 * @param IUser  $user   The user asked about.
	 *
	 * @return bool False also when OpenRegister cannot answer.
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	#[Override]
	public function allowsHandle(string $caseId, IUser $user): bool {
		return $this->asks(caseId: $caseId, uid: $user->getUID(), action: self::HANDLE);
	}//end allowsHandle()

	/**
	 * Whether the user with this uid may act on the case.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $userId The uid asked about.
	 *
	 * @return bool False also when OpenRegister cannot answer.
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	#[Override]
	public function allowsUserToHandle(string $caseId, string $userId): bool {
		return $this->asks(caseId: $caseId, uid: $userId, action: self::HANDLE);
	}//end allowsUserToHandle()

	/**
	 * Refuse unless the user may act on the case.
	 *
	 * @param string $caseId The case UUID.
	 * @param IUser  $user   The user asked about.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When the user may not act on the case.
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	#[Override]
	public function assertAllowsHandle(string $caseId, IUser $user): void {
		if ($this->allowsHandle(caseId: $caseId, user: $user) === true) {
			return;
		}

		throw new OCSForbiddenException('Not authorized to modify case ' . $caseId);
	}//end assertAllowsHandle()

	/**
	 * Find the case and ask OpenRegister for one verb on it.
	 *
	 * The case is found without RBAC because the question is about the user
	 * named here, not the session; OpenRegister's answer to the verb is the
	 * only access decision. Tenancy still applies to the find.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $uid    The uid asked about.
	 * @param string $action The verb.
	 *
	 * @return bool The answer, false when there is none.
	 */
	private function asks(string $caseId, string $uid, string $action): bool {
		if ($uid === '' || $caseId === '') {
			return false;
		}

		$at = $this->caseSource(caseId: $caseId);
		if ($at === null) {
			return false;
		}

		$found = $this->findCase(at: $at, action: $action);
		if ($found === false) {
			return false;
		}

		return $this->right->permits(object: $found, schema: $at['schema'], action: $action, userId: $uid);
	}//end asks()

	/**
	 * Where the case lives, or null when the object service, register or case schema is missing.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{objects: object, register: string, schema: string, id: string}|null
	 */
	private function caseSource(string $caseId): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return ['objects' => $objectService, 'register' => $register, 'schema' => $schema, 'id' => $caseId];
	}//end caseSource()

	/**
	 * The case, found without RBAC; false (and a warning) when it cannot be found.
	 *
	 * @param array{objects: object, register: string, schema: string, id: string} $at     Where the case lives.
	 * @param string                                                                $action The verb, for the warning.
	 *
	 * @return object|false
	 */
	private function findCase(array $at, string $action): object|false {
		try {
			$found = $at['objects']->find(id: $at['id'], options: new ObjectFindOptions(register: $at['register'], schema: $at['schema']), _rbac: false);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the case could not be found to ask OpenRegister about it, so access is refused: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID, 'action' => $action]
			);
			return false;
		}

		if (is_object($found) === false) {
			return false;
		}

		return $found;
	}//end findCase()
}//end class
