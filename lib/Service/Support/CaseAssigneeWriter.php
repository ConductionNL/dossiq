<?php

/**
 * Dossiq: reassign ONE case, with its audit entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\CaseAssigneeWriterInterface;
use OCA\Dossiq\Service\SettingsService;
use Psr\Log\LoggerInterface;
use Override;

/**
 * The single-case half of a reassignment, with nothing looping around it.
 *
 * The loop used to live beside this write, in two services that each walked a
 * list. It is OpenRegister's now: the job walks, this writes one case, and the
 * audit entry is stamped exactly where it always was so it cannot drift
 * (D-1).
 *
 * 🔴 `reassignedFrom` is read from the case's OWN assignee, never from a batch
 * value. A hand-picked selection does not guarantee one previous handler, and
 * a batch-level `from` would write an audit trail naming the wrong person for
 * most of the rows.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseAssigneeWriter implements CaseAssigneeWriterInterface {

	use WritesReassignments;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register/schema configuration.
	 * @param LoggerInterface $logger          The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Move one case to another handler.
	 *
	 * @param string                                                 $caseId The case uuid.
	 * @param array<string, mixed>                                   $case   The stored case, as the job read it.
	 * @param array{toUser: string, actorId: string, batchId: string} $act    The receiving handler, who ordered it, and the id
	 *                                                                       shared by every case in this act.
	 *
	 * @return bool Whether the write succeeded.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function reassignOne(string $caseId, array $case, array $act): bool {
		$batch = new ReassignmentBatch(
			fromUser: trim((string)($case['assignee'] ?? '')),
			toUser: $act['toUser'],
			actorId: $act['actorId'],
			batchId: $act['batchId'],
			now: (new DateTimeImmutable())->format('Y-m-d\TH:i:sP'),
		);

		return $this->writeReassigned(item: ['id' => $caseId, 'case' => $case], batch: $batch);
	}//end reassignOne()

	/**
	 * Write one case to its new handler; a failed write is logged and answered false.
	 *
	 * @param array{id: string, case: array<string, mixed>} $item  The case uuid and the stored case.
	 * @param ReassignmentBatch                             $batch The handlers, who ordered it, the act and the moment.
	 *
	 * @return bool True when the case was written.
	 */
	private function writeReassigned(array $item, ReassignmentBatch $batch): bool {
		[$objectService] = $this->context();
		$schema = (string)$this->settingsService->getConfigValue('case_schema');

		$written = $this->reassignItem(
			target: new ReassignedItem(objectService: $objectService, schema: $schema, id: $item['id'], item: $item['case']),
			batch: $batch,
		);

		if ($written === false) {
			// The job records this case as failed either way. The log is what
			// lets somebody find out WHICH write failed a week later, when the
			// only thing left is a member row saying so.
			$this->logger->warning(
				'Dossiq: a case in a bulk redistribution was not written',
				['case' => $item['id'], 'toUser' => $batch->toUser, 'batchId' => $batch->batchId],
			);
		}

		return $written;
	}//end writeReassigned()

	/**
	 * A fresh batch id, for a caller that is about to start one act.
	 *
	 * @return string The batch id.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function newBatchId(): string {
		return $this->generateBatchId();
	}//end newBatchId()
}//end class
