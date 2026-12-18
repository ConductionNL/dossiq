<?php

/**
 * Tell the DSO triage desk about a verzoek with an activity no case type answers to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Dso
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/vth-dso-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Dso;

use DateTime;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Notification\Notifier;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The notification a triage case sends (REQ-DSO-013, dossiq#3457).
 *
 * The recipient is the app config value `dso_triage_recipient`: a user id,
 * or a group id whose members are each told. Unset, the admin group is told,
 * so the verzoek always reaches somebody.
 *
 * @spec openspec/specs/vth-dso-integration/spec.md
 */
class DsoTriageNotice {

	/**
	 * The app config key of the user or group the triage desk is.
	 */
	public const RECIPIENT_KEY = 'dso_triage_recipient';

	/**
	 * The app config key of the case type an unmapped verzoek opens.
	 */
	public const CASE_TYPE_KEY = 'dso_triage_case_type';

	/**
	 * Constructor.
	 *
	 * @param INotificationManager $notifications The notification manager
	 * @param IUserManager         $users         To tell a user id from a group id
	 * @param IGroupManager        $groups        The group the desk may be
	 * @param IAppConfig           $appConfig     Where the recipient is configured
	 * @param LoggerInterface      $logger        The logger
	 */
	public function __construct(
		private readonly INotificationManager $notifications,
		private readonly IUserManager $users,
		private readonly IGroupManager $groups,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Tell the triage desk which activities of a verzoek no case type answers to.
	 *
	 * A failure to notify is logged, never thrown: the case already exists.
	 *
	 * @param string             $caseId     The case the verzoek became
	 * @param string             $verzoekId  The intake record's UUID
	 * @param array<int, string> $activities The unmapped activities, by name
	 *
	 * @return int How many people were told
	 *
	 * @spec openspec/specs/vth-dso-integration/spec.md
	 */
	public function tell(string $caseId, string $verzoekId, array $activities): int {
		$this->logger->warning(
			'Dossiq: DSO verzoek {verzoek} carries activities no case type answers to: {activities}',
			['app' => AppIdentity::APP_ID, 'verzoek' => $verzoekId, 'case' => $caseId, 'activities' => implode(', ', $activities)]
		);

		$told = 0;
		try {
			foreach ($this->recipients() as $uid) {
				$notification = $this->notifications->createNotification();
				$notification->setApp(AppIdentity::APP_ID)
					->setUser($uid)
					->setDateTime(new DateTime())
					->setObject('case', $caseId)
					->setSubject(
						Notifier::SUBJECT_DSO_TRIAGE,
						['caseId' => $caseId, 'verzoekId' => $verzoekId, 'activities' => implode(', ', $activities)]
					);
				$this->notifications->notify($notification);
				$told++;
			}
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: the DSO triage notification failed: {error}',
				['app' => AppIdentity::APP_ID, 'error' => $e->getMessage(), 'case' => $caseId]
			);
		}

		return $told;
	}//end tell()

	/**
	 * The user ids the desk is: the configured user, the configured group's
	 * members, or the admin group when nothing is configured.
	 *
	 * @return array<int, string>
	 */
	private function recipients(): array {
		$configured = trim($this->appConfig->getValueString(app: AppIdentity::APP_ID, key: self::RECIPIENT_KEY, default: ''));
		if ($configured !== '' && $this->users->userExists($configured) === true) {
			return [$configured];
		}

		$groupId = $configured;
		if ($groupId === '') {
			$groupId = 'admin';
		}

		$group = $this->groups->get($groupId);
		if ($group === null) {
			$this->logger->warning(
				'Dossiq: the DSO triage recipient {recipient} is neither a user nor a group, so nobody was told',
				['app' => AppIdentity::APP_ID, 'recipient' => $configured]
			);
			return [];
		}

		return array_values(array_map(static fn ($user): string => $user->getUID(), $group->getUsers()));
	}//end recipients()
}//end class
