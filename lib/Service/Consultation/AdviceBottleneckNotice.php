<?php

/**
 * Dossiq AdviceBottleneckNotice.
 *
 * Sends the coordinators the advice bottleneck signal (dossiq#5293): one
 * Nextcloud notification per coordinator per advisory body, worded by
 * {@see Notifier} under {@see Notifier::SUBJECT_ADVICE_BOTTLENECK}.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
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
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use DateTime;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Notification\Notifier;
use OCA\Dossiq\Service\Cases\CaseRebindGate;
use OCP\IGroupManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tells every coordinator about each flagged advisory body.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */
class AdviceBottleneckNotice {

	/**
	 * Constructor.
	 *
	 * @param IGroupManager        $groups        Finds the coordinators.
	 * @param INotificationManager $notifications Sends the signal.
	 * @param LoggerInterface      $logger        Logs what could not be sent.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IGroupManager $groups,
		private readonly INotificationManager $notifications,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Send every coordinator one notification per flagged advisory body.
	 *
	 * @param array<int, array<string, mixed>> $signals The flagged bodies' rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 */
	public function tellCoordinators(array $signals): void {
		if ($signals === []) {
			return;
		}

		$coordinators = $this->coordinators();
		foreach ($signals as $signal) {
			foreach ($coordinators as $uid) {
				$this->notify(uid: $uid, signal: $signal);
			}
		}
	}//end tellCoordinators()

	/**
	 * The user ids in the coordinators group.
	 *
	 * @return array<int, string> The coordinators.
	 */
	private function coordinators(): array {
		$group = $this->groups->get(CaseRebindGate::COORDINATOR_GROUP);
		if ($group === null) {
			return [];
		}

		return array_map(static fn ($user): string => $user->getUID(), array_values($group->getUsers()));
	}//end coordinators()

	/**
	 * Send one coordinator the signal for one advisory body.
	 *
	 * @param string               $uid    The coordinator.
	 * @param array<string, mixed> $signal The flagged body's row.
	 *
	 * @return void
	 */
	private function notify(string $uid, array $signal): void {
		$body = (string) $signal['adviceAuthority'];
		try {
			$notification = $this->notifications->createNotification();
			$notification
				->setApp(AppIdentity::APP_ID)
				->setUser($uid)
				->setDateTime(new DateTime())
				->setObject('advisory_body', substr(sha1($body), 0, 32))
				->setSubject(
					Notifier::SUBJECT_ADVICE_BOTTLENECK,
					[
						'adviceAuthority'     => $body,
						'overdue'             => (int) ($signal['overdue'] ?? 0),
						'averageDays'         => (string) ($signal['averageDays'] ?? '–'),
						'previousAverageDays' => (string) ($signal['previousAverageDays'] ?? '–'),
					]
				);
			$this->notifications->notify($notification);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq advice: the bottleneck signal could not be sent', ['user' => $uid, 'body' => $body, 'error' => $e->getMessage()]);
		}
	}//end notify()

}//end class
