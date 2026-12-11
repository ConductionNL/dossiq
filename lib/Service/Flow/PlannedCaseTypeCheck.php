<?php

/**
 * Whether a planned follow-up names a case type that exists.
 *
 * The scheduled flow creates a case of this type when it fires; a plan naming
 * none, or one that does not exist, was stored all the same and could only
 * fail on the day. Split out of
 * {@see \OCA\Dossiq\Service\Flow\PlannedFollowUpDocument} so the document stays
 * about the flow graph.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Flow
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
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Flow;

use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use RuntimeException;

/**
 * Refuses a planned case type that is empty or names no case type.
 *
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */
class PlannedCaseTypeCheck {
	/**
	 * Constructor.
	 *
	 * @param CaseTypeReaderInterface|null $caseTypes Reads the case type; without it only an empty id is refused.
	 */
	public function __construct(
		private readonly ?CaseTypeReaderInterface $caseTypes = null,
	) {
	}//end __construct()

	/**
	 * Refuse a planned case type that is empty or names no case type.
	 *
	 * A case type the reader cannot find reads with neither a title nor an
	 * initial status.
	 *
	 * @param string $caseTypeId The planned case's type.
	 *
	 * @return void
	 *
	 * @throws RuntimeException `invalid_case_type`.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	public function check(string $caseTypeId): void {
		if (trim($caseTypeId) === '') {
			throw new RuntimeException('invalid_case_type');
		}

		if ($this->caseTypes === null) {
			return;
		}

		$caseType = $this->caseTypes->read(caseTypeId: $caseTypeId);
		if ($caseType['title'] === '' && $caseType['initialStatus'] === '') {
			throw new RuntimeException('invalid_case_type');
		}
	}//end check()
}//end class
