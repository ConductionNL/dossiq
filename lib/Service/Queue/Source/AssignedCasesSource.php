<?php

/**
 * The cases that are yours.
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

use DateTimeImmutable;
use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Status\StatusDeclaration;
use OCA\Dossiq\Service\Support\ReadsQueueCaseSchema;
use OCA\Dossiq\Service\Term\DayCount;
use OCP\IL10N;
use Throwable;
use Override;

/**
 * Open cases assigned to the reader.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class AssignedCasesSource extends RegisterBackedSource {
	use ReadsQueueCaseSchema;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings The register configuration.
	 * @param IL10N           $l10n     Translations, because the label is on screen.
	 * @param DayCount        $days     Counts the days between two moments.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	public function __construct(
		SettingsService $settings,
		private readonly IL10N $l10n,
		private readonly DayCount $days = new DayCount(),
	) {
		parent::__construct(settings: $settings);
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
		return 'assigned-cases';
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
		return $this->l10n->t('Cases assigned to you');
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
		return $this->l10n->t('A case leaves when it is closed or goes to somebody else.');
	}//end closesWhen()

	/**
	 * The mechanisms this source covers.
	 *
	 * `termResumedAfterPause` tells the case's assignee that its term runs
	 * again, so the case it names is one this source already lists for them.
	 *
	 * @return array<int, string> The mechanism ids.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 * @spec openspec/changes/archive/2026-11-16-expired-pause-resumes-the-term/tasks.md
	 */
	#[Override]
	public function mechanisms(): array {
		return ['notification:caseAssigned', 'notification:caseHandoffIntake', 'notification:termResumedAfterPause'];
	}//end mechanisms()

	/**
	 * The open cases assigned to this person.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function itemsFor(string $userId): array {
		$schema = $this->caseSchema();

		// `0`, not `false`: OpenRegister answers a boolean filter value with
		// no rows, so `false` emptied every queue and every digest.
		$rows = $this->rows(schema: $schema, filters: ['assignee' => $userId, 'isFinalStatus' => 0]);

		$items = [];
		foreach ($rows as $row) {
			$id = $this->idOf(row: $row);
			if ($id === '') {
				continue;
			}

			$items[] = $this->itemOf(row: $row, id: $id);
		}

		return $items;
	}//end itemsFor()

	/**
	 * The queue item of one assigned case.
	 *
	 * @param array<string, mixed> $row The case.
	 * @param string               $id  The case's id.
	 *
	 * @return QueueItem The item.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function itemOf(array $row, string $id): QueueItem {
		return new QueueItem(
			fields: [
				'source' => $this->name(),
				'subjectType' => 'case',
				'subjectId' => $id,
				'title' => (string)($row['title'] ?? $id),
				'priority' => (string)($row['priority'] ?? ''),
				'dueAt' => $this->dateOf(row: $row, key: 'deadline'),
				'coveredFor' => null,
				'route' => ['name' => 'CaseDetail', 'params' => ['id' => $id]],
				'waiting' => $this->waitingFactsOf(row: $row),
				'subject' => $row,
			]
		);
	}//end itemOf()

	/**
	 * Who this case is waiting on, since when, and how often it has been chased.
	 *
	 * 🔴 THE DAYS ARE COUNTED HERE, not in the browser. Every other number the
	 * queue renders was computed server-side against the organisation's
	 * calendar, and a count computed two ways drifts the first time one of them
	 * is fixed.
	 *
	 * A case nobody is waiting on answers an empty array rather than a row of
	 * zeroes, because `waiting on us for 0 days, chased 0 times` is a sentence
	 * that would sit under every case in the queue and say nothing.
	 *
	 * @param array<string, mixed>   $row The case row.
	 * @param DateTimeImmutable|null $now The moment to count from, for the tests.
	 *
	 * @return array{on: string, since: string, days: int, chases: int}|array{} The facts, empty when none.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	public function waitingFactsOf(array $row, ?DateTimeImmutable $now = null): array {
		$party = trim((string)($row['pauseWaitingOn'] ?? ''));
		if ($party === '' || $party === StatusDeclaration::WAITING_ON_US) {
			return [];
		}

		// `waitingSince` is written by the pause; `waitingOnApplicantSince` is
		// what the aanvullingsverzoek wrote before pause reasons existed. The
		// older one is the fallback so a case paused last week still reads a
		// number rather than a zero.
		$since = self::waitingSinceOf(row: $row);

		return [
			'on' => $party,
			'since' => $since,
			'days' => $this->daysSince(since: $since, now: ($now ?? new DateTimeImmutable())),
			'chases' => max(0, (int)($row['chasesSent'] ?? 0)),
		];
	}//end waitingFactsOf()

	/**
	 * Since when a case waits: the pause's moment, or the older aanvullingsverzoek's.
	 *
	 * @param array<string, mixed> $row The case row.
	 *
	 * @return string The moment, '' when neither is stored.
	 */
	private static function waitingSinceOf(array $row): string {
		$since = trim((string)($row['waitingSince'] ?? ''));
		if ($since === '') {
			return trim((string)($row['waitingOnApplicantSince'] ?? ''));
		}

		return $since;
	}//end waitingSinceOf()

	/**
	 * How many days have passed since a stored moment.
	 *
	 * @param string            $since The stored moment.
	 * @param DateTimeImmutable $now   The moment to count to.
	 *
	 * @return int The days, 0 when the moment cannot be read.
	 */
	private function daysSince(string $since, DateTimeImmutable $now): int {
		if ($since === '') {
			return 0;
		}

		try {
			$from = new DateTimeImmutable($since);
		} catch (Throwable) {
			return 0;
		}

		return $this->days->between(from: $from->setTime(0, 0), to: $now->setTime(0, 0));
	}//end daysSince()
}//end class
