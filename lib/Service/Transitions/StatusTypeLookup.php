<?php

/**
 * Both directions of "which status is this?".
 *
 * A status has two identities: the uuid the case stores, and the name a person
 * reads. Code needs to go both ways — a detail panel turns the id into a name,
 * and a SHIPPED flow can only carry the name, because statusType uuids are
 * minted per installation.
 *
 * They live together because they are one question asked from two sides, and
 * because keeping them apart is how the two ends of it drift: this class reads
 * `statusTypes` and its older spelling `statusses` in ONE place, so a case type
 * whose statuses resolve in one direction cannot silently fail in the other.
 *
 * Split out of {@see CaseStatusStore} when adding the name→id direction pushed
 * that class past its complexity ceiling. The store still exposes
 * `lookupStatusName()` and delegates here, so no caller moved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Kernel\Contracts\CaseTypeStoreInterface;
use OCA\Dossiq\Kernel\Contracts\StatusTypeLookupInterface;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\TranslatedText;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Override;
use Throwable;

/**
 * Resolves a statusType by id or by name within a case type.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class StatusTypeLookup implements StatusTypeLookupInterface {
	/**
	 * The settings key naming the statusType schema.
	 */
	private const SCHEMA_KEY = 'status_type_schema';

	/**
	 * A read that resolves the translatable fields.
	 */
	private const VIEW_RENDERED = 'rendered';

	/**
	 * A read that keeps the translatable fields keyed by language.
	 */
	private const VIEW_STORED = 'stored';

	/**
	 * The status types read in this request, by view and id.
	 *
	 * Dropped on any object change ({@see \OCA\Dossiq\Listener\RequestReadsForgetListener}).
	 *
	 * @var array<string, array>
	 */
	private array $kept = [];

	/**
	 * Constructor.
	 *
	 * @param SettingsService  $settingsService   Resolves the object service and configured schemas.
	 * @param CaseTypeResolver $caseTypeResolver  The effective blueprint, so a child type's
	 *                                            inherited statuses are found too.
	 * @param LanguageMapText $text A translatable title or name as one string.
	 * @param TranslatedText  $reader A translatable name in the reader's language.
	 * @param CaseTypeStoreInterface|null $store The store the resolver reads through, forgotten with this class's reads.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseTypeResolver $caseTypeResolver,
		private readonly LanguageMapText $text = new LanguageMapText(),
		private readonly TranslatedText $reader = new TranslatedText(),
		private readonly ?CaseTypeStoreInterface $store = null,
	) {
	}//end __construct()

	/**
	 * A statusType's human-readable name, in the reader's language.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return string The name, or the empty string when unresolvable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function nameFor(string $statusTypeId): string {
		$statusType = $this->storedRowFor(statusTypeId: $statusTypeId);

		return $this->reader->forReader(value: ($statusType['name'] ?? ($statusType['title'] ?? null)));
	}//end nameFor()

	/**
	 * Whether a text is a statusType's name in any of its languages.
	 *
	 * A move's own label is often the name of the status it leads to, written
	 * once in the source language; this tells such a label from one an
	 * administrator wrote, whatever language the name is read in.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 * @param string $text         The text.
	 *
	 * @return bool True when the text is one of the status's names.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function isNameOf(string $statusTypeId, string $text): bool {
		$wanted = trim($text);
		if ($wanted === '') {
			return false;
		}

		foreach ($this->namesOf(statusTypeId: $statusTypeId) as $value) {
			if (is_string($value) === true && trim($value) === $wanted) {
				return true;
			}
		}

		return false;
	}//end isNameOf()

	/**
	 * The stored name (or title) of a status type, as a list.
	 *
	 * @param string $statusTypeId The status type id.
	 *
	 * @return array<mixed>
	 */
	private function namesOf(string $statusTypeId): array {
		$statusType = $this->storedRowFor(statusTypeId: $statusTypeId);
		$name = ($statusType['name'] ?? ($statusType['title'] ?? null));
		if (is_array($name) === false) {
			$name = [$name];
		}

		return $name;
	}//end namesOf()

	/**
	 * The words a status is announced in, or '' when it is not announced.
	 *
	 * NOT THE SAME QUESTION AS {@see StatusPublicLabels::publicLabelOf()}, and
	 * the difference is the whole point. That one answers "what does the
	 * applicant read for this status" and falls back to the administered name,
	 * which is right for a page that has already decided to show the status.
	 * This one answers "is this status announced at all", and a fallback would
	 * make every status announced the moment a case type forgot to fill a
	 * public label in. The empty string here is a decision, not a gap.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return string The public label, or '' when the status is not announced.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function announcedLabelOf(string $statusTypeId): string {
		$statusType = $this->rowFor(statusTypeId: $statusTypeId);

		return $this->text->textOf(value: ($statusType['publicLabel'] ?? ''));
	}//end announcedLabelOf()

	/**
	 * The whole statusType row, for the callers that need more than its name.
	 *
	 * The checklist a status brings with it is read here rather than through a
	 * second reader, for the reason this class exists at all: one place asks
	 * the store what a status is, so a status that resolves for one caller
	 * cannot silently answer nothing for another.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return array<string, mixed> The row, or an empty array when unresolvable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function rowFor(string $statusTypeId): array {
		if ($statusTypeId === '') {
			return [];
		}

		return $this->read(id: $statusTypeId, view: self::VIEW_RENDERED);
	}//end rowFor()

	/**
	 * A case type's statusType id, by name.
	 *
	 * Comparison is trimmed and case-insensitive, because the name is authored
	 * by hand in seed data and in the UI. It is NOT fuzzy beyond that: a near
	 * miss returns the empty string so the caller can refuse, rather than
	 * silently moving a case to whichever status looked closest.
	 *
	 * Scoped to the case's OWN type, which is what stops it matching a
	 * same-named status belonging to a different one.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 * @param string $statusName The status's name, as authored.
	 *
	 * @return string The statusType UUID, or '' when there is no such status.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function idForName(string $caseTypeId, string $statusName): string {
		$wanted = strtolower(trim($statusName));
		if ($caseTypeId === '' || $wanted === '') {
			return '';
		}

		foreach ($this->statusesOf(caseTypeId: $caseTypeId) as $id => $name) {
			if (strtolower(trim($name)) === $wanted) {
				return (string)$id;
			}
		}

		return '';
	}//end idForName()

	/**
	 * A case type's statusType id, by the ROLE the status plays.
	 *
	 * WHY A ROLE AND NOT A NAME. A shipped flow cannot carry a statusType uuid,
	 * so it named the status instead — and a name is not an identifier either:
	 *
	 * - `statusType.name` is declared `translatable`, so the same status is
	 *   "In behandeling" on one instance and "In progress" on another. A flow
	 *   matching a literal is broken by translation alone.
	 * - Every case type spells its working phase differently and all of them are
	 *   right: a subsidy is under `Beoordeling`, a complaint under `Onderzoek`,
	 *   a permit `In behandeling`. Measured on the shipped seeds, the literal
	 *   "In behandeling" exists on 2 of 4 demo case types, which is why 8 of 18
	 *   demo runs died at `status_not_found_on_case_type`.
	 *
	 * A role is a machine key, untranslated and authored per case type, so it
	 * survives both. Names remain the fallback, so a case type nobody has
	 * annotated behaves exactly as it did before.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 * @param string $role       The role: intake, pending-info, in-progress, review, closed, stranded.
	 *
	 * @return string The statusType UUID, or '' when this case type models no such role.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function idForRole(string $caseTypeId, string $role): string {
		$wanted = strtolower(trim($role));
		if ($caseTypeId === '' || $wanted === '') {
			return '';
		}

		// Lowest `order` wins when a case type gives two statuses the same role
		// — a three-phase inspection whose every phase is `in-progress`, say.
		// Deterministic rather than "whichever the store returned first",
		// because a flow that lands on a different phase between two runs of
		// the same case type is the kind of thing nobody reproduces.
		return self::lowestOrderedWithRole(rows: $this->statusRowsFor(caseTypeId: $caseTypeId), wanted: $wanted);
	}//end idForRole()

	/**
	 * The id of the lowest-ordered status row with the wanted role; '' when none has it.
	 *
	 * @param array<int, array<string, mixed>> $rows   The case type's status rows.
	 * @param string                         $wanted The role, trimmed and lower-cased.
	 *
	 * @return string
	 */
	private static function lowestOrderedWithRole(array $rows, string $wanted): string {
		$best = '';
		$bestOrder = null;
		foreach ($rows as $row) {
			$id = (string)($row['id'] ?? ($row['uuid'] ?? ''));
			$order = (int)($row['order'] ?? 0);
			if (self::rowHasRole(row: $row, id: $id, wanted: $wanted) === true && ($bestOrder === null || $order < $bestOrder)) {
				$best = $id;
				$bestOrder = $order;
			}
		}

		return $best;
	}//end lowestOrderedWithRole()

	/**
	 * Whether a status row has an id and the wanted role.
	 *
	 * @param array<string, mixed> $row    The status row.
	 * @param string               $id     The row's id, '' when it has none.
	 * @param string               $wanted The role, trimmed and lower-cased.
	 *
	 * @return bool
	 */
	private static function rowHasRole(array $row, string $id, string $wanted): bool {
		return ($id !== '' && strtolower(trim((string)($row['role'] ?? ''))) === $wanted);
	}//end rowHasRole()

	/**
	 * A case type's statuses as `id => name`.
	 *
	 * 🔴 THE LINK LIVES ON THE CHILD, NOT THE PARENT. `caseType` has no
	 * `statusTypes` property — every `statusType` carries a `caseType`
	 * back-reference instead (see how TemplateLibraryService creates them:
	 * `$statusData['caseType'] = $caseTypeId`). An earlier version of this
	 * method read `caseType['statusTypes']`, which does not exist, so it always
	 * returned an empty map — meaning `idForName()` always returned '' and
	 * `SetStatusHandler` refused EVERY status move. The flow could never move a
	 * case, and every unit test passed, because the fixtures were written to
	 * match the assumption rather than the schema. Found by the e2e.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<string, string> The statuses, keyed by id.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function statusesOf(string $caseTypeId): array {
		if (trim($caseTypeId) === '') {
			return [];
		}

		$resolved = [];
		foreach ($this->statusRowsFor(caseTypeId: $caseTypeId) as $row) {
			$id = (string)($row['id'] ?? ($row['uuid'] ?? ''));
			$name = $this->text->textOf(value: ($row['name'] ?? ($row['title'] ?? null)));

			if ($id === '' || $name === '') {
				continue;
			}

			$resolved[$id] = $name;
		}

		return $resolved;
	}//end statusesOf()

	/**
	 * The statusType rows a case of this type can be in.
	 *
	 * 🔴 THROUGH THE RESOLVER, NOT STRAIGHT AT THE STORE. This asked the store
	 * for `statusType where caseType = X`, which is the CHILD's own rows. A
	 * case type that derives from a parent and declares no statuses of its own
	 * therefore had none: `idForName()` returned '' for every name, and
	 * `SetStatusHandler` refused every move on a case of that type. Not an
	 * error anywhere — an empty list is a valid answer to the question that
	 * was asked, it was simply the wrong question. The resolver still filters
	 * server-side per ancestor, so the reason the old code gave for going to
	 * the store directly (never fetch-then-filter in PHP) still holds.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<int, array<string, mixed>> The rows, inherited ones included.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function statusRowsFor(string $caseTypeId): array {
		return $this->caseTypeResolver->statusTypesFor(caseTypeId: $caseTypeId);
	}//end statusRowsFor()

	/**
	 * The statusType ROWS a case of this type can be in, inherited ones included.
	 *
	 * `statusesOf()` answers id to name, which is what a status picker needs
	 * and not what an act needs: finishing a case has to know which statuses
	 * are terminal, and closing it early has to know which phases it never
	 * reached, and both of those live on the row rather than in its name.
	 *
	 * The same resolver, deliberately. A second read of the same relation
	 * would be a second answer about which statuses a derived case type has,
	 * and that question has already been got wrong twice in this class.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<int, array<string, mixed>> The rows, empty when unresolvable.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function rowsOf(string $caseTypeId): array {
		if (trim($caseTypeId) === '') {
			return [];
		}

		return $this->statusRowsFor(caseTypeId: $caseTypeId);
	}//end rowsOf()


	/**
	 * A statusType as stored, its translatable fields still keyed by language.
	 *
	 * A rendered read resolves those fields in the language of OpenRegister's
	 * own request handling, which a dossiq request does not set, so the name
	 * would read in the register's default language whatever the reader's.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return array<string, mixed> The stored row, or an empty array when unresolvable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	private function storedRowFor(string $statusTypeId): array {
		if ($statusTypeId === '') {
			return [];
		}

		return $this->read(id: $statusTypeId, view: self::VIEW_STORED);
	}//end storedRowFor()

	/**
	 * Read one statusType in the view asked for.
	 *
	 * The view is a name, not a boolean flag: a rendered read resolves the
	 * translatable fields, a stored read keeps them keyed by language, and each
	 * view is kept apart for the rest of the request.
	 *
	 * @param string $id   The statusType's id.
	 * @param string $view self::VIEW_RENDERED or self::VIEW_STORED.
	 *
	 * @return array<string, mixed> The object, or an empty array when unreadable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	private function read(string $id, string $view): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: self::SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			return [];
		}

		$render = ($view === self::VIEW_RENDERED);
		$key = $view.'|'.$id;
		if (array_key_exists($key, $this->kept) === true) {
			return $this->kept[$key];
		}

		try {
			$found = self::asArray(found: $objectService->find($id, new ObjectFindOptions(register: $register, schema: $schema, render: $render)));
		} catch (Throwable $e) {
			return [];
		}

		if ($found === null) {
			return [];
		}

		$this->kept[$key] = $found;
		return $found;
	}//end read()

	/**
	 * A found object as an array, or null when it is none.
	 *
	 * @param mixed $found What the object service returned.
	 *
	 * @return array<string, mixed>|null The array form.
	 */
	private static function asArray(mixed $found): ?array {
		if (is_object($found) === true && method_exists($found, 'jsonSerialize') === true) {
			$found = $found->jsonSerialize();
		}

		if (is_array($found) === false) {
			return null;
		}

		return $found;
	}//end asArray()

	/**
	 * Forget the status types read earlier in this request.
	 *
	 * Its own reads and the store's both: a type's status ROWS come from the
	 * resolver, whose store keeps each answer for the request. Forgetting only
	 * this class's names left a seed that had just created a type's statuses
	 * reading "this type has none": on a first install the case-flow seed set
	 * no opening status and added no edges, because no listener clears the
	 * store while `occ app:enable` runs the repair steps.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function forget(): void {
		$this->kept = [];
		$this->store?->forget();
	}//end forget()

	/**
	 * Forget this lookup's reads, and the store's reads of the written schema only.
	 *
	 * The store keeps rows per schema, so a write to a case leaves the case
	 * type it just read in place; this lookup's own names are forgotten
	 * whatever was written, as {@see self::forget()} does.
	 *
	 * @param string $schemaId The OpenRegister id of the written object's schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function forgetSchema(string $schemaId): void {
		$this->kept = [];
		$this->store?->forgetSchema(schemaId: $schemaId);
	}//end forgetSchema()
}//end class
