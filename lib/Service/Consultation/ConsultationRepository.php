<?php

/**
 * Dossiq consultation repository.
 *
 * Every OpenRegister read, delete and query the consultation surface performs:
 * listing a case's consultations, fetching one, resolving the public secure
 * token, finding overdue ones, allocating the next ADV-{year}-{seq} number,
 * and deleting.
 *
 * Split out of ConsultationService so that service keeps only the Awb 3:5-3:9
 * lifecycle — the status graph, the advice-response rules, the deadline
 * extension rules and the fail-closed decidesk delegation — while the
 * register/schema resolution and query shapes live here.
 *
 * The two return conventions are deliberate and differ by caller expectation:
 * a *query* degrades to an empty array / null when OpenRegister or the schema
 * is unconfigured, while {@see deleteConsultation()} throws — a delete that
 * silently did nothing would read as success to its caller.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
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
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use OCA\Dossiq\Service\Advice\ConsultationTaskReader;
use OCA\Dossiq\Service\Obligations\DeclaredObligationBlocks;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ConfiguredSchemaRows;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * OpenRegister persistence and lookup for consultations (adviesaanvragen).
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
 */
class ConsultationRepository {

	use SearchesObjects;

	/**
	 * Reads a configured schema, or answers an empty list when it cannot.
	 *
	 * @var ConfiguredSchemaRows
	 */
	private readonly ConfiguredSchemaRows $rows;

	/**
	 * Constructor.
	 *
	 * @param SettingsService             $settingsService Settings service
	 * @param LoggerInterface             $logger          Logger
	 * @param ConsultationTaskReader|null   $taskReader      The case's consultations from their tasks (advice-onto-task 4.3).
	 * @param DeclaredObligationBlocks|null $declaredBlocks  What the case type declares an obligation blocks (case-type-advice-types 4.1).
	 * @param ConsultationTaskListing|null  $taskListing     The waiting consultations from their tasks (advice-onto-task 4.10d).
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?ConsultationTaskReader $taskReader = null,
		private readonly ?DeclaredObligationBlocks $declaredBlocks = null,
		private readonly ?ConsultationTaskListing $taskListing = null,
	) {
		$this->rows = new ConfiguredSchemaRows(settingsService: $settingsService);
	}//end __construct()

	/**
	 * What the case's type declares an obligation of this kind blocks, or [] when it declares nothing.
	 *
	 * @param string $caseId The case the advice request is on.
	 * @param string $kind   The obligation kind.
	 *
	 * @return array<int, string> Status ids, or the token `closing`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function declaredObligationBlocks(string $caseId, string $kind): array {
		return ($this->declaredBlocks?->forCase(caseId: $caseId, kind: $kind) ?? []);
	}//end declaredObligationBlocks()

	/**
	 * Get all consultations for a case.
	 *
	 * @param string $caseId The parent case UUID
	 *
	 * @return array<int, array<string, mixed>> List of consultations
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function getConsultationsForCase(string $caseId): array {
		return $this->rows->search(
			schemaKey: 'consultation_schema',
			filters: ['parentCase' => $caseId, '_limit' => 100]
		);
	}//end getConsultationsForCase()

	/**
	 * The case's consultations from the store the `advice_store` setting names.
	 *
	 * The task store answers when the setting names it; the rows when it
	 * does not or the engine cannot be asked (advice-onto-task 4.3).
	 *
	 * @param string $caseId The parent case UUID
	 *
	 * @return array<int, array<string, mixed>> List of consultations
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 */
	public function consultationsOnCase(string $caseId): array {
		return $this->taskReader?->consultationsOn(caseId: $caseId) ?? $this->getConsultationsForCase(caseId: $caseId);
	}//end consultationsOnCase()

