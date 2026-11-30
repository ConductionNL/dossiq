<?php

/**
 * Dossiq SubstitutionRegistrationNotice.
 *
 * Tells the parties of a newly registered substitution about it. The
 * substitute always hears whom they cover and until when; the absentee hears
 * who covers them when somebody else, a coordinator, registered it. A handler
 * who registered their own substitution already knows, so they get nothing.
 *
 * A notice that cannot be sent never undoes the registration: the row is
 * stored and routes work either way, so a failure is logged and swallowed.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Substitution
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
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Substitution;

use DateTime;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\NotifierInterface;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends the registration notices of one substitution.
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#requirement-substitution-records-must-be-first-class-openregister-objects
 */
class SubstitutionRegistrationNotice {

	/**
	 * Constructor.
	 *
	 * @param IManager        $notificationManager The Nextcloud notification manager.
	 * @param LoggerInterface $logger              The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IManager $notificationManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Notify the parties of a stored substitution.
	 *
	 * @param array<string, mixed> $row The stored substitution (`id`, `absentee`, `substitute`, `startDate`, `endDate`, `createdBy`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#handler-registers-their-own-substitution
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
	 */
	public function send(array $row): void {
		$absentee = trim((string)($row['absentee'] ?? ''));
		$substitute = trim((string)($row['substitute'] ?? ''));
		$createdBy = trim((string)($row['createdBy'] ?? ''));

		if ($substitute !== '') {
			$this->notifyOne(row: $row, recipient: $substitute, role: 'substitute');
		}

		if ($absentee !== '' && $createdBy !== '' && $createdBy !== $absentee) {
			$this->notifyOne(row: $row, recipient: $absentee, role: 'absentee');
		}
	}//end send()

	/**
	 * Send one party's notice, logging rather than throwing on failure.
	 *
	 * @param array<string, mixed> $row       The stored substitution.
	 * @param string               $recipient The user id to notify.
	 * @param string               $role      `substitute` or `absentee`: which wording the recipient reads.
	 *
	 * @return void
	 */
	private function notifyOne(array $row, string $recipient, string $role): void {
		// Nextcloud refuses an empty object id; a row read back without one
		// still gets its notice.
		$objectId = (string)($row['id'] ?? '');
		if ($objectId === '') {
			$objectId = 'registration';
		}

		try {
			$notification = $this->notificationManager->createNotification();
			$notification->setApp(AppIdentity::APP_ID)
				->setUser($recipient)
				->setDateTime(new DateTime())
				->setObject('substitution', $objectId)
				->setSubject(
					NotifierInterface::SUBJECT_SUBSTITUTION_REGISTERED,
					[
						'role' => $role,
						'absentee' => (string)($row['absentee'] ?? ''),
						'substitute' => (string)($row['substitute'] ?? ''),
						'startDate' => (string)($row['startDate'] ?? ''),
						'endDate' => (string)($row['endDate'] ?? ''),
					]
				);
			$this->notificationManager->notify($notification);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Substitution registration notice failed',
				['recipient' => $recipient, 'role' => $role, 'error' => $e->getMessage()]
			);
		}
	}//end notifyOne()
}//end class
