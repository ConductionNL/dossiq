<?php

/**
 * Map every older checklist shape onto the one `inspectionChecklistTemplate`.
 *
 * Pure: no storage. Three shapes come in and one goes out (design D1 of
 * inspection-checklists-onto-task):
 *
 *  - stack A, `inspectionChecklistForm`: flat items answered by label;
 *  - stack C, `inspectionChecklist` with `checklistItem` rows (or the editor's
 *    inline items), answered by item uuid;
 *  - the settings editor's flat view, which keeps its shape so the admin tab
 *    does not change while its storage does.
 *
 * And one goes back: {@see toFlat()} renders a template in the editor's flat
 * view.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Inspection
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
 *
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

/**
 * Converts checklist shapes to and from the template schema.
 *
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
 */
class InspectionTemplateMapper {

	/**
	 * The template schema's slug.
	 *
	 * @var string
	 */
	public const SCHEMA = 'inspectionChecklistTemplate';

	/**
	 * Older item types onto the template's `responseType`.
	 *
	 * @var array<string, string>
	 */
	private const TYPES = [
		'yes_no_na' => 'yes_no_na',
		'ja_nee_nvt' => 'yes_no_na',
		'boolean' => 'yes_no_na',
		'text' => 'text',
		'tekst' => 'text',
		'getal' => 'getal',
		'meting' => 'meting',
		'photo' => 'photo',
		'foto' => 'photo',
		'meerkeuze' => 'meerkeuze',
		'enum' => 'meerkeuze',
	];

	/**
	 * Stack A (`inspectionChecklistForm`) onto a template.
	 *
	 * Stack A's reports name an item by its label (`InspectionPanel` sets
	 * `itemId: item.label`), so the label is the item id.
	 *
	 * @param array<string, mixed> $checklist The stack A object.
	 *
	 * @return array<string, mixed> The template.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	public function fromStackA(array $checklist): array {
		$items = [];
		foreach ($this->listOf(value: ($checklist['items'] ?? [])) as $index => $item) {
			$label = (string)($item['label'] ?? '');
			$items[] = $this->item(item: $item, placement: ['id' => $label, 'label' => $label, 'order' => $index]);
		}

		$status = (string)($checklist['status'] ?? 'draft');
		if ($status === 'archived') {
			$status = 'retired';
		}

		return $this->template(
			identity: new TemplateIdentity(
				name: (string)($checklist['name'] ?? ''),
				caseType: (string)($checklist['caseType'] ?? ''),
				status: $status,
				legacyRef: 'inspectieChecklist/' . $this->idOf(object: $checklist)
			),
			body: ['version' => ($checklist['version'] ?? 1), 'items' => $items]
		);
	}//end fromStackA()

	/**
	 * Stack C (`inspectionChecklist`) onto a template.
	 *
	 * Its `items` are `checklistItem` uuids, resolved through `$rows`, or the
	 * inline items the settings editor posted. An unresolvable uuid is left out
	 * and named in the result's `unresolved`, so the caller can refuse it.
	 *
	 * @param array<string, mixed>                $checklist The stack C object.
	 * @param array<string, array<string, mixed>> $rows      `checklistItem` rows by uuid.
	 *
	 * @return array{template: array<string, mixed>, unresolved: array<int, string>} The template, and what could not be read.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	public function fromStackC(array $checklist, array $rows): array {
		$items = [];
		$unresolved = [];
		foreach ($this->rawItems(value: ($checklist['items'] ?? [])) as $index => $raw) {
			$resolved = self::resolvedItem(raw: $raw, rows: $rows);
			if (is_array($resolved['item']) === false) {
				$unresolved[] = (string)$raw;
				continue;
			}

			$items[] = $this->stackCItem(resolved: $resolved, index: (int)$index);
		}

		return ['template' => $this->stackCTemplate(checklist: $checklist, items: $items), 'unresolved' => $unresolved];
	}//end fromStackC()

	/**
	 * A stack C item as posted: a `checklistItem` uuid looked up in `$rows`, or an inline item.
	 *
	 * @param mixed                               $raw  The uuid or the inline item.
	 * @param array<string, array<string, mixed>> $rows `checklistItem` rows by uuid.
	 *
	 * @return array{item: mixed, id: string} The item (no array when unreadable) and the uuid it was read by, or ''.
	 */
	private static function resolvedItem(mixed $raw, array $rows): array {
		if (is_string($raw) === true) {
			return ['item' => ($rows[$raw] ?? null), 'id' => $raw];
		}

		return ['item' => $raw, 'id' => ''];
	}//end resolvedItem()

	/**
	 * One readable stack C item onto a template item; an inline item without id is numbered by position.
	 *
	 * @param array{item: array<string, mixed>, id: string} $resolved The item and the uuid it was read by.
	 * @param integer                                       $index    Its position in the list.
	 *
	 * @return array<string, mixed> The template item.
	 */
	private function stackCItem(array $resolved, int $index): array {
		$item = $resolved['item'];
		$id = $resolved['id'];
		if ($id === '') {
			$id = (string)($item['id'] ?? $item['uuid'] ?? ('item-' . ($index + 1)));
		}

		return $this->item(
			item: $item,
			placement: ['id' => $id, 'label' => (string)($item['question'] ?? $item['label'] ?? ''), 'order' => $index]
		);
	}//end stackCItem()

