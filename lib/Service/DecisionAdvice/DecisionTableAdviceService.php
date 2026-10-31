<?php

/**
 * Dossiq DecisionTableAdviceService.
 *
 * Advice from a decision table on a case: the case type names a stored
 * decision table (`caseType.adviceDecisionTable`), the handler supplies the
 * inputs the table declares, the table recommends an outcome, and the handler
 * accepts it or records another outcome with a reason. The choice is stored as
 * a `decisionTableAdvice` linked to the case.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionAdvice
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
 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionAdvice;

use DateTimeInterface;
use DomainException;
use InvalidArgumentException;
use OCA\Dossiq\Service\Dmn\StoredDecisionTables;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCP\AppFramework\Utility\ITimeFactory;
use RuntimeException;
use Throwable;

/**
 * Asks a case type's decision table for advice and records the handler's choice.
 *
 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 */
class DecisionTableAdviceService {
	use SearchesObjects;

	/**
	 * The schema a recorded choice is stored in.
	 */
	public const SCHEMA = 'decisionTableAdvice';

	/**
	 * The refusal for a different outcome without a reason.
	 */
	public const REASON_REQUIRED = 'Give a reason for choosing another outcome';

	/**
	 * Constructor.
	 *
	 * @param SettingsService       $settingsService The OpenRegister seam.
	 * @param TermDeclarationReader $cases           The walk from a case to its type.
	 * @param StoredDecisionTables  $tables          OpenRegister's decision tables.
	 * @param ITimeFactory          $clock           The clock.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly TermDeclarationReader $cases,
		private readonly StoredDecisionTables $tables,
		private readonly ITimeFactory $clock,
	) {
	}//end __construct()

	/**
	 * What the case's decision table asks and can answer.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{decisionTable: string, name: string, inputs: list<array{name: string, options: list<string>}>, outcomes: list<string>}
	 *
	 * @throws DomainException  When the case type names no decision table, or the table is not there.
	 * @throws RuntimeException When OpenRegister cannot be read.
	 *
	 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
	 */
	public function describe(string $caseId): array {
		$reference = $this->tableReferenceFor(caseId: $caseId);
		$table = $this->loadTable(reference: $reference);

		$inputs = [];
		foreach (array_values((array)($table['inputs'] ?? [])) as $index => $input) {
			$inputs[] = [
				'name' => (string)($input['name'] ?? ''),
				'options' => $this->distinctEntries(table: $table, key: 'inputEntries', index: $index),
			];
		}

		return [
			'decisionTable' => $reference,
			'name' => (string)($table['name'] ?? $reference),
			'inputs' => $inputs,
			'outcomes' => $this->distinctEntries(table: $table, key: 'outputEntries', index: 0),
		];
	}//end describe()

	/**
	 * The table's recommendation for these inputs.
	 *
	 * @param string               $caseId The case UUID.
	 * @param array<string, mixed> $inputs The input values, keyed by the table's input names.
	 *
	 * @return array{decisionTable: string, inputs: array<string, string>, recommendation: string, outputs: array<string, mixed>}
	 *
	 * @throws InvalidArgumentException When an input is missing or not one the table knows.
	 * @throws DomainException          When the case type names no decision table, or the table is not there.
	 * @throws RuntimeException         When the table cannot answer.
	 *
	 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
	 */
	public function recommend(string $caseId, array $inputs): array {
		return $this->advise(description: $this->describe(caseId: $caseId), inputs: $inputs);
	}//end recommend()

	/**
	 * Evaluate the described table for these inputs.
	 *
	 * @param array{decisionTable: string, inputs: list<array{name: string, options: list<string>}>} $description The table, as describe() reads it.
	 * @param array<string, mixed>                                                               $inputs      The input values.
	 *
	 * @return array{decisionTable: string, inputs: array<string, string>, recommendation: string, outputs: array<string, mixed>}
	 *
	 * @throws InvalidArgumentException When an input is missing or not one the table knows.
	 * @throws RuntimeException         When the table cannot answer.
	 */
	private function advise(array $description, array $inputs): array {

		$values = [];
		foreach ($description['inputs'] as $input) {
			$value = trim((string)($inputs[$input['name']] ?? ''));
			if ($value === '') {
				throw new InvalidArgumentException('Fill in ' . $input['name']);
			}

			if ($input['options'] !== [] && in_array($value, $input['options'], true) === false) {
				throw new InvalidArgumentException('Unknown value for ' . $input['name'] . ': ' . $value);
			}

			$values[$input['name']] = $value;
		}

		try {
			$answer = $this->tables->evaluate(reference: $description['decisionTable'], inputs: $values);
		} catch (Throwable $e) {
			throw new RuntimeException('The decision table gave no advice: ' . $e->getMessage(), 0, $e);
		}

		$outputs = (array)($answer['outputs'] ?? []);
		$recommendation = (string)(array_values($outputs)[0] ?? '');
		if ($recommendation === '') {
			throw new RuntimeException('The decision table gave no advice for these inputs');
		}

		return [
			'decisionTable' => $description['decisionTable'],
			'inputs' => $values,
			'recommendation' => $recommendation,
			'outputs' => $outputs,
		];
	}//end advise()

