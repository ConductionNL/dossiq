<?php

/**
 * Dossiq EmployeeComplaintAlert.
 *
 * Tells the employee complaint alert audience (the hr coordinator and the
 * department head, EmployeeAlertAudience) about every employee whose complaint
 * count in the last six months reached the threshold. The notification names
 * the employee only by pseudonym, with the count, the categories and the
 * period. An employee is told about again only when their count rises, so a
 * daily run does not repeat itself. Complaint handlers are never told: the
 * audience is its own groups, not the complaint case's team.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Complaint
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
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Complaint;

use DateTime;
use DateTimeImmutable;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Notification\Notifier;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The employee complaint threshold alert.
 *
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */
class EmployeeComplaintAlert {
	use SearchesObjects;

	/**
	 * The app setting holding the count each employee was last alerted at, as JSON keyed by the employee's keyed hash.
	 */
	public const ALERTED_KEY = 'complaint_employee_alerted';

	/**
	 * Constructor.
	 *
	 * @param SettingsService       $settingsService The app settings, for the object service and the case schema.
	 * @param EmployeeAlertAudience $audience        The groups the alert goes to.
	 * @param IGroupManager         $groups          Finds the audience's members.
	 * @param INotificationManager  $notifications   Sends the alert.
	 * @param IAppConfig            $appConfig       Keeps the counts alerted last.
	 * @param LoggerInterface       $logger          Logs what could not be read or sent.
	 * @param EmployeeComplaintCounts $counts        Counts the complaints per employee.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly EmployeeAlertAudience $audience,
		private readonly IGroupManager $groups,
		private readonly INotificationManager $notifications,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly EmployeeComplaintCounts $counts = new EmployeeComplaintCounts(),
	) {
	}//end __construct()

	/**
	 * Alert the audience about every employee newly at, or further past, the threshold.
	 *
	 * @param string      $secret The instance secret the employee keys and pseudonyms are keyed with.
	 * @param string|null $today  The day, Y-m-d; null for today.
	 *
	 * @return int The number of employees alerted about.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
	 */
	public function run(string $secret, ?string $today = null): int {
		$today = ($today ?? (new DateTimeImmutable('today'))->format('Y-m-d'));
		$signals = $this->counts->keyedWith(secret: $secret)->signals(cases: $this->complaintCases(today: $today), today: $today);
		$fresh = $this->fresh(signals: $signals);
		$this->tell(signals: $fresh);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::ALERTED_KEY, (string)json_encode(array_column($signals, 'count', 'key')));

		return count($fresh);
	}//end run()

	/**
	 * The complaint cases received within the window, read past the read rules: no one is signed in.
	 *
	 * @param string $today The day, Y-m-d.
	 *
	 * @return list<array<string, mixed>> The cases; none when cases are not set up.
	 */
	private function complaintCases(string $today): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return [];
		}

		$start = $this->counts->windowStart(today: $today);
		$base  = ['caseTypeIdentifier' => ComplaintCaseRows::CASE_TYPE, '_limit' => 10000];
		$scope = ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];

		// A case without a start date counts on its received day, so it is fetched by that day too.
		$byReceived = $this->searchCases(scope: $scope, filters: ($base + ['receivedAt' => ['gte' => $start, 'lte' => $today]]));
		$byStart    = $this->searchCases(scope: $scope, filters: ($base + ['startDate' => ['gte' => $start, 'lte' => $today]]));

		return self::eachOnce(cases: [...$byStart, ...$byReceived]);
	}//end complaintCases()

	/**
	 * One search of the complaint cases, past the read rules.
	 *
	 * @param array{objectService: object, register: string, schema: string} $scope   Where to search.
	 * @param array<string, mixed>                                           $filters The filters.
	 *
	 * @return list<array<string, mixed>> The cases.
	 */
	private function searchCases(array $scope, array $filters): array {
		return $this->searchObjectsAsArraysPastReadRules(
			objectService: $scope['objectService'],
			register: $scope['register'],
			schema: $scope['schema'],
			filters: $filters
		);
	}//end searchCases()

	/**
	 * The cases with a case that two searches both returned kept once, by id, else uuid.
	 *
	 * @param list<array<string, mixed>> $cases The cases of both searches.
	 *
	 * @return list<array<string, mixed>> The cases, each once.
	 */
	private static function eachOnce(array $cases): array {
		$once = [];
		foreach ($cases as $case) {
			$once[(string)($case['id'] ?? $case['uuid'] ?? md5((string)json_encode($case)))] = $case;
		}

		return array_values($once);
	}//end eachOnce()

	/**
	 * The signals whose count is above the count the employee was last alerted at.
	 *
	 * A count stored under the old plain-hash key is read as the employee's, so an employee alerted
	 * before the keys were keyed with the instance secret is not alerted again for the same count;
	 * run() then stores it under the keyed hash only.
	 *
	 * @param list<array<string, mixed>> $signals The signals now.
	 *
	 * @return list<array<string, mixed>> The signals to send.
	 */
	private function fresh(array $signals): array {
		$before = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::ALERTED_KEY, '{}'), true);
		if (is_array($before) === false) {
			$before = [];
		}

		$alertedAt = static fn (array $signal): int => (int)($before[$signal['key']] ?? $before[$signal['legacyKey']] ?? 0);

		return array_values(array_filter($signals, static fn (array $signal): bool => (int)$signal['count'] > $alertedAt($signal)));
	}//end fresh()

	/**
	 * Send every audience member one notification per signal.
	 *
	 * @param list<array<string, mixed>> $signals The signals to send.
	 *
	 * @return void
	 */
	private function tell(array $signals): void {
		if ($signals === []) {
			return;
		}

		$members = $this->members();
		foreach ($signals as $signal) {
			foreach ($members as $uid) {
				$this->notify(uid: $uid, signal: $signal);
			}
		}
	}//end tell()

	/**
	 * The user ids in the audience groups, each once.
	 *
	 * @return list<string> The members.
	 */
	private function members(): array {
		$members = [];
		foreach ($this->audience->groups() as $groupId) {
			foreach (($this->groups->get($groupId)?->getUsers() ?? []) as $user) {
				$members[$user->getUID()] = true;
			}
		}

		return array_keys($members);
	}//end members()

	/**
	 * Send one member the alert for one employee.
	 *
	 * @param string               $uid    The member.
	 * @param array<string, mixed> $signal The signal.
	 *
	 * @return void
	 */
	private function notify(string $uid, array $signal): void {
		try {
			$notification = $this->notifications->createNotification();
			$notification->setApp(AppIdentity::APP_ID)->setUser($uid)->setDateTime(new DateTime())
				->setObject('employee_complaints', substr((string)$signal['key'], 0, 32))
				->setSubject(Notifier::SUBJECT_EMPLOYEE_COMPLAINT_THRESHOLD, self::parametersOf(signal: $signal));
			$this->notifications->notify($notification);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq complaints: the employee threshold alert could not be sent', ['user' => $uid, 'error' => $e->getMessage()]);
		}
	}//end notify()

	/**
	 * The notification parameters of a signal: the pseudonym, never the employee.
	 *
	 * @param array<string, mixed> $signal The signal.
	 *
	 * @return array<string, mixed> The parameters.
	 */
	private static function parametersOf(array $signal): array {
		return [
			'employee' => (string)$signal['pseudonym'],
			'count' => (int)$signal['count'],
			'categories' => implode(', ', (array)$signal['categories']),
			'first' => (string)$signal['first'],
			'last' => (string)$signal['last'],
		];
	}//end parametersOf()
}//end class
