<?php

/**
 * The case type's own rules, read as booleans.
 *
 * A case type says whether its cases may be suspended, whether their term may
 * be extended and by how long, and which status a case of that type starts in.
 * Every one of those is a flag on a row in OpenRegister, and every caller that
 * reads them by hand ends up writing the same defensive coercion, because a
 * boolean that travelled through JSON arrives as `true`, `"true"` or `1`
 * depending on who wrote it.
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

use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\SerialisedResult;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Override;
/**
 * Reads a case type's lifecycle rules and its statuses.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseTypeReader implements CaseTypeReaderInterface {

	/**
	 * A row as the request reads it: each translatable field in the request's language.
	 */
	private const VIEW_RENDERED = 'rendered';

	/**
	 * A row as stored: every language of a translatable field kept.
	 */
	private const VIEW_STORED = 'stored';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister + config.
	 * @param LanguageMapText $text A translatable title or name as one string.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LanguageMapText $text = new LanguageMapText(),
	) {
	}//end __construct()

	/**
	 * The lifecycle rules of one case type.
	 *
	 * A case type that cannot be read allows nothing, which is the safe
	 * reading: an unreadable rule is not permission.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array{suspensionAllowed: bool, extensionAllowed: bool, extensionPeriod: string,
	 *               maxExtensions: int|null, initialStatus: string, title: string,
	 *               entryRequirements: array<string, mixed>}
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function read(string $caseTypeId): array {
		$row = $this->findRow(schemaKey: 'case_type_schema', id: $caseTypeId);

		return [
			'suspensionAllowed' => $this->flag(value: ($row['suspensionAllowed'] ?? false)),
			'extensionAllowed' => $this->flag(value: ($row['extensionAllowed'] ?? false)),
			'extensionPeriod' => (string)($row['extensionPeriod'] ?? ''),
			'maxExtensions' => $this->limit(value: ($row['maxExtensions'] ?? null)),
			'initialStatus' => (string)($row['initialStatus'] ?? ''),
			'title' => $this->text->textOf(value: ($row['title'] ?? ($row['name'] ?? null))),
			// What each status requires before a case enters it, projected from the case type's rules.
			'entryRequirements' => (array)($row['entryRequirements'] ?? []),
		];
	}//end read()

	/**
	 * How often a term may be extended, or null when the case type states no limit.
	 *
	 * Anything that is not a whole number above zero is no limit: an empty
	 * field must not read as "never", which `extensionAllowed` already says.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/term-extension-limit/spec.md#requirement-a-case-type-states-how-often-its-term-may-be-extended-req-tel-001
	 */
	private function limit(mixed $value): ?int {
		if (is_numeric($value) === false || (int)$value < 1) {
			return null;
		}

		return (int)$value;
	}//end limit()

	/**
	 * The payment rule one case type declares, or null when it declares none.
	 *
	 * Kept apart from {@see read()} on purpose. That method answers a fixed
	 * shape the transition engine reads on every move, and widening it would
	 * make every caller carry a field almost none of them asks about. This one
	 * is asked only where money is the question.
	 *
	 * A case type nobody can read answers null, which {@see UnpaidCaseGate}
	 * reads as "no payment rule". That is the additive reading and it is
	 * deliberate: this rule only ever ADDS a refusal, so an unreadable case
	 * type must leave the app behaving as it did before the rule existed,
	 * rather than stopping every melding on the instance.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array{paymentRequiredBeforeHandling: bool}|null The rule, or null.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
	 */
	#[Override]
	public function paymentRule(string $caseTypeId): ?array {
		if ($caseTypeId === '') {
			return null;
		}

		$row = $this->findRow(schemaKey: 'case_type_schema', id: $caseTypeId);
		if ($row === []) {
			return null;
		}

		return [
			'paymentRequiredBeforeHandling' => $this->flag(value: ($row['paymentRequiredBeforeHandling'] ?? false)),
		];
	}//end paymentRule()

	/**
	 * Whether a statusType closes the case it is on.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return bool True when the statusType carries isFinal.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function isFinalStatus(string $statusTypeId): bool {
		$row = $this->findRow(schemaKey: 'status_type_schema', id: $statusTypeId);

		return $this->flag(value: ($row['isFinal'] ?? false));
	}//end isFinalStatus()

	/**
	 * What a status says to the applicant, per language the statusType carries.
	 *
	 * `publicLabel` and `name` are `translatable`, so the stored row holds
	 * them as language maps (`{"nl": "In behandeling", "en": "In progress"}`).
	 * When the status declares a public label, only its languages count: the
	 * name is written for a handler, and a public label in Dutch alone must
	 * not let the English page show the internal name. Without a public label
	 * the name's languages count, the fallback `statusPublicLabel` applies.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return array<string, string> Language code => label; empty when the status keeps one language only.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function statusPublicLabels(string $statusTypeId): array {
		// Unrendered: a rendered read resolves each translatable field to the
		// request's language, and this needs every language the row holds.
		$row = $this->findRow(schemaKey: 'status_type_schema', id: $statusTypeId, view: self::VIEW_STORED);
		$public = $this->textsByLanguage(value: ($row['publicLabel'] ?? null));
		if ($public !== [] || (is_string(($row['publicLabel'] ?? null)) === true && trim($row['publicLabel']) !== '')) {
			return $public;
		}

		return $this->textsByLanguage(value: ($row['name'] ?? null));
	}//end statusPublicLabels()

	/**
	 * What a status is told to mean to the applicant, per language its public
	 * description carries; never the handler's `description`.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return array<string, string> Language code => description; empty when it keeps one language only.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function statusPublicDescriptions(string $statusTypeId): array {
		$row = $this->findRow(schemaKey: 'status_type_schema', id: $statusTypeId, view: self::VIEW_STORED);

		return $this->textsByLanguage(value: ($row['publicDescription'] ?? null));
	}//end statusPublicDescriptions()

	/**
	 * The non-empty texts of a language map, by language.
	 *
	 * @param mixed $value A language map, or anything else.
	 *
	 * @return array<string, string> Language code => text.
	 */
	private function textsByLanguage(mixed $value): array {
		$texts = [];
		if (is_array($value) === false) {
			return $texts;
		}

		foreach ($value as $language => $text) {
			if (is_string($language) === true && is_string($text) === true && trim($text) !== '') {
				$texts[$language] = trim($text);
			}
		}

		return $texts;
	}//end textsByLanguage()

	/**
	 * Whether a statusType belongs to a case type.
	 *
	 * Asked of the CHILD, because `statusType.caseType` is where the relation
	 * actually lives; the case type carries no list of its statuses.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return bool True when the statusType names this case type as its parent.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function statusBelongsTo(string $statusTypeId, string $caseTypeId): bool {
		if ($statusTypeId === '' || $caseTypeId === '') {
			return false;
		}

		$row = $this->findRow(schemaKey: 'status_type_schema', id: $statusTypeId);
		$parent = ($row['caseType'] ?? '');
		if (is_array($parent) === true) {
			$parent = ($parent['id'] ?? ($parent['@self']['id'] ?? ''));
		}

		return (string)$parent === $caseTypeId;
	}//end statusBelongsTo()

	/**
	 * Coerce a JSON-shaped boolean.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return bool True only for the values that mean true.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function flag(mixed $value): bool {
		return in_array($value, [true, 1, '1', 'true'], true);
	}//end flag()

	/**
	 * Read one row of a configured schema by id.
	 *
	 * A rendered and a stored read are two views, not a flag: the view is named
	 * (`VIEW_RENDERED`, `VIEW_STORED`).
	 *
	 * @param string $schemaKey The app-config key naming the schema.
	 * @param string $id        The row's UUID.
	 * @param string $view      `VIEW_STORED` reads the row as stored, every language of a translatable field kept.
	 *
	 * @return array<string, mixed> The row, empty when unresolvable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function findRow(string $schemaKey, string $id, string $view=self::VIEW_RENDERED): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null || $id === '') {
			return [];
		}

		$options = $this->findOptions(schemaKey: $schemaKey, view: $view);
		if ($options === null) {
			return [];
		}

		try {
			return $this->toArray(value: $objectService->find($id, $options));
		} catch (\Throwable $e) {
			return [];
		}
	}//end findRow()

	/**
	 * The find options for a configured schema; null when the register or the schema is not configured.
	 *
	 * @param string $schemaKey The config key that holds the schema.
	 * @param string $view      VIEW_RENDERED or VIEW_STORED.
	 *
	 * @return ObjectFindOptions|null
	 */
	private function findOptions(string $schemaKey, string $view): ?ObjectFindOptions {
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: $schemaKey);
		if ($register === '' || $schema === '') {
			return null;
		}

		return new ObjectFindOptions(register: $register, schema: $schema, render: $view === self::VIEW_RENDERED);
	}//end findOptions()

	/**
	 * Coerce an ObjectService result to an array.
	 *
	 * @param mixed $value The raw result.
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