	/**
	 * Record the handler's choice: the recommendation, or another outcome with a reason.
	 *
	 * The recommendation is asked again here, never taken from the request, so
	 * the record of what the table said cannot be supplied by the caller.
	 *
	 * @param string               $caseId    The case UUID.
	 * @param array<string, mixed> $inputs    The input values.
	 * @param string               $outcome   The chosen outcome; empty accepts the recommendation.
	 * @param string               $reason    Why another outcome was chosen.
	 * @param string               $decidedBy The deciding user's UID.
	 *
	 * @return array<string, mixed> The stored decisionTableAdvice.
	 *
	 * @throws InvalidArgumentException When the outcome is unknown, or differs without a reason.
	 * @throws DomainException          When the case type names no decision table.
	 * @throws RuntimeException         When the table cannot answer or the record cannot be stored.
	 *
	 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
	 */
	public function decide(string $caseId, array $inputs, string $outcome, string $reason, string $decidedBy): array {
		$description = $this->describe(caseId: $caseId);
		$advice = $this->advise(description: $description, inputs: $inputs);
		$recommendation = $advice['recommendation'];

		$outcome = trim($outcome);
		if ($outcome === '') {
			$outcome = $recommendation;
		}

		$overridden = ($outcome !== $recommendation);
		if ($overridden === true && in_array($outcome, $description['outcomes'], true) === false) {
			throw new InvalidArgumentException('Unknown outcome: ' . $outcome);
		}

		$reason = trim($reason);
		if ($overridden === true && $reason === '') {
			throw new InvalidArgumentException(self::REASON_REQUIRED);
		}

		$record = [
			'case' => $caseId,
			'decisionTable' => $advice['decisionTable'],
			'inputs' => $advice['inputs'],
			'recommendation' => $recommendation,
			'outcome' => $outcome,
			'overridden' => $overridden,
			'reason' => $reason,
			'decidedBy' => $decidedBy,
			'decidedAt' => $this->clock->getDateTime()->format(DateTimeInterface::ATOM),
		];

		$register = (string)$this->settingsService->getConfigValue(key: 'register');
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null || $register === '') {
			throw new RuntimeException('OpenRegister is not available');
		}

		$saved = $this->saveObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: self::SCHEMA,
			object: $record
		);

		return ($saved ?? $record);
	}//end decide()

	/**
	 * The stored key of the decision table the case's type names.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return string The stored key.
	 *
	 * @throws DomainException When the case type names none.
	 */
	private function tableReferenceFor(string $caseId): string {
		$caseTypeId = $this->cases->caseContext(caseId: $caseId)['caseType'];

		$caseType = [];
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue(key: 'register');
		$schema = (string)$this->settingsService->getConfigValue(key: 'case_type_schema');
		if ($caseTypeId !== '' && $objectService !== null && $register !== '' && $schema !== '') {
			$caseType = ($this->findObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $caseTypeId
			) ?? []);
		}

		$reference = $this->tables->keyFor(key: (string)($caseType['adviceDecisionTable'] ?? ''));
		if ($reference === '') {
			throw new DomainException('The case type of this case names no advice decision table');
		}

		return $reference;
	}//end tableReferenceFor()

	/**
	 * Read the stored table.
	 *
	 * @param string $reference The stored key.
	 *
	 * @return array<string, mixed> The table.
	 *
	 * @throws DomainException When OpenRegister has no table under the key.
	 */
	private function loadTable(string $reference): array {
		try {
			$table = $this->tables->find(reference: $reference);
		} catch (Throwable $e) {
			throw new DomainException('The decision table ' . $reference . ' was not found', 0, $e);
		}

		if ($table === null) {
			throw new DomainException('OpenRegister holds no decision tables');
		}

		return $table;
	}//end loadTable()

	/**
	 * The distinct values one column takes across the table's rules, in rule order.
	 *
	 * @param array<string, mixed> $table The table.
	 * @param string               $key   `inputEntries` or `outputEntries`.
	 * @param int                  $index The column.
	 *
	 * @return list<string> The values; a wildcard (`-` or empty) is left out.
	 */
	private function distinctEntries(array $table, string $key, int $index): array {
		$values = [];
		foreach ((array)($table['rules'] ?? []) as $rule) {
			$entries = array_values((array)($rule[$key] ?? []));
			$value = trim((string)($entries[$index] ?? ''));
			if ($value === '' || $value === '-' || in_array($value, $values, true) === true) {
				continue;
			}

			$values[] = $value;
		}

		return $values;
	}//end distinctEntries()
}//end class
