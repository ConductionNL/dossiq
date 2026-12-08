<?php

/**
 * Whether a case's violation is legalised, read from the cases linked to it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Enforcement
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
 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Enforcement;

use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Service\Archival\ReadsConfiguredRows;
use OCA\Dossiq\Service\SettingsService;

/**
 * Derives the legalisation state of a case from its linked cases.
 *
 * Nobody types whether a violation is legalised (Ruben's decision on
 * dossiq#6065). A linked case whose case type `legalisesViolations` is the
 * application; while it is open the legalisation is `pending`, closed with a
 * result whose result type `grantsRequest` it is `legalised`, closed with any
 * other result `refused`. With no such linked case it is `none`. When several
 * are linked, the strongest state wins: legalised, then pending, then refused.
 *
 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */
class CaseLegalisation {

	use ReadsConfiguredRows;

	/**
	 * The states, strongest first.
	 *
	 * @var list<string>
	 */
	public const STATES = ['legalised', 'pending', 'refused', 'none'];

	/**
	 * Constructor.
	 *
	 * @param SettingsService              $settingsService The bridge to OpenRegister plus app config.
	 * @param CaseRelationServiceInterface $relations       The case's typed peer relations.
	 *
	 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseRelationServiceInterface $relations,
	) {
	}//end __construct()

	/**
	 * The settings bridge, for {@see ReadsConfiguredRows}.
	 *
	 * @return SettingsService The bridge to OpenRegister plus app config.
	 *
	 * @spec exclude infrastructure plumbing with no requirement of its own; it is
	 *   exercised through the legalisation read that calls it
	 */
	protected function settings(): SettingsService {
		return $this->settingsService;
	}//end settings()

	/**
	 * The legalisation state of a case and the application it rests on.
	 *
	 * @param string $caseId The enforcement case's uuid.
	 *
	 * @return array{state: string, case: array{id: string, identifier: string, title: string}|null}
	 *         The state (one of {@see self::STATES}) and the linked application, null for `none`.
	 *
	 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function forCase(string $caseId): array {
		$best = ['state' => 'none', 'case' => null];
		if ($caseId === '') {
			return $best;
		}

		foreach ($this->linkedCaseIds(caseId: $caseId) as $linkedId) {
			$found = $this->applicationState(caseId: $linkedId);
			if ($found !== null && $this->stronger(state: $found['state'], than: $best['state']) === true) {
				$best = $found;
			}
		}

		return $best;
	}//end forCase()

	/**
	 * The distinct uuids of the cases linked to a case, in link order.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return list<string> The linked case uuids.
	 */
	private function linkedCaseIds(string $caseId): array {
		$ids = [];
		foreach ($this->relations->listRelations(caseId: $caseId) as $relation) {
			$linkedId = (string)($relation['caseId'] ?? '');
			if ($linkedId !== '' && $linkedId !== $caseId && in_array($linkedId, $ids, true) === false) {
				$ids[] = $linkedId;
			}
		}

		return $ids;
	}//end linkedCaseIds()

	/**
	 * The state one linked case gives, or null when it is no application.
	 *
	 * @param string $caseId The linked case uuid.
	 *
	 * @return array{state: string, case: array{id: string, identifier: string, title: string}}|null
	 *         The state and the case, or null when the case does not legalise.
	 */
	private function applicationState(string $caseId): ?array {
		$case = $this->findRow(schemaKey: 'case_schema', id: $caseId);
		if ($case === [] || $this->legalises(case: $case) === false) {
			return null;
		}

		return [
			'state' => $this->outcome(case: $case),
			'case'  => [
				'id'         => $caseId,
				'identifier' => (string)($case['identifier'] ?? ''),
				'title'      => (string)($case['title'] ?? ''),
			],
		];
	}//end applicationState()

	/**
	 * Whether the case's type declares that it can legalise a violation.
	 *
	 * @param array<string, mixed> $case The linked case.
	 *
	 * @return bool True for an application case type.
	 */
	private function legalises(array $case): bool {
		$caseType = $this->findRow(schemaKey: 'case_type_schema', id: $this->referenceId(value: $case['caseType'] ?? null));

		return ($caseType['legalisesViolations'] ?? false) === true;
	}//end legalises()

	/**
	 * Pending while the case has no result, else legalised or refused by its result type.
	 *
	 * @param array<string, mixed> $case The linked application case.
	 *
	 * @return string legalised, pending or refused.
	 */
	private function outcome(array $case): string {
		$resultId = $this->referenceId(value: $case['result'] ?? null);
		if ($resultId === '') {
			return 'pending';
		}

		$result     = $this->findRow(schemaKey: 'result_schema', id: $resultId);
		$resultType = $this->findRow(schemaKey: 'result_type_schema', id: $this->referenceId(value: $result['resultType'] ?? null));
		if (($resultType['grantsRequest'] ?? false) === true) {
			return 'legalised';
		}

		return 'refused';
	}//end outcome()

	/**
	 * A stored reference as its uuid: a plain string, or an expanded object's `id`.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string The uuid, or '' when there is none.
	 *
	 * @spec openspec/changes/legalised-from-a-linked-permit-case/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function referenceId(mixed $value): string {
		if (is_array($value) === true) {
			$value = $value['id'] ?? ($value['@self']['id'] ?? '');
		}

		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end referenceId()

	/**
	 * Whether a state outranks another.
	 *
	 * @param string $state The candidate state.
	 * @param string $than  The state held so far.
	 *
	 * @return bool True when the candidate comes first in {@see self::STATES}.
	 */
	private function stronger(string $state, string $than): bool {
		return array_search($state, self::STATES, true) < array_search($than, self::STATES, true);
	}//end stronger()
}//end class
