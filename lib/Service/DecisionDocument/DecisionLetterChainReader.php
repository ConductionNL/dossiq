<?php

/**
 * Dossiq DecisionLetterChainReader.
 *
 * Reads the beschikkingen of one case as a chain for the signed-in user, once
 * that user may read the case.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCP\IUserSession;

/**
 * The case page's chain of beschikkingen, refused to whoever may not read the case.
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */
class DecisionLetterChainReader {

	/**
	 * Constructor.
	 *
	 * @param IUserSession             $session    Who is asking.
	 * @param CaseAccessQuestionInterface $guard      Whether they may read the case (fails closed).
	 * @param DecisionDocumentRepository    $repository Reads the case's beschikkingen.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserSession $session,
		private readonly CaseAccessQuestionInterface $guard,
		private readonly DecisionDocumentRepository $repository,
	) {
	}//end __construct()

	/**
	 * The case's beschikkingen in issue order, each in force, replaced or a draft.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, array<string, string>> The chain rows.
	 *
	 * @throws RefusedException 401 without a signed-in user, 403 when they may not read the case.
	 * @throws \Throwable When the beschikkingen cannot be read; that is not a case without any.
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	public function forCase(string $caseId): array {
		$reader = $this->session->getUser();
		if ($reader === null) {
			throw new RefusedException(rule: 'not-signed-in', sentence: 'Not authenticated', status: 401);
		}

		if ($this->guard->allowsRead(caseId: $caseId, user: $reader) === false) {
			throw new RefusedException(
				rule: 'case-not-readable',
				sentence: 'You may not read this case',
				status: RefusedException::STATUS_FORBIDDEN,
			);
		}

		return (new DecisionLetterChain())->rowsOf(rows: $this->repository->findByCase(caseId: $caseId));
	}//end forCase()
}//end class
