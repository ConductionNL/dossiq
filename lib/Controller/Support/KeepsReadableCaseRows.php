<?php

/**
 * Dossiq KeepsReadableCaseRows support trait.
 *
 * Narrows a listing to the rows whose case the caller may read. The using
 * class provides a nullable `$caseAccess`
 * ({@see \OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface}); without
 * one, nothing is readable.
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
 * @spec exclude shared read filter of the case listings, covered by the specs of the controllers that use it
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\IUser;

/**
 * Keeps the rows of a listing whose case the reader may read, failing closed.
 */
trait KeepsReadableCaseRows {
	/**
	 * The rows whose case, under `$key`, the reader may read.
	 *
	 * @param IUser                    $reader The signed-in caller.
	 * @param array<int|string, mixed> $rows   The rows a query listed.
	 * @param string                   $key    The row field that holds the case uuid.
	 *
	 * @return list<mixed>
	 */
	private function rowsWithReadableCase(IUser $reader, array $rows, string $key): array {
		$readable = [];
		foreach ($rows as $row) {
			if ($this->mayReadCaseOf(reader: $reader, row: $row, key: $key) === true) {
				$readable[] = $row;
			}
		}

		return $readable;
	}//end rowsWithReadableCase()

	/**
	 * Whether the reader may read the case a row names; a row without a case is not readable.
	 *
	 * @param IUser  $reader The signed-in caller.
	 * @param mixed  $row    One listed row.
	 * @param string $key    The row field that holds the case uuid.
	 *
	 * @return bool
	 */
	private function mayReadCaseOf(IUser $reader, mixed $row, string $key): bool {
		$caseId = null;
		if (is_array($row) === true) {
			$caseId = ($row[$key] ?? null);
		}

		if (is_string($caseId) === false || $caseId === '') {
			return false;
		}

		return $this->caseAccess?->allowsRead(caseId: $caseId, user: $reader) === true;
	}//end mayReadCaseOf()
}//end trait