	/**
	 * Whether the consultation's task went to a portal party and was completed there.
	 *
	 * @param string $caseId         The parent case UUID.
	 * @param string $consultationId The consultation UUID.
	 *
	 * @return boolean True when the advisory body already answered in the portal.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	public function answeredInPortal(string $caseId, string $consultationId): bool {
		return $this->taskReader?->answeredInPortal(caseId: $caseId, consultationId: $consultationId) === true;
	}//end answeredInPortal()

	/**
	 * Get a single consultation by ID.
	 *
	 * @param string $consultationId The consultation UUID
	 *
	 * @return array<string, mixed>|null The consultation data or null if not found
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function getConsultation(string $consultationId): ?array {
		return ($this->findRow(consultationId: $consultationId) ?? $this->taskReader?->consultationById(consultationId: $consultationId));
	}//end getConsultation()

	/**
	 * The consultation's own row, or null when it has none (a task-only consultation) or OpenRegister cannot be read.
	 *
	 * @param string $consultationId The consultation UUID
	 *
	 * @return array<string, mixed>|null The row, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function findRow(string $consultationId): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');

		if (empty($register) === true || empty($schema) === true) {
			return null;
		}

		// Past the caller's read rules: every caller is behind
		// ConsultationAccessGuard (aanvrager, assignee or admin) or a system
		// path, and the assignee is often outside the row's organisation.
		return $this->findObjectAsArrayUnscoped(objectService: $objectService, register: $register, schema: $schema, id: $consultationId);
	}//end findRow()

	/**
	 * The case number (identifier) of a case, or an empty string when it cannot be read.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return string The identifier.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	public function caseIdentifier(string $caseId): string {
		$objectService = $this->settingsService->getObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		$schema        = $this->settingsService->getConfigValue('case_schema');
		if ($caseId === '' || $objectService === null || empty($register) === true || empty($schema) === true) {
			return '';
		}

		$case = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $caseId);

		return (string)($case['identifier'] ?? '');
	}//end caseIdentifier()

	/**
	 * Delete a consultation by ID.
	 *
	 * @param string $consultationId The consultation UUID
	 *
	 * @return bool True on success
	 *
	 * @throws \RuntimeException If OpenRegister is unavailable
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function deleteConsultation(string $consultationId): bool {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');

		if (empty($register) === true || empty($schema) === true) {
			throw new RuntimeException('Consultation schema not configured');
		}

		$objectService->deleteObject(
			new ObjectDeletion(uuid: (string)$consultationId, target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		$this->logger->info(
			'Consultation deleted: ' . $consultationId,
			['app' => AppIdentity::APP_ID],
		);

		return true;
	}//end deleteConsultation()

	/**
	 * Delete a consultation whose advice Decision could not be raised, without throwing.
	 *
	 * @param string $consultationId The saved consultation's id.
	 *
	 * @return bool True when no row is left behind.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function withdrawRefused(string $consultationId): bool {
		if ($consultationId === '') {
			return true;
		}

		try {
			return $this->deleteConsultation(consultationId: $consultationId);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Dossiq: could not delete the refused consultation ' . $consultationId . ': ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID],
			);

			return false;
		}
	}//end withdrawRefused()

	/**
	 * Get overdue consultations (past deadline, still waiting for their answer).
	 *
	 * Read from the advice tasks when `advice_store` is `task`, where no
	 * consultation row is written; from the rows otherwise or when the engine
	 * cannot be asked (advice-onto-task 4.10d).
	 *
	 * @return array<int, array<string, mixed>> List of overdue consultations
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
	 */
	public function getOverdueConsultations(): array {
		$waiting = ($this->taskListing?->waiting() ?? $this->getWaitingConsultations());
		$today   = date('Y-m-d');
		$overdue = [];

		foreach ($waiting as $consultation) {
			$deadline = (string)($consultation['latestResponseDate'] ?? '');
			if ($deadline !== '' && substr($deadline, 0, 10) < $today) {
				$overdue[] = $consultation;
			}
		}

		return $overdue;
	}//end getOverdueConsultations()

	/**
	 * The consultations still waiting for their answer (open, received, in handling).
	 *
	 * @return array<int, array<string, mixed>> The consultations.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advice-requests-due-within-the-warning-offset-are-listed
	 */
	public function getWaitingConsultations(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');
		if ($objectService === null || empty($register) === true || empty($schema) === true) {
			return [];
		}

		$waiting = [];
		foreach (ConsultationTerms::WAITING as $status) {
			$waiting = array_merge(
				$waiting,
				$this->searchObjectsAsArrays(
					objectService: $objectService,
					register: $register,
					schema: $schema,
					filters: ['status' => $status, '_limit' => 200],
				)
			);
		}

		return $waiting;
	}//end getWaitingConsultations()

