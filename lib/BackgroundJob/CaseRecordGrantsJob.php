<?php

/**
 * Reconciles the grants of one case's private records.
 *
 * Queued by {@see \OCA\Dossiq\Listener\CaseRecordGrantsListener} when a
 * record a case keeps private was created outside dossiq's own writers. The
 * reconcile is idempotent, so a case queued twice is shared once.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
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
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-record-written-outside-dossiqs-writers-is-shared-too-req-cra-013
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\Contracts\CaseRecordGrantsBackfillInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One case's reviewer-access reconcile, run as the background service account.
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-record-written-outside-dossiqs-writers-is-shared-too-req-cra-013
 */
class CaseRecordGrantsJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                      $time     Time factory.
	 * @param CaseRecordGrantsBackfillInterface $backfill Reconciles one case.
	 * @param LoggerInterface                   $logger   Logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly CaseRecordGrantsBackfillInterface $backfill,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Reconcile the case the job names.
	 *
	 * @param mixed $argument `{caseId}`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-record-written-outside-dossiqs-writers-is-shared-too-req-cra-013
	 */
	protected function run($argument): void {
		$caseId = '';
		if (is_array($argument) === true) {
			$caseId = trim((string)($argument['caseId'] ?? ''));
		}

		if ($caseId === '') {
			$this->logger->warning('Dossiq reviewer access: the reconcile job names no case');
			return;
		}

		try {
			$this->backfill->runForCase(caseId: $caseId);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq reviewer access: case {case} could not be reconciled',
				['case' => $caseId, 'exception' => $e->getMessage()]
			);
		}
	}//end run()
}//end class
