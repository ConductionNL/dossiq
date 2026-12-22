<?php

/**
 * Dossiq TermDeclarationReader.
 *
 * What a case type and a status type declare about their clocks, read once and
 * handed on as plain integers.
 *
 * The declarations arrive in three shapes. `processingDeadline` and
 * `extensionPeriod` are ISO 8601 durations, because ZGW writes them that way.
 * The properties this change adds are plain day counts, because a person filling
 * in a case-type form should not have to type `P42D`. And a fixed closing date
 * is a date. One reader turns all three into the numbers the services want, so
 * no service parses a duration a second time and gets it slightly different.
 *
 * It is deliberately NOT {@see Transitions\CaseTypeReader}. That one answers
 * the lifecycle question, is injected into the transition engine, and belongs to
 * `status-transition-engine`. Adding seven term properties to it would have
 * coupled the term model to every transition.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\SystemOperation;
use OCP\IUserSession;

/**
 * The term declarations on a case type and on its phases.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class TermDeclarationReader {
	use SearchesObjects;

	/**
	 * The case type rows read in this request, by reader and id.
	 *
	 * A case create asks for the same case type's declarations several times
	 * (the deadline forecast, the term resolution, the binding), so the row is
	 * read once in a web request. The key carries the signed-in user and
	 * whether a system operation runs, so a reader never gets a row it could
	 * not read itself.
	 * Forgotten when the case type schema is written
	 * ({@see \OCA\Dossiq\Listener\RequestReadsForgetListener}).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $caseTypeRows = [];

	/**
	 * A translatable title or name as one string.
	 *
	 * @var LanguageMapText
	 */
	private readonly LanguageMapText $text;

	/**
	 * Says whether OpenRegister's system operation is running.
	 *
	 * @var SystemOperation
	 */
	private readonly SystemOperation $systemOperation;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param CaseTypeResolverInterface|null $types The statuses a derived case type inherits from its parent.
	 * @param IUserSession|null $userSession Who reads, so a kept row is only handed to the same reader.
	 * @param bool $keepsReads Keep case type rows for the rest of the request; off in a CLI process.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ?CaseTypeResolverInterface $types = null,
		private readonly ?IUserSession $userSession = null,
		private readonly bool $keepsReads = PHP_SAPI !== 'cli',
	) {
		$this->text = new LanguageMapText();
		$this->systemOperation = new SystemOperation();
	}//end __construct()

	/**
	 * Forget the case type rows kept in this request when their schema was written.
	 *
	 * @param string $schemaId The written schema's id; empty forgets everything.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function forgetSchema(string $schemaId): void {
		$schemaId   = trim($schemaId);
		$configured = (string)$this->settingsService->getConfigValue(key: 'case_type_schema');
		if ($schemaId === '' || $configured === '' || $configured === $schemaId) {
			$this->caseTypeRows = [];
		}
	}//end forgetSchema()

	/**
	 * Every term declaration on one case type.
	 *
	 * A case type that cannot be read declares nothing, and a term that is
	 * declared nowhere is simply not bound. That is not a silent failure: the
	 * statutory term still comes from the TermijnDefinitie, which refuses
	 * loudly when it is missing (REQ-TERM-001-A).
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array{leadTimeDays: int, fixedEndDate: string, plannedLeadTimeDays: int,
	 *               internalTargetDays: int, maxSuspensionDays: int, extensionPeriodDays: int,
	 *               statutoryWarningDays: int, plannedWarningDays: int, chainTermDays: int,
	 *               suspensionAllowed: bool, extensionAllowed: bool, statutoryTermDefinition: string}
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-case-type-can-pick-a-second-statutory-term-req-cmp-ct-03
	 */
	public function forCaseType(string $caseTypeId): array {
		$row = $this->caseTypeRow(caseTypeId: $caseTypeId);

		return [
			'leadTimeDays' => $this->days(value: ($row['processingDeadline'] ?? null)),
			'fixedEndDate' => $this->date(value: ($row['processingDeadlineDate'] ?? null)),
			'plannedLeadTimeDays' => $this->days(value: ($row['plannedLeadTime'] ?? null)),
			'internalTargetDays' => $this->days(value: ($row['internalTargetDays'] ?? null)),
			'maxSuspensionDays' => $this->days(value: ($row['maxSuspensionDays'] ?? null)),
			'extensionPeriodDays' => $this->days(value: ($row['extensionPeriod'] ?? null)),
			'statutoryWarningDays' => $this->days(value: ($row['statutoryWarningDays'] ?? null)),
			'plannedWarningDays' => $this->days(value: ($row['plannedWarningDays'] ?? null)),
			'chainTermDays' => $this->days(value: ($row['chainTermDays'] ?? null)),
			'suspensionAllowed' => $this->flag(value: ($row['suspensionAllowed'] ?? false)),
			'extensionAllowed' => $this->flag(value: ($row['extensionAllowed'] ?? false)),
			'statutoryTermDefinition' => trim((string)($row['statutoryTermDefinition'] ?? '')),
		];
	}//end forCaseType()

	/**
	 * The term declarations behind one case.
	 *
	 * A service that moves a deadline holds a term instance, and a term
	 * instance names a case rather than a case type. This walks the one hop so
	 * every such service reads the same declarations from the same place, and
	 * the reading of an ISO duration happens once.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed> The same shape {@see forCaseType()} answers.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	public function forCase(string $caseId): array {
		$context = $this->caseContext(caseId: $caseId);

		return $this->forCaseType(caseTypeId: $context['caseType']);
	}//end forCase()

	/**
	 * The case type and the phase one case is in.
	 *
	 * Both arrive as a uuid on the case, or as an expanded object when the
	 * store inlined the reference. One reader coerces both shapes, so every
	 * caller does not write the same three lines and one of them does not
	 * forget the inlined case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{caseType: string, status: string} The two references, empty when unreadable.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function caseContext(string $caseId): array {
		$case = $this->findRow(schemaKey: 'case_schema', id: $caseId);

		return [
			'caseType' => $this->reference(value: ($case['caseType'] ?? '')),
			'status' => $this->reference(value: ($case['status'] ?? '')),
		];
	}//end caseContext()

	/**
	 * The deadline rule as it was applied to one case.
	 *
	 * Read off the case, where CaseAnchoredDeadlineListener materialised it,
	 * so the case page shows the dates the list and the countdown read.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{opensAt: string, deadline: string, basis: array<int, array<string, mixed>>}
	 *         An empty basis when the case type declares no rule.
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	public function deadlineRuleOf(string $caseId): array {
		$case  = $this->findRow(schemaKey: 'case_schema', id: $caseId);
		$basis = ($case['deadlineBasis'] ?? []);
		if (is_array($basis) === false) {
			$basis = [];
		}

		return [
			'opensAt' => trim((string)($case['deadlineOpensAt'] ?? '')),
			'deadline' => trim((string)($case['deadline'] ?? '')),
			'basis' => array_values(array_filter($basis, 'is_array')),
		];
	}//end deadlineRuleOf()

	/**
	 * One reference, whether it arrived as a uuid or as an expanded object.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string The uuid, empty when there is none.
	 */
	private function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['@self']['id'] ?? ''));
		}

		return trim((string)$value);
	}//end reference()

	/**
	 * What one phase declares about its own clock.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return array{termDays: int, share: float, order: int, name: string}
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function forStatusType(string $statusTypeId): array {
		$row = $this->findRow(schemaKey: 'status_type_schema', id: $statusTypeId);

		return $this->phaseOf(row: $row);
	}//end forStatusType()

	/**
	 * The phases of a case type, in the order they run.
	 *
	 * Asked of the CHILD, because `statusType.caseType` is where the relation
	 * lives; a case type carries no list of its statuses.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<int, array{id: string, termDays: int, share: float, order: int, name: string}>
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function phasesOf(string $caseTypeId): array {
		$rows = $this->statusRowsOf(caseTypeId: $caseTypeId);

		$phases = [];
		foreach ($rows as $row) {
			$phase = $this->phaseOf(row: $row);
			$phase['id'] = (string)($row['id'] ?? ($row['uuid'] ?? ''));
			$phases[] = $phase;
		}//end foreach

		usort(
			$phases,
			static fn (array $a, array $b): int => ($a['order'] <=> $b['order'])
		);

		return $phases;
	}//end phasesOf()

	/**
	 * The status rows of one case type, unsorted.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<int, array<string, mixed>> The rows, empty when unreadable.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function statusRowsOf(string $caseTypeId): array {
		// A derived case type declares few or no statuses of its own and runs on
		// its parent's; only the resolver merges them.
		$effective = $this->types?->statusTypesFor(caseTypeId: $caseTypeId) ?? [];
		if ($effective !== []) {
			return $effective;
		}

		$source = $this->configuredSource(schemaKey: 'status_type_schema', id: $caseTypeId);
		if ($source === null) {
			return [];
		}

		[$objectService, $register, $schema] = $source;
		try {
			$filters = ['caseType' => $caseTypeId];
			return $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
		} catch (\Throwable $e) {
			// "This type declares no phases" and "we could not ask" are opposite
			// answers, and the first one silently gives every phase zero days.
			throw $this->unreadable(sentence: 'The phases of this case type could not be read, so its terms were not resolved.', previous: $e);
		}
	}//end statusRowsOf()

	/**
	 * The object service, register and one configured schema, when all are in hand.
	 *
	 * @param string $schemaKey The app-config key naming the schema.
	 * @param string $id        The id the caller will read by.
	 *
	 * @return array{0: object, 1: string, 2: string}|null Null when the service, the id, the register or the schema is missing.
	 */
	private function configuredSource(string $schemaKey, string $id): array|null {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null || $id === '') {
			return null;
		}

		$register = (string)$this->settingsService->getConfigValue(key: 'register');
		$schema = (string)$this->settingsService->getConfigValue(key: $schemaKey);
		if ($register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end configuredSource()

	/**
	 * The refusal for a case type whose declarations could not be read.
	 *
	 * @param string     $sentence What could not be read.
	 * @param \Throwable $previous Why.
	 *
	 * @return RefusedException
	 */
	private function unreadable(string $sentence, \Throwable $previous): RefusedException {
		return new RefusedException(
			rule: 'term-declarations-unreadable',
			sentence: $sentence,
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $previous,
		);
	}//end unreadable()

	/**
	 * One status row as a phase declaration.
	 *
	 * @param array<string, mixed> $row The statusType row.
	 *
	 * @return array{termDays: int, share: float, order: int, name: string}
	 */
	private function phaseOf(array $row): array {
		return [
			'termDays' => $this->days(value: ($row['phaseTermDays'] ?? null)),
			'share' => (float)($row['phaseTermShare'] ?? 0),
			'order' => (int)($row['order'] ?? 0),
			'name' => $this->text->textOf(value: ($row['name'] ?? null)),
		];
	}//end phaseOf()

	/**
	 * A declared length in days, whatever shape it was written in.
	 *
	 * Accepts a plain integer, a numeric string, and the ISO 8601 day, week and
	 * month durations ZGW writes (`P56D`, `P8W`, `P2M`). A month is 30 days
	 * here, which is what `standardDurationDays` already assumes and is the
	 * only reading that keeps one number in one place. Anything else reads as
	 * zero, which means "not declared" everywhere this is used.
	 *
	 * @param mixed $value The raw declaration.
	 *
	 * @return int The length in days, 0 when nothing is declared.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function days(mixed $value): int {
		if (is_int($value) === true) {
			return max(0, $value);
		}

		if (is_float($value) === true) {
			return max(0, (int)$value);
		}

		$text = trim((string)($value ?? ''));
		if ($text === '') {
			return 0;
		}

		if (ctype_digit($text) === true) {
			return (int)$text;
		}

		$matched = preg_match('/^P(?:(\d+)M)?(?:(\d+)W)?(?:(\d+)D)?$/', strtoupper($text), $parts);
		if ($matched !== 1) {
			return 0;
		}

		$months = (int)($parts[1] ?? 0);
		$weeks = (int)($parts[2] ?? 0);
		$days = (int)($parts[3] ?? 0);

		return (($months * 30) + ($weeks * 7) + $days);
	}//end days()

	/**
	 * A declared calendar date, or the empty string.
	 *
	 * @param mixed $value The raw declaration.
	 *
	 * @return string `Y-m-d`, empty when nothing usable is declared.
	 */
	private function date(mixed $value): string {
		$text = trim((string)($value ?? ''));
		if (preg_match('/^\d{4}-\d{2}-\d{2}/', $text) !== 1) {
			return '';
		}

		return substr($text, 0, 10);
	}//end date()

	/**
	 * Coerce a JSON-shaped boolean.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return bool True only for the values that mean true.
	 */
	private function flag(mixed $value): bool {
		return in_array($value, [true, 1, '1', 'true'], true);
	}//end flag()

	/**
	 * One case type row, read once per reader in this request.
	 *
	 * A refused read is not kept: it throws, as {@see findRow()} does. A miss
	 * is not kept either, and a CLI process keeps nothing.
	 *
	 * @param string $caseTypeId The case type UUID.
	 *
	 * @return array<string, mixed> The row, empty when unresolvable.
	 */
	private function caseTypeRow(string $caseTypeId): array {
		$key = $this->readerKey().'|'.$caseTypeId;
		if (array_key_exists($key, $this->caseTypeRows) === true) {
			return $this->caseTypeRows[$key];
		}

		// Stored values: every declaration read here is a duration, a date, a
		// number, a flag or a uuid, none of which the render changes.
		$row = $this->findStoredRow(schemaKey: 'case_type_schema', id: $caseTypeId);
		// A CLI process (cron, occ) runs for minutes and sees other processes'
		// writes, and a miss may be created later in the same run: neither is kept.
		if ($row !== [] && $this->keepsReads === true) {
			$this->caseTypeRows[$key] = $row;
		}

		return $row;
	}//end caseTypeRow()

	/**
	 * Who reads: the signed-in user and whether a system operation runs.
	 *
	 * @return string The reader's key.
	 */
	private function readerKey(): string {
		$uid = (string)($this->userSession?->getUser()?->getUID() ?? '');
		$system = '0';
		if ($this->systemOperation->isActive() === true) {
			$system = '1';
		}

		return $uid.'|'.$system;
	}//end readerKey()

	/**
	 * Read one row of a configured schema by id, rendered.
	 *
	 * @param string $schemaKey The app-config key naming the schema.
	 * @param string $id The row's UUID.
	 *
	 * @return array<string, mixed> The row, empty when unresolvable.
	 */
	private function findRow(string $schemaKey, string $id): array {
		return $this->readRow(
			schemaKey: $schemaKey,
			id: $id,
			finder: fn (object $service, int|string $register, int|string $schema): ?array => $this->findObjectAsArray(
				objectService: $service,
				register: $register,
				schema: $schema,
				id: $id
			),
		);
	}//end findRow()

	/**
	 * Read one row without OpenRegister's render.
	 *
	 * @param string $schemaKey The app-config key naming the schema.
	 * @param string $id The row's UUID.
	 *
	 * @return array<string, mixed> The stored row, empty when unresolvable.
	 */
	private function findStoredRow(string $schemaKey, string $id): array {
		return $this->readRow(
			schemaKey: $schemaKey,
			id: $id,
			finder: fn (object $service, int|string $register, int|string $schema): ?array => $this->findStoredObjectAsArray(
				objectService: $service,
				register: $register,
				schema: $schema,
				id: $id
			),
		);
	}//end findStoredRow()

	/**
	 * Read one row through a finder.
	 *
	 * @param string $schemaKey The app-config key naming the schema.
	 * @param string $id The row's UUID.
	 * @param callable $finder Receives the object service, register and schema; returns the row or null.
	 *
	 * @return array<string, mixed> The row, empty when unresolvable.
	 */
	private function readRow(string $schemaKey, string $id, callable $finder): array {
		$source = $this->configuredSource(schemaKey: $schemaKey, id: $id);
		if ($source === null) {
			return [];
		}

		[$objectService, $register, $schema] = $source;
		try {
			$row = $finder($objectService, $register, $schema);
		} catch (\Throwable $e) {
			// A row that is not there comes back as null from the finder, which
			// is a read miss and an ordinary answer. Reaching this catch means
			// the store could not be asked, and answering "declares nothing"
			// to that would let an unreadable case type allow every suspension.
			throw $this->unreadable(sentence: 'This case type could not be read, so its terms were not resolved.', previous: $e);
		}

		return ($row ?? []);
	}//end readRow()
}//end class
