<?php

/**
 * Dossiq MyComplaints.
 *
 * The "My complaints" dashboard tile (board DqDashboard, "Meer tegels en hun
 * lege standen"; dossiq#5292): the open complaint cases the reader handles,
 * counted as open, late and due within five working days, with each one's
 * category, deadline and working days left. Complaints are cases of the
 * shipped complaint case type (REQ-CMP-CT-01), read as the reader, so a case
 * they may not read is not counted. The working days are counted on the
 * organisation's calendar.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Complaint
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Complaint;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\MyComplaintsInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use OCP\IL10N;
use Override;

/**
 * The reader's open complaints for the dashboard tile.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */
class MyComplaints implements MyComplaintsInterface {
	use SearchesObjects;

	/**
	 * At most this many open complaints are read for one reader.
	 */
	private const LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The app settings, for the object service and schemas.
	 * @param IL10N           $l10n            Translates the deadline notes.
	 * @param WorkingDayRoll  $calendar        The organisation's calendar, which counts the working days.
	 * @param MyComplaintRows $rows            Turns the cases into the tile's rows and counts.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IL10N $l10n,
		private readonly WorkingDayRoll $calendar,
		private readonly MyComplaintRows $rows = new MyComplaintRows(),
	) {
	}//end __construct()

	/**
	 * The reader's open complaints.
	 *
	 * `available` is false on an instance without the complaint case type, so
	 * the tile does not show there; a reader without open complaints gets
	 * `available` true and no rows, which the tile shows as its empty state.
	 *
	 * @param string            $userId The reader.
	 * @param DateTimeImmutable $today  Today, in the reader's time zone.
	 *
	 * @return array<string, mixed> `available`, `open`, `late`, `dueSoon` and `items`.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
	 */
	#[Override]
	public function forReader(string $userId, DateTimeImmutable $today): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$caseSchema = (string)$this->settingsService->getConfigValue('case_schema');
		$caseTypeSchema = (string)$this->settingsService->getConfigValue('case_type_schema');
		if ($objectService === null || $register === '' || $caseSchema === '' || $caseTypeSchema === '') {
			return ['available' => false];
		}

		$caseTypes = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $caseTypeSchema,
			filters: ['identifier' => ComplaintCaseRows::CASE_TYPE, '_limit' => 1]
		);
		if ($caseTypes === []) {
			return ['available' => false];
		}

		$cases = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $caseSchema,
			filters: [
				'caseTypeIdentifier' => ComplaintCaseRows::CASE_TYPE,
				'assignee' => $userId,
				'isFinalStatus' => false,
				'isDraft' => false,
				'_limit' => self::LIMIT,
			]
		);

		$built = $this->rows->build(
			cases: $cases,
			today: $today,
			workingDays: fn (DateTimeImmutable $from, DateTimeImmutable $to): ?int => $this->calendar->daysBetween(
				from: $from,
				to: $to,
				mode: WorkingDayRoll::MODE_WORKING_DAYS
			)
		);

		$built['items'] = array_map(fn (array $item): array => $item + ['deadlineNote' => $this->deadlineNote(item: $item)], $built['items']);

		return ['available' => true] + $built;
	}//end forReader()

	/**
	 * The words under a row: how many working days are left, or how late it is.
	 *
	 * @param array<string, mixed> $item The row.
	 *
	 * @return string The note; '' when there is no deadline or its days could not be counted.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
	 */
	private function deadlineNote(array $item): string {
		$left = $item['workingDaysLeft'];
		if ($item['state'] === MyComplaintRows::STATE_LATE) {
			if (is_int($left) === false || $left === 0) {
				return $this->l10n->t('Late');
			}

			return $this->l10n->n('%n working day late', '%n working days late', -$left);
		}

		if (is_int($left) === false) {
			return '';
		}

		if ($left === 0) {
			return $this->l10n->t('Ends today');
		}

		return $this->l10n->n('%n working day left', '%n working days left', $left);
	}//end deadlineNote()
}//end class