	/**
	 * The template a stack C checklist becomes, with its items.
	 *
	 * @param array<string, mixed>             $checklist The stack C object.
	 * @param array<int, array<string, mixed>> $items     The template items.
	 *
	 * @return array<string, mixed> The template.
	 */
	private function stackCTemplate(array $checklist, array $items): array {
		$status = 'retired';
		if (($checklist['active'] ?? false) === true) {
			$status = 'active';
		}

		return $this->template(
			identity: new TemplateIdentity(
				name: (string)($checklist['name'] ?? ''),
				caseType: (string)($checklist['caseTypeRef'] ?? $checklist['caseType'] ?? ''),
				status: $status,
				legacyRef: 'inspectionChecklist/' . $this->idOf(object: $checklist)
			),
			body: ['version' => ($checklist['version'] ?? 1), 'items' => $items]
		);
	}//end stackCTemplate()

	/**
	 * The settings editor's flat view onto a template.
	 *
	 * @param array<string, mixed> $flat The editor payload (`name`, `caseTypeRef`, `active`, `items`).
	 *
	 * @return array<string, mixed> The template, without a legacy reference.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	public function fromFlat(array $flat): array {
		$converted = $this->fromStackC(checklist: $flat, rows: []);
		$template = $converted['template'];
		unset($template['legacyRef']);
		if (array_key_exists('active', $flat) === false) {
			$template['status'] = 'active';
			$template['active'] = true;
		}

		return $template;
	}//end fromFlat()

	/**
	 * A template rendered in the editor's flat view.
	 *
	 * Each item keeps its photo gate (`nooit`, `if_no`, `altijd`) and shows its
	 * numeric range as `numericMin`/`numericMax`, so the editor can offer them
	 * and a save without changes gives them back (dossiq#6024).
	 *
	 * @param array<string, mixed> $template The template object.
	 *
	 * @return array<string, mixed> `id`, `name`, `caseTypeRef`, `version`, `active`, `status`, `items`, and `previousVersion` on a draft.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	public function toFlat(array $template): array {
		$items = [];
		foreach ($this->listOf(value: ($template['sections'] ?? [])) as $section) {
			foreach ($this->listOf(value: ($section['items'] ?? [])) as $item) {
				$item['question'] = (string)($item['label'] ?? '');
				$item['type'] = (string)($item['responseType'] ?? '');
				$item['photoRequired'] = $this->photoGate(value: ($item['photoRequired'] ?? 'nooit'));
				$items[] = $this->withFlatRange(item: $item);
			}
		}

		// A draft names the version it was made from, so the editor sends it back on save.
		return [
			'id' => $this->idOf(object: $template),
			'name' => (string)($template['name'] ?? ''),
			'caseTypeRef' => (string)($template['caseType'] ?? ''),
			'version' => (int)($template['version'] ?? 1),
			'active' => (($template['status'] ?? '') === 'active'),
			'status' => (string)($template['status'] ?? 'draft'),
			'items' => $items,
		] + array_filter(['previousVersion' => (string)($template['previousVersion'] ?? '')]);
	}//end toFlat()

	/**
	 * The `responseType` an older item type maps onto; `text` when unknown.
	 *
	 * @param string $type The older type.
	 *
	 * @return string The response type.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	public function responseType(string $type): string {
		return (self::TYPES[$type] ?? 'text');
	}//end responseType()

	/**
	 * One template item.
	 *
	 * The response type is read from the source item's older `type`.
	 *
	 * @param array<string, mixed>                          $item      The source item.
	 * @param array{id: string, label: string, order: int} $placement Its answer key, its question and its position.
	 *
	 * @return array<string, mixed> The item.
	 */
	private function item(array $item, array $placement): array {
		$type = (string)($item['type'] ?? '');
		$out = [
			'id' => $placement['id'],
			'order' => (int)($item['order'] ?? ($placement['order'] + 1)),
			'label' => $placement['label'],
			'responseType' => $this->responseType(type: $type),
			'required' => (($item['required'] ?? false) === true),
			'photoRequired' => $this->photoGate(value: ($item['photoRequired'] ?? $item['fotoRequired'] ?? false)),
		];

		return $this->withOptionalFields(item: $item, out: $out);
	}//end item()

	/**
	 * The template item with the source item's choices, numeric range, help text, parent, weight and
	 * follow-up action, when it has them.
	 *
	 * @param array<string, mixed> $item The source item.
	 * @param array<string, mixed> $out  The template item so far.
	 *
	 * @return array<string, mixed> The item.
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md#inspection-checklist-admin-ui
	 */
	private function withOptionalFields(array $item, array $out): array {
		$out = $this->withChoices(item: $item, out: $out);
		$out = $this->withRange(item: $item, out: $out);

		if (is_array($item['failureAction'] ?? null) === true && $item['failureAction'] !== []) {
			$out['failureAction'] = $item['failureAction'];
		}

		foreach (['helpText', 'parent'] as $key) {
			if (trim((string)($item[$key] ?? '')) !== '') {
				$out[$key] = (string)$item[$key];
			}
		}

		if (is_numeric($item['weight'] ?? null) === true) {
			$out['weight'] = (float)$item['weight'];
		}

		return $out;
	}//end withOptionalFields()

