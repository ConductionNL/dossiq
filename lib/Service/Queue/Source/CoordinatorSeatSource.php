<?php

/**
 * The cases the reader holds the coordinator seat on.
 *
 * READ THE SEAT, DO NOT APPROXIMATE IT. This source was first written against
 * `assignedGroup`, because a dossiq case had no coordinator and the team the
 * work landed on was the closest thing to one. It has one now:
 * `handing-a-case-over` landed `CaseSeats` while this change was being built,
 * and a coordinator is a role record against the case, findable by
 * `casesCoordinatedBy()`. Approximating a seat that exists would have listed
 * the wrong cases for every coordinator on the instance, and it would have
 * looked right.
 *
 * A coordinator is not the handler. `assigned-cases` already answers for the
 * cases in the reader's own hands; this one answers for the cases they are
 * accountable for and somebody else is doing, which is the second seat the
 * queue would otherwise have no way to show.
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

use OCA\Dossiq\Service\People\CaseSeats;
use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ReadsQueueCaseSchema;
use OCP\IL10N;
use Override;

/**
 * Open cases the reader coordinates.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class CoordinatorSeatSource extends RegisterBackedSource {
	use ReadsQueueCaseSchema;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings The register configuration.
	 * @param IL10N           $l10n     Translations.
	 * @param CaseSeats       $seats    Who holds which seat on a case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	public function __construct(
		SettingsService $settings,
		private readonly IL10N $l10n,
		private readonly CaseSeats $seats,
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
		return 'coordinator-seat';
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
		return $this->l10n->t('Cases you coordinate');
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
		return $this->l10n->t('A case leaves when you hand the seat on, or when it is closed.');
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
		return ['flow:DossiqTxSetStatusNode', 'flow:DossiqTxCreateSubCaseNode'];
	}//end mechanisms()

	/**
	 * The open cases this person coordinates.
	 *
	 * The seat is read first and the cases second, because the seat is a role
	 * record and the case is what the reader opens. A case whose seat record
	 * survives its case is skipped rather than listed as a row pointing at
	 * nothing.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function itemsFor(string $userId): array {
		$coordinated = $this->seats->casesCoordinatedBy(uid: $userId);
		if ($coordinated === []) {
			return [];
		}

		$schema = $this->caseSchema();

		$items = [];
		foreach ($this->rows(schema: $schema, filters: ['isFinalStatus' => 0]) as $row) {
			$item = $this->itemFor(row: $row, coordinated: $coordinated, userId: $userId);
			if ($item !== null) {
				$items[] = $item;
			}
		}

		return $items;
	}//end itemsFor()

	/**
	 * The queue item for one open case, or null when the person does not coordinate it or already handles it.
	 *
	 * @param array<string, mixed> $row         The case row.
	 * @param array<int, string>   $coordinated The cases the person coordinates.
	 * @param string               $userId      The person.
	 *
	 * @return QueueItem|null The item.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function itemFor(array $row, array $coordinated, string $userId): ?QueueItem {
		$id = $this->idOf(row: $row);
		if ($id === '' || in_array($id, $coordinated, true) === false) {
			return null;
		}

		// The cases the reader is already HANDLING are their own group.
		// Listing them twice is two rows for one piece of work, and the
		// reader would close one and wonder about the other.
		if ($this->handledBy(row: $row, userId: $userId) === true) {
			return null;
		}

		return $this->caseItem(row: $row, id: $id);
	}//end itemFor()

	/**
	 * The queue item of a case the person coordinates.
	 *
	 * @param array<string, mixed> $row The case row.
	 * @param string               $id  The case id.
	 *
	 * @return QueueItem The item.
	 */
	private function caseItem(array $row, string $id): QueueItem {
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
			]
		);
	}//end caseItem()

	/**
	 * Whether the case's assignee is the person.
	 *
	 * @param array<string, mixed> $row    The case row.
	 * @param string               $userId The person.
	 *
	 * @return bool True when they handle it.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function handledBy(array $row, string $userId): bool {
		return trim((string)($row['assignee'] ?? '')) === $userId;
	}//end handledBy()
}//end class
