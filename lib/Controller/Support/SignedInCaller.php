<?php

/**
 * Dossiq SignedInCaller support.
 *
 * The signed-in caller of the DSO endpoints, and the DSO cases that caller may
 * read. Fails closed: without a case-access question, no case is readable.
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
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Who calls the DSO endpoints, and which dashboard cases they may read.
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 */
class SignedInCaller {
	use KeepsReadableCaseRows;

	/**
	 * The row field that holds the case uuid in the dashboard listing.
	 *
	 * @var string
	 */
	private const READABLE_CASE_KEY = 'id';

	/**
	 * Constructor.
	 *
	 * @param IUserSession                     $userSession The user session.
	 * @param CaseAccessQuestionInterface|null $caseAccess  Asks whether a reader may read a case.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ?CaseAccessQuestionInterface $caseAccess = null,
	) {
	}//end __construct()

	/**
	 * The signed-in user, or null for an anonymous caller.
	 *
	 * @return IUser|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 */
	public function user(): ?IUser {
		return $this->userSession->getUser();
	}//end user()

	/**
	 * A dashboard answer narrowed to the cases the reader may read; an error answer is returned as is.
	 *
	 * @param array{error: string|null, results: array<int, mixed>} $outcome What the dashboard read answered.
	 * @param IUser                                                  $reader  The signed-in caller.
	 *
	 * @return array{error: string|null, results: array<int, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 */
	public function readableDashboard(array $outcome, IUser $reader): array {
		if ($outcome['error'] !== null) {
			return $outcome;
		}

		$outcome['results'] = $this->rowsWithReadableCase(reader: $reader, rows: $outcome['results']);
		return $outcome;
	}//end readableDashboard()
}//end class