	/**
	 * The template item with the source item's numeric range, when it has one.
	 *
	 * Read from a template's `numericRange`, else from the editor's flat
	 * `numericMin`/`numericMax`; a bound that is not a number is left out.
	 *
	 * @param array<string, mixed> $item The source item.
	 * @param array<string, mixed> $out  The template item so far.
	 *
	 * @return array<string, mixed> The item.
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md#inspection-checklist-admin-ui
	 */
	private function withRange(array $item, array $out): array {
		$range = [];
		if (is_array($item['numericRange'] ?? null) === true) {
			$range = $item['numericRange'];
		}

		$bounds = [
			'min' => ($item['numericMin'] ?? $range['min'] ?? null),
			'max' => ($item['numericMax'] ?? $range['max'] ?? null),
		];
		$kept = [];
		foreach ($bounds as $key => $value) {
			if (is_numeric($value) === true) {
				$kept[$key] = (float)$value;
			}
		}

		if ($kept !== []) {
			$out['numericRange'] = $kept;
		}

		return $out;
	}//end withRange()

	/**
	 * An item for the editor's flat view, its numeric range as `numericMin`/`numericMax`.
	 *
	 * @param array<string, mixed> $item The template item.
	 *
	 * @return array<string, mixed> The item, with the bounds it has.
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md#inspection-checklist-admin-ui
	 */
	private function withFlatRange(array $item): array {
		$range = $item['numericRange'] ?? null;
		if (is_array($range) === false) {
			return $item;
		}

		foreach (['min' => 'numericMin', 'max' => 'numericMax'] as $bound => $field) {
			if (is_numeric($range[$bound] ?? null) === true) {
				$item[$field] = $range[$bound];
			}
		}

		return $item;
	}//end withFlatRange()

	/**
	 * The template item with the source item's choices, when it has any.
	 *
	 * @param array<string, mixed> $item The source item.
	 * @param array<string, mixed> $out  The template item so far.
	 *
	 * @return array<string, mixed> The item.
	 */
	private function withChoices(array $item, array $out): array {
		$choices = ($item['choices'] ?? $item['options'] ?? null);
		if (is_array($choices) === true && $choices !== []) {
			$out['choices'] = array_values(array_map(static fn ($choice): string => (string)$choice, $choices));
		}

		return $out;
	}//end withChoices()

	/**
	 * The photo gate from an older boolean or a template value.
	 *
	 * @param mixed $value `true`/`false`, or `nooit`/`if_no`/`altijd` (or `bij_nee`).
	 *
	 * @return string The gate.
	 */
	private function photoGate(mixed $value): string {
		if ($value === true) {
			return 'if_no';
		}

		$gate = (string)$value;
		if ($gate === 'bij_nee') {
			return 'if_no';
		}

		if (in_array($gate, ['nooit', 'if_no', 'altijd'], true) === true) {
			return $gate;
		}

		return 'nooit';
	}//end photoGate()

	/**
	 * A template around one section of items.
	 *
	 * @param TemplateIdentity                                   $identity Its name, case type, status and source reference.
	 * @param array{version: mixed, items: array<int, array<string, mixed>>} $body     The source object's version, and the items.
	 *
	 * @return array<string, mixed> The template.
	 */
	private function template(TemplateIdentity $identity, array $body): array {
		$items = $body['items'];
		$name = $identity->name;
		$status = $identity->status;
		$caseType = $identity->caseType;
		$legacyRef = $identity->legacyRef;
		$template = [
			'name' => $name,
			'version' => max(1, (int)$body['version']),
			'status' => $status,
			'active' => ($status === 'active'),
			'sections' => [['order' => 1, 'name' => $name, 'items' => $items]],
			'legacyRef' => $legacyRef,
		];
		if ($caseType !== '') {
			$template['caseType'] = $caseType;
		}

		return $template;
	}//end template()

	/**
	 * The uuid of an object, wherever OpenRegister put it.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string The uuid.
	 */
	private function idOf(array $object): string {
		$self = ($object['@self'] ?? []);
		if (is_array($self) === true && (string)($self['id'] ?? '') !== '') {
			return (string)$self['id'];
		}

		return (string)($object['id'] ?? $object['uuid'] ?? '');
	}//end idOf()

	/**
	 * The array members of a list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int, array<string, mixed>> The members that are arrays.
	 */
	private function listOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, static fn ($member): bool => is_array($member)));
	}//end listOf()

	/**
	 * Every member of a list, strings and arrays alike.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int, mixed> The members.
	 */
	private function rawItems(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values($value);
	}//end rawItems()
}//end class
