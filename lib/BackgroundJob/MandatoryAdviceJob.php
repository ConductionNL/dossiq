<?php

/**
 * Dossiq mandatory advice job.
 *
 * Places the mandatory advice requests of a received case, as the system: the
 * case type decides them, not whoever happened to receive the case.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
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
 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\Contracts\MandatoryAdviceRequestsInterface;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Places a received case's mandatory advice requests off the request.
 *
 * A failure is logged and leaves the requests that were placed: the placing
 * skips what is already on the case, so the next receipt or a handler's own
 * request completes it.
 *
 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
 */
class MandatoryAdviceJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                     $time     The clock.
	 * @param MandatoryAdviceRequestsInterface $requests Places the requests.
	 * @param SettingsService                  $settings Gives the object service to run as the system.
	 * @param LoggerInterface                  $logger   Logger.
	 *
	 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly MandatoryAdviceRequestsInterface $requests,
		private readonly SettingsService $settings,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Place the requests for the case the argument names.
	 *
	 * @param mixed $argument `{caseId, caseTypeId}`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
	 */
	#[Override]
	protected function run($argument): void {
		if (is_array($argument) === false) {
			$argument = [];
		}

		$caseId     = (string) ($argument['caseId'] ?? '');
		$caseTypeId = (string) ($argument['caseTypeId'] ?? '');
		if ($caseId === '' || $caseTypeId === '') {
			$this->logger->warning('Dossiq mandatory advice: the job names no case or case type');
			return;
		}

		$place = fn (): array => $this->requests->placeFor(caseId: $caseId, caseTypeId: $caseTypeId, today: $this->time->now());
		try {
			$objectService = $this->settings->getObjectService();
			if ($objectService !== null && method_exists($objectService, 'runAsSystem') === true) {
				$objectService->runAsSystem($place);
				return;
			}

			$place();
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq mandatory advice: placing the requests on case {case} failed',
				['case' => $caseId, 'reason' => $e->getMessage()],
			);
		}
	}//end run()
}//end class
