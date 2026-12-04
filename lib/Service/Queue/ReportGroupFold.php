<?php

/**
 * Folds a group of reports into one item of the personal queue.
 *
 * Hermiq may place many reports of the same thing (two hundred residents
 * reporting one broken street light) in one group; dossiq stores that on each
 * case as `reportGroupId`. A queue that lists every report hides the rest of the
 * work under one event, so the queue shows the group once: the most pressing
 * report of it, saying how many reports the group holds. Nothing is closed or
 * merged: each report stays its own case and is confirmed on its own.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/ai-features-on-the-case-consume-hermiq/specs/ai-features-on-the-case/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

use OCP\IL10N;

/**
 * One item per report group, the most pressing one, carrying the group's size.
 *
 * @spec openspec/changes/ai-features-on-the-case-consume-hermiq/specs/ai-features-on-the-case/spec.md
 */
class ReportGroupFold {

	/**
	 * The case field naming the report group hermiq placed the case in.
	 *
	 * @var string
	 */
	public const GROUP_FIELD = 'reportGroupId';

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Writes the group's note.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The report group of each case item that has one, by item id.
	 *
	 * @param array<int, QueueItem> $items The items as the sources gave them.
	 *
	 * @return array<string, string> Item id to group id.
	 *
	 * @spec openspec/changes/ai-features-on-the-case-consume-hermiq/specs/ai-features-on-the-case/spec.md
	 */
	public function groupsOf(array $items): array {
		$groups = [];
		foreach ($items as $item) {
			$group = self::groupOf(item: $item);
			if ($group !== '') {
				$groups[$item->identity()] = $group;
			}
		}

		return $groups;
	}//end groupsOf()

	/**
	 * The ordered items with each report group folded into its first item.
	 *
	 * Fold after ordering: the first item of a group is its most pressing report.
	 * It keeps its place and gains `groupCount` and `groupNote`; the group's other
	 * reports leave the list. An item in no group, or alone in its group, passes
	 * unchanged.
	 *
	 * @param array<int, array<string, mixed>> $ordered The ordered items, in their wire shape.
	 * @param array<string, string>            $groups  Item id to group id, from groupsOf().
	 *
	 * @return array<int, array<string, mixed>> The items, one per group.
	 *
	 * @spec openspec/changes/ai-features-on-the-case-consume-hermiq/specs/ai-features-on-the-case/spec.md
	 */
	public function fold(array $ordered, array $groups): array {
		$sizes = array_count_values(
			array_values(
				array_filter(
					array_map(static fn (array $item): string => ($groups[(string)($item['id'] ?? '')] ?? ''), $ordered),
					static fn (string $group): bool => $group !== ''
				)
			)
		);
		$kept = [];
		$seen = [];
		foreach ($ordered as $item) {
			$group = ($groups[(string)($item['id'] ?? '')] ?? '');
			if ($group === '' || $sizes[$group] < 2) {
				$kept[] = $item;
				continue;
			}

			if (isset($seen[$group]) === true) {
				continue;
			}

			$seen[$group] = true;
			$item['groupCount'] = $sizes[$group];
			$item['groupNote'] = $this->l10n->n('%n report in this group', '%n reports in this group', $sizes[$group]);
			$kept[] = $item;
		}//end foreach

		return $kept;
	}//end fold()

	/**
	 * The report group of a case item, or ''.
	 *
	 * @param QueueItem $item The item.
	 *
	 * @return string The group id.
	 */
	private static function groupOf(QueueItem $item): string {
		if ($item->subjectType !== 'case') {
			return '';
		}

		$group = ($item->subject[self::GROUP_FIELD] ?? '');
		if (is_string($group) === false) {
			return '';
		}

		return trim($group);
	}//end groupOf()
}//end class
