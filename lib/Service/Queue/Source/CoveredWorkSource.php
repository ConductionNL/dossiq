<?php

/**
 * The work of a colleague who is away.
 *
 * Every item is marked as covered and names whose it is. That marking is not
 * decoration: a handler who cannot tell their own fourteen cases from the
 * eleven they are standing in for this week has a longer list, not a clearer
 * one, and will close the wrong thing on a Friday afternoon.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue\Source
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
 * @spec openspec/specs/my-work/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue\Source;

use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\Queue\QueueSource;
use OCA\Dossiq\Service\SubstitutionService;
use OCP\IL10N;
use OCP\IUserManager;
use Override;

/**
 * Cases and tasks routed to the reader by an active substitution.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class CoveredWorkSource implements QueueSource {
	/**
	 * Per subject type: the route name that opens it and the property holding its date.
	 *
	 * @var array<string, array{route: string, dateKey: string}>
	 */
	private const SUBJECTS = [
		'case' => ['route' => 'CaseDetail', 'dateKey' => 'deadline'],
		'task' => ['route' => 'TaskDetail', 'dateKey' => 'dueAt'],
	];

	/**
	 * Constructor.
	 *
	 * @param SubstitutionService $substitutions Who is away and who covers them.
	 * @param IL10N               $l10n          Translations.
	 * @param IUserManager|null   $users         Display names of the absentees; their user id without it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	public function __construct(
		private readonly SubstitutionService $substitutions,
		private readonly IL10N $l10n,
		private readonly ?IUserManager $users = null,
	) {
	}//end __construct()

	/**
	 * The source's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function name(): string {
		return 'covered-work';
	}//end name()

	/**
	 * What the reader sees above this group.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function label(): string {
		return $this->l10n->t('Work you are covering');
	}//end label()

	/**
	 * What takes one of these off the queue.
	 *
	 * @return string The closing condition.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function closesWhen(): string {
		return $this->l10n->t('Covered work leaves when your colleague is back, or when the work is done.');
	}//end closesWhen()

	/**
	 * The mechanisms this source covers.
	 *
	 * @return array<int, string> The mechanism ids.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function mechanisms(): array {
		return ['notification:substitutionRegisteredForSubstitute'];
	}//end mechanisms()

	/**
	 * The work routed to this person while somebody else is away.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function itemsFor(string $userId): array {
		$work = $this->substitutions->getSubstitutedWorkFor(userId: $userId);

		return [
			...$this->itemsOf(rows: $this->rowsOf(work: $work, key: 'cases'), subjectType: 'case'),
			...$this->itemsOf(rows: $this->rowsOf(work: $work, key: 'tasks'), subjectType: 'task'),
		];
	}//end itemsFor()

	/**
	 * The items of the rows that can be marked as covered work.
	 *
	 * @param array<int, array<string, mixed>> $rows        The rows.
	 * @param string                         $subjectType What the items point at, one of SUBJECTS' keys.
	 *
	 * @return array<int, QueueItem> The items.
	 */
	private function itemsOf(array $rows, string $subjectType): array {
		$items = [];
		foreach ($rows as $row) {
			$item = $this->itemOf(row: $row, subjectType: $subjectType);
			if ($item !== null) {
				$items[] = $item;
			}
		}

		return $items;
	}//end itemsOf()

	/**
	 * One half of the resolver's answer.
	 *
	 * @param array<string, mixed> $work The resolver's answer.
	 * @param string               $key  Either cases or tasks.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function rowsOf(array $work, string $key): array {
		$rows = ($work[$key] ?? []);
		if (is_array($rows) === false) {
			return [];
		}

		return $rows;
	}//end rowsOf()

	/**
	 * One covered row as a queue item.
	 *
	 * A row with no `_substituted` block is dropped rather than listed
	 * unmarked. An unmarked covered item reads as the reader's own work, and
	 * acting on somebody else's case believing it is yours is the failure this
	 * whole source exists to avoid.
	 *
	 * @param array<string, mixed> $row         The row.
	 * @param string               $subjectType What the item points at, one of SUBJECTS' keys.
	 *
	 * @return QueueItem|null The item, or null when the row cannot be marked.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function itemOf(array $row, string $subjectType): ?QueueItem {
		$id = trim((string)($row['id'] ?? ($row['uuid'] ?? '')));
		$absentee = $this->absenteeOf(row: $row);
		if ($id === '' || $absentee === '') {
			return null;
		}

		$item = $this->coveredItem(row: $row, subjectType: $subjectType, subject: ['id' => $id, 'absentee' => $absentee]);

		return $item->withCover(name: $this->displayNameOf(userId: $absentee), until: $this->untilOf(row: $row));
	}//end itemOf()

	/**
	 * The queue item of a row covered for an absentee, before the cover is named.
	 *
	 * @param array<string, mixed>                  $row         The row.
	 * @param string                                $subjectType What the item points at, one of SUBJECTS' keys.
	 * @param array{id: string, absentee: string}   $subject     The row's id and the absentee it is covered for.
	 *
	 * @return QueueItem The item.
	 */
	private function coveredItem(array $row, string $subjectType, array $subject): QueueItem {
		$id = $subject['id'];

		return new QueueItem(
			fields: [
				'source' => $this->name(),
				'subjectType' => $subjectType,
				'subjectId' => $id,
				'title' => (string)($row['title'] ?? $id),
				'priority' => (string)($row['priority'] ?? ''),
				'dueAt' => $this->dueOf(row: $row, dateKey: self::SUBJECTS[$subjectType]['dateKey']),
				'coveredFor' => $subject['absentee'],
				'route' => ['name' => self::SUBJECTS[$subjectType]['route'], 'params' => ['id' => $id]],
			]
		);
	}//end coveredItem()

	/**
	 * The absentee's display name, or their user id when none is known.
	 *
	 * @param string $userId The absentee.
	 *
	 * @return string The name the queue shows.
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#requirement-active-substitution-must-route-the-absent-handlers-workload-to-the-waarnemer
	 */
	private function displayNameOf(string $userId): string {
		$name = $this->users?->getDisplayName($userId);
		if ($name === null || trim($name) === '') {
			return $userId;
		}

		return trim($name);
	}//end displayNameOf()

	/**
	 * The last day the reader covers a row (`_substituted.until`), as `Y-m-d`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null The day, or null when the row carries none.
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#requirement-active-substitution-must-route-the-absent-handlers-workload-to-the-waarnemer
	 */
	private function untilOf(array $row): ?string {
		$context = ($row['_substituted'] ?? []);
		$until   = '';
		if (is_array($context) === true) {
			$until = trim((string)($context['until'] ?? ''));
		}

		if (preg_match('/^\d{4}-\d{2}-\d{2}/', $until) !== 1) {
			return null;
		}

		return substr($until, 0, 10);
	}//end untilOf()

	/**
	 * Whom a covered row is covered for.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The absentee, or '' when the row carries no `_substituted` block.
	 */
	private function absenteeOf(array $row): string {
		$context = ($row['_substituted'] ?? []);
		$absentee = '';
		if (is_array($context) === true) {
			$absentee = trim((string)($context['absentee'] ?? ''));
		}

		return $absentee;
	}//end absenteeOf()

	/**
	 * The row's date, trimmed.
	 *
	 * @param array<string, mixed> $row     The row.
	 * @param string               $dateKey The property holding its date.
	 *
	 * @return string|null The date, or null when it is not set.
	 */
	private function dueOf(array $row, string $dateKey): string|null {
		$due = null;
		if (is_string($row[$dateKey] ?? null) === true && trim((string)$row[$dateKey]) !== '') {
			$due = trim((string)$row[$dateKey]);
		}

		return $due;
	}//end dueOf()
}//end class
