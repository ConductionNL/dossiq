<?php

/**
 * CaseRelatedFacts
 *
 * The lines a case type declares above a case's related cases: what the case is
 * about, and how many other cases of its type this year share one of its fields.
 *
 * @category  Service
 * @package   OCA\Dossiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\TranslatedText;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Reads a case type's `relatedFacts` against one case.
 *
 * Each declared fact is one of two kinds:
 * - `{ field, note? }`: the case's own value of that field (a case property or a
 *   case field) as the line, the note under it ("Melding 2026-1187, waar de
 *   klacht over gaat");
 * - `{ countSameField, text: { one, other } }`: how many OTHER cases of the same
 *   case type started this calendar year hold the same value of that field
 *   ("3 eerdere klachten dit jaar over dezelfde afdeling"); none writes no line.
 *
 * A fact whose value the case does not hold writes no line. Texts are language
 * maps, read in the reader's language; `{count}` is the count.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/complaint-management/spec.md
 */
class CaseRelatedFacts {
	use SearchesObjects;

	/**
	 * How many cases of the type are read to count; a type with more this year is counted over these.
	 */
	private const COUNT_WINDOW = 1000;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Reaches OpenRegister and the configured schemas.
	 * @param TranslatedText  $text            Reads a language map in the reader's language.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly TranslatedText $text,
	) {
	}//end __construct()

	/**
	 * The fact lines of a case, as `{ title, meta }` rows, in the order its type declares them.
	 *
	 * @param string $caseId The case, already guarded for reading.
	 *
	 * @return array<int, array{title: string, meta: string}> The rows; none when the type declares none.
	 *
	 * @throws \Throwable When OpenRegister cannot read the case, its type or the cases counted.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public function describe(string $caseId): array {
		$objects = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objects === null || $register === '') {
			return [];
		}

		$case = $this->read(objects: $objects, register: $register, key: 'case_schema', id: $caseId);
		$typeId = (string)($case['caseType'] ?? '');
		$type = $this->read(objects: $objects, register: $register, key: 'case_type_schema', id: $typeId);
		$declared = $type['relatedFacts'] ?? [];
		if ($case === [] || is_array($declared) === false || $declared === []) {
			return [];
		}

		return $this->factRows(
			declared: $declared,
			case: $case,
			peers: fn (): array => $this->peers(objects: $objects, register: $register, typeId: $typeId)
		);
	}//end describe()

	/**
	 * The rows of a type's declared facts; a fact that is no array, or that has nothing to say, gives none.
	 *
	 * @param array<int|string, mixed> $declared The type's declared facts.
	 * @param array<string, mixed>     $case     The case.
	 * @param \Closure                $peers    Reads the cases of the same type, once, when a fact asks.
	 *
	 * @return array<int, array{title: string, meta: string}>
	 */
	private function factRows(array $declared, array $case, \Closure $peers): array {
		$rows = [];
		foreach ($declared as $fact) {
			if (is_array($fact) === false) {
				continue;
			}

			$row = $this->factRow(fact: $fact, case: $case, peers: $peers);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end factRows()

	/**
	 * One declared fact as a row, or null when the case gives it nothing to say.
	 *
	 * @param array<string, mixed>                   $fact  The declared fact.
	 * @param array<string, mixed>                   $case  The case.
	 * @param callable(): array<int, array<string, mixed>> $peers The cases of the same type, read once when a count needs them.
	 *
	 * @return array{title: string, meta: string}|null The row.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public function factRow(array $fact, array $case, callable $peers): ?array {
		if (is_string($fact['field'] ?? null) === true) {
			return $this->fieldRow(fact: $fact, case: $case);
		}

		if (is_string($fact['countSameField'] ?? null) === true) {
			return $this->countRow(fact: $fact, case: $case, peers: $peers);
		}

		return null;
	}//end factRow()

	/**
	 * The row of a fact that shows one field of the case, or null when the field is empty.
	 *
	 * @param array<string, mixed> $fact The declared fact.
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, string>|null The row, or null.
	 */
	private function fieldRow(array $fact, array $case): ?array {
		$value = self::valueOf(case: $case, name: $fact['field']);
		if ($value === '') {
			return null;
		}

		return ['title' => $value, 'meta' => $this->text->forReader(value: ($fact['note'] ?? ''))];
	}//end fieldRow()

	/**
	 * The row of a fact that counts the cases sharing a field, or null when none do or the wording is empty.
	 *
	 * @param array<string, mixed> $fact  The declared fact.
	 * @param array<string, mixed> $case  The case.
	 * @param callable             $peers Gives the other cases.
	 *
	 * @return array<string, string>|null The row, or null.
	 */
	private function countRow(array $fact, array $case, callable $peers): ?array {
		$count = self::countSame(case: $case, field: $fact['countSameField'], peers: $peers(), year: (int)date('Y'));
		if ($count === 0) {
			return null;
		}

		$title = str_replace('{count}', (string)$count, $this->text->forReader(value: self::countForm(fact: $fact, count: $count)));
		if ($title === '') {
			return null;
		}

		return ['title' => $title, 'meta' => ''];
	}//end countRow()

	/**
	 * How many other cases started in the given year hold the case's value of a field.
	 *
	 * @param array<string, mixed>             $case  The case.
	 * @param string                           $field The field compared.
	 * @param array<int, array<string, mixed>> $peers The cases of the same type.
	 * @param int                              $year  The calendar year counted.
	 *
	 * @return int The count; 0 when the case holds no value of the field.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public static function countSame(array $case, string $field, array $peers, int $year): int {
		$own = self::valueOf(case: $case, name: $field);
		if ($own === '') {
			return 0;
		}

		$caseId = (string)($case['id'] ?? '');
		$count = 0;
		foreach ($peers as $peer) {
			if ((string)($peer['id'] ?? '') === $caseId || self::startYear(case: $peer) !== $year) {
				continue;
			}

			if (self::valueOf(case: $peer, name: $field) === $own) {
				$count++;
			}
		}

		return $count;
	}//end countSame()

	/**
	 * A case's value of a field as text: a case property by that name, else the case field.
	 *
	 * @param array<string, mixed> $case The case.
	 * @param string               $name The property or field name.
	 *
	 * @return string The value, trimmed; '' when it holds none or a non-scalar.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public static function valueOf(array $case, string $name): string {
		$value = self::storedValue(stored: ($case['properties'] ?? []), name: $name);

		$value = ($value ?? ($case[$name] ?? null));

		if (is_string($value) === false && is_int($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end valueOf()

	/**
	 * The value stored under a name, in either the list-of-entries or the keyed shape.
	 *
	 * @param mixed  $stored The stored properties.
	 * @param string $name   The property's name.
	 *
	 * @return mixed The value, or null when none is stored.
	 */
	private static function storedValue(mixed $stored, string $name): mixed {
		if (is_array($stored) === false) {
			return null;
		}

		if (array_is_list($stored) === false) {
			return ($stored[$name] ?? null);
		}

		return self::listedValue(entries: $stored, name: $name);
	}//end storedValue()

	/**
	 * The value of the entry with the given name in a list of `{name, value}` entries.
	 *
	 * @param array<int, mixed> $entries The entries.
	 * @param string            $name    The property's name.
	 *
	 * @return mixed The value, or null when no entry has that name.
	 */
	private static function listedValue(array $entries, string $name): mixed {
		foreach ($entries as $entry) {
			if (is_array($entry) === true && ($entry['name'] ?? null) === $name) {
				return ($entry['value'] ?? null);
			}
		}

		return null;
	}//end listedValue()

	/**
	 * The text form for a count: `one` for 1 when declared, else `other`.
	 *
	 * @param array<string, mixed> $fact  The declared count fact.
	 * @param int                  $count The count.
	 *
	 * @return mixed The form, a language map or a string; '' when none is declared.
	 */
	private static function countForm(array $fact, int $count): mixed {
		$forms = $fact['text'] ?? [];
		if (is_array($forms) === false) {
			return '';
		}

		if ($count === 1 && isset($forms['one']) === true) {
			return $forms['one'];
		}

		return ($forms['other'] ?? '');
	}//end countForm()

	/**
	 * The year a case started: its start date, else when it was created; 0 when neither reads.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return int The year.
	 */
	private static function startYear(array $case): int {
		$date = (string)($case['startDate'] ?? ($case['@self']['created'] ?? ''));

		if (preg_match('/^(\d{4})-/', $date, $match) !== 1) {
			return 0;
		}

		return (int)$match[1];
	}//end startYear()

	/**
	 * The cases of a case type, as the caller may read them.
	 *
	 * @param object $objects  The OpenRegister object service.
	 * @param string $register The register.
	 * @param string $typeId   The case type.
	 *
	 * @return array<int, array<string, mixed>> The cases.
	 */
	private function peers(object $objects, string $register, string $typeId): array {
		$schema = $this->settingsService->getConfigValue('case_schema');
		if ($schema === '' || $typeId === '') {
			return [];
		}

		return $this->searchObjectsAsArrays(
			objectService: $objects,
			register: $register,
			schema: $schema,
			filters: ['caseType' => $typeId, '_limit' => self::COUNT_WINDOW],
		);
	}//end peers()

	/**
	 * One object by id as an array, or [] when it cannot be read.
	 *
	 * @param object $objects  The OpenRegister object service.
	 * @param string $register The register.
	 * @param string $key      The config key of its schema.
	 * @param string $id       The object id.
	 *
	 * @return array<string, mixed> The object; [] for no id or schema.
	 */
	private function read(object $objects, string $register, string $key, string $id): array {
		$schema = $this->settingsService->getConfigValue($key);
		if ($schema === '' || $id === '') {
			return [];
		}

		$found = $objects->find($id, new ObjectFindOptions(register: $register, schema: $schema));

		if (is_object($found) === true && method_exists($found, 'jsonSerialize') === true) {
			$found = $found->jsonSerialize();
		}

		if (is_array($found) === false) {
			return [];
		}

		return $found;
	}//end read()
}//end class
