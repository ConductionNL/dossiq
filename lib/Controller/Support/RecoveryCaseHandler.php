<?php

/**
 * Dossiq RecoveryCaseHandler support.
 *
 * Whether a caller handles the case a grant recovery belongs to. Fails closed:
 * no case, or no one to ask, is no.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\OwningCaseResolverInterface;

/**
 * The handler of a recovery's case: terugvordering -> uitvoering -> aanvraag -> case.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */
class RecoveryCaseHandler {

	/**
	 * Constructor.
	 *
	 * @param CaseAccessQuestionInterface|null $caseAccess Asks OpenRegister whether the caller may handle a case.
	 * @param OwningCaseResolverInterface|null $owningCase Finds the case a recovery belongs to.
	 */
	public function __construct(
		private readonly ?CaseAccessQuestionInterface $caseAccess = null,
		private readonly ?OwningCaseResolverInterface $owningCase = null,
	) {
	}//end __construct()

	/**
	 * Whether the caller handles the case the recovery belongs to.
	 *
	 * @param string $userId     The caller's uid.
	 * @param string $recoveryId The terugvordering id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	public function handles(string $userId, string $recoveryId): bool {
		$caseId = $this->owningCase?->resolveAlong(
			objectId: $recoveryId,
			hops: [
				['schema' => 'terugvordering_schema', 'link' => 'subsidieuitvoering'],
				['schema' => 'subsidie_uitvoering_schema', 'link' => 'subsidieaanvraag'],
			],
			schemaKey: 'subsidie_aanvraag_schema',
		);
		if ($caseId === null) {
			return false;
		}

		return $this->caseAccess?->allowsUserToHandle(caseId: $caseId, userId: $userId) === true;
	}//end handles()
}//end class
