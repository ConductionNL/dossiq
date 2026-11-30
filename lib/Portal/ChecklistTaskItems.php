<?php

/**
 * The checklist an external inspector fills in on the portal
 *
 * The items of the frozen template, in the portal-safe shape the task carries
 * under `metadata.checklist`, so the portal can draw one answer per item for
 * the `completeChecklistTask` action instead of one text field.
 *
 * @category  Portal
 * @package   OCA\Dossiq\Portal
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/inspection-checklists-onto-task/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Service\Support\ChecklistPayloadReader;

/**
 * Projects a frozen template onto the items the portal asks.
 *
 * Pure. Only what the inspector needs to answer leaves: id, label, the kind
 * of answer, whether it is required, the choices and the help text. Weights,
 * parents and the photo gates stay in dossiq, which checks them on submit.
 *
 * @spec openspec/changes/inspection-checklists-onto-task/design.md
 */
final class ChecklistTaskItems {

	/**
	 * The field of `completeChecklistTask` the answers go in.
	 *
	 * @var string
	 */
	public const FIELD = 'responses';

	/**
	 * The template's answer kinds, as the portal draws them.
	 *
	 * @var array<string, string>
	 */
	private const KINDS = [
		'yes_no_na' => 'yes_no_na',
		'getal' => 'number',
		'meting' => 'number',
		'meerkeuze' => 'choice',
		'text' => 'text',
	];

	/**
	 * The checklist the task carries for the portal, or null when the template has no items.
	 *
	 * @param array<string, mixed> $template The frozen template.
	 *
	 * @return array{field: string, items: array<int, array<string, mixed>>}|null The checklist.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/design.md
	 */
	public function forTemplate(array $template): ?array {
		$items = [];
		foreach ((new ChecklistPayloadReader())->items(checklist: $template) as $itemId => $item) {
			$items[] = $this->item(itemId: (string)$itemId, item: $item);
		}

		if ($items === []) {
			return null;
		}

		return ['field' => self::FIELD, 'items' => $items];
	}//end forTemplate()

	/**
	 * One item as the portal asks it.
	 *
	 * @param string               $itemId The item's id, as the answer names it.
	 * @param array<string, mixed> $item   The frozen item.
	 *
	 * @return array<string, mixed> The item.
	 */
	private function item(string $itemId, array $item): array {
		$type = (string)($item['responseType'] ?? '');
		$label = trim((string)($item['label'] ?? ''));
		if ($label === '') {
			$label = $itemId;
		}

		$out = [
			'itemId' => $itemId,
			'label' => $label,
			'kind' => (self::KINDS[$type] ?? 'text'),
			'required' => (($item['required'] ?? false) === true),
		];

		if ($out['kind'] === 'choice' && is_array($item['choices'] ?? null) === true) {
			$out['choices'] = array_values(array_map(static fn ($choice): string => (string)$choice, $item['choices']));
		}

		$help = trim((string)($item['helpText'] ?? ''));
		if ($help !== '') {
			$out['helpText'] = $help;
		}

		return $out;
	}//end item()
}//end class