	/**
	 * The consultations created in the last days, newest first.
	 *
	 * @param int $days How many days back.
	 *
	 * @return array<int, array<string, mixed>> The consultations.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 */
	public function getRecentConsultations(int $days): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');
		if ($objectService === null || empty($register) === true || empty($schema) === true) {
			return [];
		}

		$since = date('Y-m-d', strtotime('-' . $days . ' days'));
		$rows = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['_order' => ['createdAt' => 'DESC'], '_limit' => 1000],
		);

		return array_values(array_filter($rows, static fn (array $row): bool => substr((string)($row['createdAt'] ?? ''), 0, 10) >= $since));
	}//end getRecentConsultations()


	/**
	 * Generate a unique consultation number in ADV-{year}-{seq} format.
	 *
	 * Reads every advice request's number and takes this year's highest + 1.
	 * No prefix filter: OpenRegister matches `ADV-2026-%` literally, so such a
	 * filter found nothing and every request was numbered 0001 (dossiq NOTE
	 * cov-newman-5, 10 Dec). The read is past the caller's read rules (within
	 * the organisation), since a number seen by one user only would repeat.
	 * The highest number given out is kept in the app config (`consultation_sequence_{year}`),
	 * so a consultation filed only as a task, with no row, is still counted.
	 *
	 * @param object $objectService The OpenRegister object service
	 * @param string $register The register slug
	 * @param string $schema The schema slug
	 *
	 * @return string Generated consultation number (e.g. ADV-2026-0001)
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function nextConsultationNumber(object $objectService, string $register, string $schema): string {
		$year = (int)date('Y');
		$prefix = 'ADV-' . $year . '-';

		$existing = $this->searchObjectsAsArraysPastReadRules(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['_limit' => 10000]
		);

		$next = $this->takeSequence(year: $year, rowMax: self::maxSequence(existing: $existing, prefix: $prefix));

		return $prefix . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
	}//end nextConsultationNumber()

	/**
	 * The next sequence of the year: one above the larger of the rows' highest and the last number given out.
	 *
	 * The last number is kept in the app config, so a consultation filed only as a task, with no row, is still counted.
	 *
	 * @param integer $year   The year.
	 * @param integer $rowMax The highest sequence among the stored rows.
	 *
	 * @return integer The sequence, already kept as the last given out.
	 */
	private function takeSequence(int $year, int $rowMax): int {
		$key = 'consultation_sequence_' . $year;
		$next = (max($rowMax, (int)$this->settingsService->getConfigValue($key, '0')) + 1);
		$this->settingsService->setConfigValue($key, (string)$next);

		return $next;
	}//end takeSequence()

	/**
	 * The highest sequence number among this year's consultation numbers.
	 *
	 * @param array<int, array<string, mixed>> $existing The stored advice requests.
	 * @param string                           $prefix   The year's `ADV-{year}-` prefix.
	 *
	 * @return int The sequence, 0 when there is none.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	private static function maxSequence(array $existing, string $prefix): int {
		$maxSeq = 0;
		foreach ($existing as $row) {
			$number = (string)($row['consultationNumber'] ?? '');
			$seqPart = substr($number, strlen($prefix));
			if (str_starts_with($number, $prefix) === true && ctype_digit($seqPart) === true) {
				$maxSeq = max($maxSeq, (int)$seqPart);
			}
		}

		return $maxSeq;
	}//end maxSequence()

	/**
	 * Patch fields onto a consultation row, past the caller's read rules.
	 *
	 * @param string               $consultationId The consultation UUID.
	 * @param array<string, mixed> $changes        The fields to write.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function patchRow(string $consultationId, array $changes): void {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$this->patchObjectAsArrayUnscoped(
			objectService: $objectService,
			target: [$this->settingsService->getConfigValue('register'), $this->settingsService->getConfigValue('consultation_schema')],
			id: $consultationId,
			changes: $changes
		);
	}//end patchRow()
}//end class
