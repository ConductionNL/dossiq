<?php

/**
 * The result half of a closing transition.
 *
 * Kept apart from CaseStatusStore on purpose. The store owns the case, its
 * status records and their history; this owns one question — "what came of
 * the case" — and the three rows it takes to answer it (the statusType that
 * says the case is closing, the resultType the handler picked, and the
 * `result` row written between them). Folding it into the store would have
 * pushed that class past the public-method and complexity ceilings for a
 * concern it does not share.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseResultWriterInterface;
use OCA\Dossiq\Service\Archival\ArchivalNominationDeriver;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;
use Override;

/**
 * Reads whether a status closes a case, and writes the result it closes with.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseResultWriter implements CaseResultWriterInterface {

	/**
	 * Constructor.
	 *
	 * @param SettingsService  $settingsService  Bridge to OpenRegister + config.
	 * @param CaseTypeResolver $caseTypeResolver The effective blueprint, so a child type
	 *                                          closes with its parent's result types.
	 * @param ArchivalNominationDeriver $archivalDeriver The zrc-021 derivation, shared
	 *                                          with the ZGW API closing path.
	 * @param LanguageMapText $text A translatable title or name as one string.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseTypeResolver $caseTypeResolver,
		private readonly ArchivalNominationDeriver $archivalDeriver,
		private readonly LanguageMapText $text = new LanguageMapText(),
	) {
	}//end __construct()

	/**
	 * Answer whether a statusType is a terminal one.
	 *
	 * A statusType that cannot be read answers false. The asymmetry is
	 * deliberate: a false negative only means the result question goes
	 * unasked, while a false positive would refuse an ordinary transition on
	 * a row nobody could read.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return bool True when the statusType carries isFinal.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function isFinalStatus(string $statusTypeId): bool {
		$statusType = $this->findRow(schemaKey: 'status_type_schema', id: $statusTypeId);
		$flag = ($statusType['isFinal'] ?? false);

		return in_array($flag, [true, 1, '1', 'true'], true);
	}//end isFinalStatus()

	/**
	 * Resolve the `result` reference a closing transition writes onto a case.
	 *
	 * Returns null when nothing is to be written: the case type declares no
	 * result types, so there is no question to ask. Refuses when it declares
	 * some and the caller picked none — a case that closes with an unanswered
	 * result is one no archivist, citizen or WOO request can read later — and
	 * when the caller named a result that is not one of the case type's own.
	 *
	 * @param string $caseId Case UUID.
	 * @param string $caseTypeId The case's caseType UUID.
	 * @param string|null $resultTypeId The resultType the handler picked.
	 *
	 * @return string|null The written result's UUID, or null when none is needed.
	 *
	 * @throws RefusedException When a result is required and none was given, or
	 *                          the given one is not one of the case type's results.
	 * @throws RuntimeException When the result row cannot be written.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function resolveClosingResult(string $caseId, string $caseTypeId, ?string $resultTypeId): ?string {
		if ($resultTypeId === null || $resultTypeId === '') {
			$this->assertNoResultTypes(caseTypeId: $caseTypeId);
			return null;
		}

		$this->assertKnownResult(caseTypeId: $caseTypeId, resultTypeId: $resultTypeId);

		return $this->writtenResultId(caseId: $caseId, resultTypeId: $resultTypeId);
	}//end resolveClosingResult()

	/**
	 * Refuse closing without a result when the case type has results to pick from.
	 *
	 * @param string $caseTypeId The case type uuid.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the case type has results.
	 */
	private function assertNoResultTypes(string $caseTypeId): void {
		if ($this->listResultTypeIds(caseTypeId: $caseTypeId) === []) {
			return;
		}

		throw new RefusedException(
			rule: 'result-type-required',
			sentence: 'Pick a result before closing this case.',
			status: RefusedException::STATUS_UNPROCESSABLE,
		);
	}//end assertNoResultTypes()

	/**
	 * Refuse a result that is not one of the case type's results.
	 *
	 * @param string $caseTypeId   The case type uuid.
	 * @param string $resultTypeId The picked result type uuid.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the result is not the case type's.
	 */
	private function assertKnownResult(string $caseTypeId, string $resultTypeId): void {
		// A value that is not one of the case type's results is the handler's
		// mistake, not the store's: written through, it fails the result
		// schema's uuid format and the handler reads a 500.
		if (in_array($resultTypeId, $this->listResultTypeIds(caseTypeId: $caseTypeId), true) === false) {
			throw new RefusedException(
				rule: 'result-type-unknown',
				sentence: 'Pick one of the results this case type can close with.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}
	}//end assertKnownResult()

	/**
	 * Write the case's result and answer its id.
	 *
	 * @param string $caseId       The case uuid.
	 * @param string $resultTypeId The picked result type uuid.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the result was not written.
	 */
	private function writtenResultId(string $caseId, string $resultTypeId): string {
		$result = $this->writeResult(caseId: $caseId, resultTypeId: $resultTypeId);
		$resultId = (string)($result['id'] ?? ($result['@self']['id'] ?? ''));
		if ($resultId === '') {
			throw new RuntimeException('result_not_written');
		}

		return $resultId;
	}//end writtenResultId()

	/**
	 * The archival future a closing case takes from its result type.
	 *
	 * Delegates to {@see ArchivalNominationDeriver}, which is also what the ZGW
	 * API path calls. That is the whole point of the method existing: the two
	 * closing routes used to disagree, because zrc-021 lived on `ZrcController`
	 * and the in-app route had no archival logic at all. A case closed at the
	 * desk was left with no nomination and no destruction date, and nothing in
	 * the record afterwards said which route it had gone through.
	 *
	 * Returns only the keys it could establish, so the caller merges. Nothing
	 * here destroys or schedules a destruction: retention and destruction are
	 * OpenRegister's, declared as `x-openregister-archival` on the case schema
	 * (ADR-022). This records what the case is nominated FOR, which is the
	 * field a ZGW consumer reads off the zaak.
	 *
	 * @param array<string, mixed> $case The case payload about to be saved.
	 * @param string $resultTypeId The resultType the handler picked.
	 * @param string $endDate The case's end date (Y-m-d).
	 *
	 * @return array<string, string|null> `archiveNomination` and/or `archiveActionDate`.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function archivalFuture(array $case, string $resultTypeId, string $endDate): array {
		return $this->archivalDeriver->derive(
			case: $case,
			resultTypeId: $resultTypeId,
			endDate: $endDate,
		);
	}//end archivalFuture()

	/**
	 * The result types a case of this type can close with, as a picker reads them.
	 *
	 * The same list `resolveClosingResult()` refuses against, read through the
	 * same resolver, so a picker offering these can never offer a result the
	 * close then refuses, nor miss one a parent case type contributes.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<int, array{id: string, name: string}> The choices, empty when none or unreadable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function resultTypeChoices(string $caseTypeId): array {
		$choices = [];
		foreach ($this->caseTypeResolver->resultTypesFor(caseTypeId: $caseTypeId) as $row) {
			$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			if ($id === '') {
				continue;
			}

			$name = $this->text->textOf(value: ($row['name'] ?? ($row['title'] ?? null)));
			if ($name === '') {
				$name = $id;
			}

			$choices[] = ['id' => $id, 'name' => $name];
		}

		return $choices;
	}//end resultTypeChoices()

	/**
	 * List the result type UUIDs a case type offers.
	 *
	 * 🔴 THROUGH THE RESOLVER. Asking the store for `resultType where caseType
	 * = X` answers with the type's OWN rows, so a child type that derives its
	 * results from a parent declared none — and a closing transition on a case
	 * of that type wrote no result at all, silently, which is exactly the
	 * unanswered result this class exists to prevent.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<int, string> The result type UUIDs, empty when none or unreadable.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function listResultTypeIds(string $caseTypeId): array {
		$ids = [];
		foreach ($this->caseTypeResolver->resultTypesFor(caseTypeId: $caseTypeId) as $row) {
			$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			if ($id !== '') {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end listResultTypeIds()

	/**
	 * Write the `result` row itself.
	 *
	 * @param string $caseId Case UUID.
	 * @param string $resultTypeId The chosen resultType UUID.
	 *
	 * @return array<string, mixed> The written result row.
	 *
	 * @throws RuntimeException When OpenRegister or the result schema is unavailable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function writeResult(string $caseId, string $resultTypeId): array {
		$context = $this->resolveContext(schemaKey: 'result_schema');
		if ($context === null) {
			throw new RuntimeException('result_schema_not_configured');
		}

		$payload = ['case' => $caseId, 'resultType' => $resultTypeId, 'name' => $this->lookupResultTypeName(resultTypeId: $resultTypeId)];
		$target = new ObjectFindTarget(register: $context['register'], schema: $context['schema']);
		$saved = $context['objectService']->saveObject(object: $payload, options: new ObjectSaveOptions(target: $target));

		return $this->toArray(value: $saved);
	}//end writeResult()

	/**
	 * The result type's own name, so the result row reads as a word.
	 *
	 * @param string $resultTypeId ResultType UUID.
	 *
	 * @return string The name, or the id when it cannot be resolved.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function lookupResultTypeName(string $resultTypeId): string {
		$row = $this->findRow(schemaKey: 'result_type_schema', id: $resultTypeId);
		$name = $this->text->textOf(value: ($row['name'] ?? ($row['title'] ?? null)));
		if ($name === '') {
			return $resultTypeId;
		}

		return $name;
	}//end lookupResultTypeName()

	/**
	 * Read one row of a configured schema by id.
	 *
	 * @param string $schemaKey The app-config key naming the schema.
	 * @param string $id The row's UUID.
	 *
	 * @return array<string, mixed> The row, empty when unresolvable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function findRow(string $schemaKey, string $id): array {
		$context = $this->resolveContext(schemaKey: $schemaKey);
		if ($context === null || $id === '') {
			return [];
		}

		try {
			return $this->toArray(
				value: $context['objectService']->find($id, new ObjectFindOptions(register: $context['register'], schema: $context['schema'])),
			);
		} catch (\Throwable $e) {
			return [];
		}
	}//end findRow()

	/**
	 * The object service plus the register/schema pair a read or write needs.
	 *
	 * @param string $schemaKey The app-config key naming the schema.
	 *
	 * @return array{objectService: mixed, register: string, schema: string}|null
	 *         The context, or null when OpenRegister or the schema is unconfigured.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function resolveContext(string $schemaKey): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: $schemaKey);
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end resolveContext()

	/**
	 * Coerce ObjectService results to an array.
	 *
	 * @param mixed $value Raw result.
	 *
	 * @return array<string, mixed> The coerced array, empty when uncoercible.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function toArray(mixed $value): array {
		return (new SerialisedResult())->arrayOf(value: $value);
	}//end toArray()
}//end class
