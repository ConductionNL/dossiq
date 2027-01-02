<?php

/**
 * The marks a session leaves on its case.
 *
 * A session is a record of its own, so nothing on the case said a hearing was
 * planned or its minutes recorded, and the case's "What now?" checklist could
 * not tick either step (board DqComplaints: "Hoorgesprek gepland", "Leg het
 * verslag van het hoorgesprek vast"). Planning a session writes when it is
 * planned for (`sessionPlannedFor`), recording its minutes writes when
 * (`sessionMinutesAt`). A failed mark is logged, never thrown: the session
 * itself is saved, and the checklist only lags until the next session act.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Session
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
 * @spec openspec/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Session;

use DateTimeInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ReadsConfiguredSource;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes `sessionPlannedFor` and `sessionMinutesAt` onto a case.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
 */
class CaseSessionMarks {

	use SearchesObjects;
	use ReadsConfiguredSource;

	/**
	 * When the case's last planned session takes place.
	 *
	 * @var string
	 */
	public const PLANNED = 'sessionPlannedFor';

	/**
	 * When the minutes of the case's last session were recorded.
	 *
	 * @var string
	 */
	public const MINUTES = 'sessionMinutesAt';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Names the register and the case schema.
	 * @param ITimeFactory    $time            The clock.
	 * @param LoggerInterface $logger          Records a mark that could not be written.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Mark the case with the time its session is planned for.
	 *
	 * @param string            $caseId    The case uuid.
	 * @param DateTimeInterface $scheduled When the session takes place.
	 *
	 * @return bool True when the case was marked.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
	 */
	public function planned(string $caseId, DateTimeInterface $scheduled): bool {
		return $this->mark(caseId: $caseId, changes: [self::PLANNED => $scheduled->format(DateTimeInterface::ATOM)]);
	}//end planned()

	/**
	 * Mark the case with the time its session's minutes were recorded.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return bool True when the case was marked.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
	 */
	public function minutesRecorded(string $caseId): bool {
		return $this->mark(caseId: $caseId, changes: [self::MINUTES => $this->time->now()->format(DateTimeInterface::ATOM)]);
	}//end minutesRecorded()

	/**
	 * Carry a waived hearing onto the case's objection proceedings.
	 *
	 * The skip-hearing transition of an objection proceeding is guarded on
	 * `hearingWaived` of the proceeding itself, while a waiver is saved on the
	 * hearing session only. This sets `hearingWaived` and `waiverReason` on every
	 * proceeding of the case. A failed write is logged, never thrown.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $reason Why the hearing was waived.
	 *
	 * @return bool True when the case has a proceeding and every one was marked.
	 *
	 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
	 */
	public function hearingWaived(string $caseId, string $reason): bool {
		$caseId = trim($caseId);
		$target = $this->configuredSource(schemaKey: 'bezwaar_schema');
		if ($caseId === '' || $target === null) {
			return false;
		}

		try {
			return $this->markProceedings(target: $target, waiver: ['case' => $caseId, 'reason' => $reason]) > 0;
		} catch (Throwable $e) {
			return $this->refused(caseId: $caseId, error: $e);
		}
	}//end hearingWaived()

	/**
	 * Set the waiver on every objection proceeding of the case.
	 *
	 * @param array{0: object, 1: string, 2: string} $target The object service, register and proceeding schema.
	 * @param array{case: string, reason: string}    $waiver The case uuid and why the hearing was waived.
	 *
	 * @return int How many proceedings were marked.
	 *
	 * @throws Throwable When the search or a patch fails.
	 */
	private function markProceedings(array $target, array $waiver): int {
		[$objectService, $register, $schema] = $target;
		$proceedings = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['case' => $waiver['case']]
		);
		$ids = array_filter(array_map(static fn (array $row): string => self::idOf(row: $row), $proceedings));
		$changes = ['hearingWaived' => true, 'waiverReason' => $waiver['reason']];
		foreach ($ids as $id) {
			$this->patchObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $id, changes: $changes);
		}

		return count($ids);
	}//end markProceedings()

	/**
	 * The id of a stored object row, or '' when it has none.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The id.
	 */
	private static function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
	}//end idOf()

	/**
	 * Log a waiver that could not be written on its proceeding.
	 *
	 * @param string    $caseId The case uuid.
	 * @param Throwable $error  What went wrong.
	 *
	 * @return bool Always false.
	 */
	private function refused(string $caseId, Throwable $error): bool {
		$this->logger->warning(
			'Dossiq: a waived hearing could not be written on its objection proceeding',
			['case' => $caseId, 'error' => $error->getMessage()]
		);

		return false;
	}//end refused()

	/**
	 * Patch the case, logging a failed write.
	 *
	 * @param string               $caseId  The case uuid.
	 * @param array<string, mixed> $changes The mark.
	 *
	 * @return bool True when the case was marked.
	 */
	private function mark(string $caseId, array $changes): bool {
		$caseId = trim($caseId);
		$target = $this->configuredSource(schemaKey: 'case_schema');
		if ($caseId === '' || $target === null) {
			return false;
		}

		[$objectService, $register, $schema] = $target;
		try {
			$this->patchObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $caseId, changes: $changes);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: a session mark could not be written on its case',
				['case' => $caseId, 'fields' => array_keys($changes), 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end mark()
}//end class
