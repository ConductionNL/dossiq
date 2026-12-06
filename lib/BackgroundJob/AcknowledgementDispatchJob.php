<?php

/**
 * Dossiq acknowledgement dispatch job.
 *
 * Sends the ontvangstbevestiging off the request thread, so an unreachable mail
 * transport never stops a case being created, and retries a failure rather than
 * dropping it.
 *
 * THE RETRY IS A RE-QUEUE, NOT A LOOP. `QueuedJob` runs once and is removed, so
 * a failed attempt queues the next one with the attempt number raised. Sleeping
 * inside the job would hold a background worker for the duration and still lose
 * the work if the worker is restarted.
 *
 * A SPENT RETRY BUDGET IS A STATE ON THE CASE. Not an error line: a statutory
 * duty somebody now has to perform by hand needs a case they can find, which is
 * what {@see AcknowledgementService::recordFailedAttempt()} writes.
 *
 * IT RUNS WITH NO USER, IN OPENREGISTER'S SYSTEM SCOPE. Cron has no user and
 * OpenRegister refuses a write from nobody, and it ran as the background service
 * account for that. But a case filed from the portal belongs to the portal's
 * organisation, and a named user outside it does not see the case, so every
 * such acknowledgement failed with "We could not read the case" (seen live,
 * 3 Dec 2026). OpenRegister lifts the organisation filter only for the system
 * with no user, so the run clears the session for its duration, as
 * IntakeObligationLapseJob does. It touches only the case named by id.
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
 * @spec openspec/specs/burger-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\AcknowledgementServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Confirms receipt of one case, and queues the next attempt when it fails.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */
class AcknowledgementDispatchJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                    $time            The time factory.
	 * @param AcknowledgementServiceInterface $acknowledgement The acknowledgement of receipt.
	 * @param IJobList                        $jobList         The job list, for the next attempt.
	 * @param LoggerInterface                 $logger          The logger.
	 * @param SettingsService                 $settings        Gives OpenRegister's object service, for the system scope.
	 * @param IUserSession                    $userSession     Cleared for the run, so the system scope holds.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly AcknowledgementServiceInterface $acknowledgement,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
		private readonly SettingsService $settings,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Confirm receipt of one case.
	 *
	 * @param mixed $argument The job argument; expects `caseId` and `attempt`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	#[Override]
	protected function run($argument): void {
		$previous = $this->userSession->getUser();
		$this->userSession->setVolatileActiveUser(null);
		try {
			$this->asSystem(operation: fn () => $this->work(argument: $argument));
		} finally {
			$this->userSession->setVolatileActiveUser($previous);
		}
	}//end run()

	/**
	 * Run an operation in OpenRegister's system scope, or as it is when OpenRegister is not there.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return void
	 */
	private function asSystem(callable $operation): void {
		$objectService = $this->settings->getObjectService();
		if ($objectService !== null && method_exists($objectService, 'runAsSystem') === true) {
			$objectService->runAsSystem($operation);
			return;
		}

		$operation();
	}//end asSystem()

	/**
	 * Confirm receipt of one case, in the system scope.
	 *
	 * @param mixed $argument The job argument; expects `caseId` and `attempt`.
	 *
	 * @return void
	 */
	private function work(mixed $argument): void {
		$job = $this->jobOf(argument: $argument);
		if ($job === null) {
			return;
		}

		$this->deliver(caseId: $job['caseId'], attempt: $job['attempt']);
	}//end work()

	/**
	 * The case and attempt the job argument names, or null (with a warning) when it names none.
	 *
	 * @param mixed $argument The queued job argument.
	 *
	 * @return array{caseId: string, attempt: int}|null
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	private function jobOf(mixed $argument): ?array {
		if (is_array($argument) === false) {
			$this->logger->warning('Dossiq acknowledgement: the job was queued without an argument');

			return null;
		}

		$caseId = (string)($argument['caseId'] ?? '');
		if ($caseId === '') {
			$this->logger->warning('Dossiq acknowledgement: the job names no case');

			return null;
		}

		return ['caseId' => $caseId, 'attempt' => max(1, (int)($argument['attempt'] ?? 1))];
	}//end jobOf()

	/**
	 * Deliver the acknowledgement, and record a failed attempt (retrying where that is still allowed).
	 *
	 * @param string $caseId  The case.
	 * @param int    $attempt Which attempt this is.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	private function deliver(string $caseId, int $attempt): void {
		$job = ['caseId' => $caseId, 'attempt' => $attempt];
		try {
			$this->acknowledgement->acknowledge(caseId: $caseId, attempt: $attempt);
		} catch (RefusedException $e) {
			$this->fail(job: $job, sentence: $e->getSentence());
		} catch (Throwable $e) {
			$this->fail(job: $job, sentence: 'The acknowledgement of receipt could not be delivered.');
			$this->logger->error(
				'Dossiq acknowledgement: delivery for case {case} threw',
				['case' => $caseId, 'attempt' => $attempt, 'reason' => $e->getMessage()],
			);
		}//end try
	}//end deliver()

	/**
	 * Record the failed attempt, and queue the next one when one is due.
	 *
	 * @param array{caseId: string, attempt: int} $job      The case UUID, and which attempt failed.
	 * @param string                              $sentence What went wrong, as one sentence.
	 *
	 * @return void
	 */
	private function fail(array $job, string $sentence): void {
		$again = $this->acknowledgement->recordFailedAttempt(
			caseId: $job['caseId'],
			sentence: $sentence,
			attempt: $job['attempt'],
		);

		if ($again === false) {
			return;
		}

		$this->jobList->add(
			self::class,
			['caseId' => $job['caseId'], 'attempt' => ($job['attempt'] + 1)]
		);
	}//end fail()
}//end class
