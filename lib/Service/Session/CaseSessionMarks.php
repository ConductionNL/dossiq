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
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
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
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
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
	 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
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
	 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
	 */
	public function minutesRecorded(string $caseId): bool {
		return $this->mark(caseId: $caseId, changes: [self::MINUTES => $this->time->now()->format(DateTimeInterface::ATOM)]);
	}//end minutesRecorded()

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
