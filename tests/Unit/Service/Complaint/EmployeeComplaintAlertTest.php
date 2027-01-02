<?php

/**
 * EmployeeComplaintAlert tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Complaint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Complaint;

use OCA\Dossiq\Notification\Notifier;
use OCA\Dossiq\Service\Complaint\EmployeeAlertAudience;
use OCA\Dossiq\Service\Complaint\EmployeeComplaintAlert;
use OCA\Dossiq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for the employee complaint threshold alert.
 *
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */
#[CoversClass(\OCA\Dossiq\Service\Complaint\EmployeeComplaintAlert::class)]
#[UsesClass(\OCA\Dossiq\Service\Complaint\EmployeeAlertAudience::class)]
#[UsesClass(\OCA\Dossiq\Service\Complaint\EmployeeComplaintCounts::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class EmployeeComplaintAlertTest extends TestCase {

	/**
	 * The instance secret (Nextcloud's system value `secret`).
	 */
	private const SECRET = 'instance-secret-of-this-test';

	/**
	 * The stored app config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The subject parameters sent, per recipient.
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $sent = [];

	/**
	 * The complaint cases the store answers.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $cases = [];

	/**
	 * The last query the store received.
	 *
	 * @var array<string, mixed>
	 */
	private array $query = [];

	/**
	 * Whether the object service is missing.
	 *
	 * @var boolean
	 */
	private bool $noStore = false;

	/**
	 * The member whose notification cannot be sent; '' for none.
	 *
	 * @var string
	 */
	private string $failFor = '';

	/**
	 * What the search by received day answers, when it differs from the search by start date.
	 *
	 * @var list<array<string, mixed>>|null
	 */
	private ?array $receivedCases = null;

	/**
	 * The warnings logged.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * One complaint case about j.jansen.
	 *
	 * @param string $start The start date.
	 *
	 * @return array<string, mixed> The case.
	 */
	private static function complaint(string $start): array {
		return [
			'startDate' => $start,
			'properties' => [['name' => 'betrokkenMedewerker', 'value' => 'j.jansen'], ['name' => 'klachtCategorie', 'value' => 'Bejegening']],
		];
	}//end complaint()

	/**
	 * A user mock.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser The user.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * The alert, wired to in-memory config, store, groups and notifications.
	 *
	 * @return EmployeeComplaintAlert The alert.
	 */
	private function alert(): EmployeeComplaintAlert {
		$test = $this;
		$store = new class($test) {
			/**
			 * @param EmployeeComplaintAlertTest $test The test, holding the cases.
			 */
			public function __construct(private EmployeeComplaintAlertTest $test) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 * @param mixed                ...$scope The read scope.
			 * @return list<array<string, mixed>>
			 */
			public function searchObjects(array $query, mixed ...$scope): array {
				return $this->test->answer(query: $query);
			}
		};
		$settings = $this->createMock(SettingsService::class);
		if ($this->noStore === true) {
			$store = null;
		}

		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => '1', 'case_schema' => '2'][$key] ?? ''
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default
		);
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});

		$hr = $this->createMock(IGroup::class);
		$hr->method('getUsers')->willReturn([$this->user(uid: 'hr'), $this->user(uid: 'both')]);
		$heads = $this->createMock(IGroup::class);
		$heads->method('getUsers')->willReturn([$this->user(uid: 'both'), $this->user(uid: 'head')]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(
			static fn (string $id): ?IGroup => ['hr-coordinators' => $hr, 'department-heads' => $heads][$id] ?? null
		);

		return new EmployeeComplaintAlert(
			settingsService: $settings,
			audience: new EmployeeAlertAudience(groupManager: $groups, appConfig: $appConfig),
			groups: $groups,
			notifications: $this->notifications(),
			appConfig: $appConfig,
			logger: $this->logger()
		);
	}//end alert()

	/**
	 * A logger that records its warnings.
	 *
	 * @return LoggerInterface The logger.
	 */
	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});

		return $logger;
	}//end logger()

	/**
	 * A notification manager that records what it sends.
	 *
	 * @return INotificationManager The manager.
	 */
	private function notifications(): INotificationManager {
		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(function (): INotification {
			$state = new \ArrayObject();
			$notification = $this->createMock(INotification::class);
			foreach (['setApp', 'setDateTime', 'setObject'] as $method) {
				$notification->method($method)->willReturnSelf();
			}

			$notification->method('setUser')->willReturnCallback(function (string $uid) use ($notification, $state): INotification {
				$state['user'] = $uid;
				return $notification;
			});
			$notification->method('setSubject')->willReturnCallback(function (string $subject, array $params) use ($notification, $state): INotification {
				$state['subject'] = $subject;
				$state['params'] = $params;
				return $notification;
			});
			$notification->method('getUser')->willReturnCallback(static fn (): string => (string)$state['user']);
			$notification->method('getSubject')->willReturnCallback(static fn (): string => (string)$state['subject']);
			$notification->method('getSubjectParameters')->willReturnCallback(static fn (): array => (array)$state['params']);

			return $notification;
		});
		$manager->method('notify')->willReturnCallback(function (INotification $notification): void {
			if ($notification->getUser() === $this->failFor) {
				throw new \RuntimeException('Notifications are down');
			}

			$this->sent[] = [$notification->getUser(), $notification->getSubject(), $notification->getSubjectParameters()];
		});

		return $manager;
	}//end notifications()

	/**
	 * The store's answer: the cases, recording the query.
	 *
	 * @param array<string, mixed> $query The query.
	 *
	 * @return list<array<string, mixed>> The cases.
	 */
	public function answer(array $query): array {
		$this->query = $query;
		if (isset($query['receivedAt']) === true && $this->receivedCases !== null) {
			return $this->receivedCases;
		}

		return $this->cases;
	}//end answer()

	/**
	 * The hr coordinator and the department head each hear once, by pseudonym; nobody hears again until the count rises.
	 *
	 * @return void
	 */
	public function testTheAudienceHearsOnceByPseudonymUntilTheCountRises(): void {
		$this->cases = [self::complaint(start: '2026-04-01'), self::complaint(start: '2026-06-01'), self::complaint(start: '2026-08-01')];
		$alert = $this->alert();

		$this->assertSame(expected: 1, actual: $alert->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: ['hr', 'both', 'head'], actual: array_column($this->sent, 0));
		$this->assertSame(expected: Notifier::SUBJECT_EMPLOYEE_COMPLAINT_THRESHOLD, actual: $this->sent[0][1]);
		$this->assertSame(expected: 3, actual: $this->sent[0][2]['count']);
		$this->assertSame(expected: 'Bejegening', actual: $this->sent[0][2]['categories']);
		$this->assertSame(expected: '2026-04-01', actual: $this->sent[0][2]['first']);
		$this->assertSame(expected: 'M-'.strtoupper(substr(hash_hmac('sha256', 'j.jansen', self::SECRET), 0, 6)), actual: $this->sent[0][2]['employee']);
		$this->assertStringNotContainsString(needle: 'jansen', haystack: (string)json_encode($this->sent));
		$this->assertSame(expected: 'klacht-behandeling', actual: $this->query['caseTypeIdentifier'] ?? null);
		$this->assertSame(expected: ['gte' => '2026-02-28', 'lte' => '2026-08-31'], actual: $this->query['startDate'] ?? null);

		$this->sent = [];
		$this->assertSame(expected: 0, actual: $this->alert()->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: [], actual: $this->sent);

		$this->cases[] = self::complaint(start: '2026-08-20');
		$this->assertSame(expected: 1, actual: $this->alert()->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: 4, actual: $this->sent[0][2]['count']);
	}//end testTheAudienceHearsOnceByPseudonymUntilTheCountRises()

	/**
	 * A complaint without a start date counts on the day it was received, and is not counted twice.
	 *
	 * @return void
	 */
	public function testAComplaintWithoutAStartDateCountsOnItsReceivedDay(): void {
		$withStart = [self::complaint(start: '2026-06-01'), self::complaint(start: '2026-08-01')];
		$noStart   = self::complaint(start: '');
		unset($noStart['startDate']);
		$noStart['receivedAt'] = '2026-08-01T09:00:00+00:00';
		$this->cases         = $withStart;
		$this->receivedCases = [$withStart[1], $noStart];

		$this->assertSame(expected: 1, actual: $this->alert()->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: 3, actual: $this->sent[0][2]['count']);
	}//end testAComplaintWithoutAStartDateCountsOnItsReceivedDay()

	/**
	 * Two complaints in six months stay below the threshold, so nobody hears.
	 *
	 * @return void
	 */
	public function testTwoComplaintsStayBelowTheThreshold(): void {
		$this->cases = [self::complaint(start: '2026-08-01'), self::complaint(start: '2026-08-02')];

		$this->assertSame(expected: 0, actual: $this->alert()->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testTwoComplaintsStayBelowTheThreshold()

	/**
	 * Without the object service nothing is read and nobody hears.
	 *
	 * @return void
	 */
	public function testWithoutTheObjectServiceNobodyHears(): void {
		$this->cases = [self::complaint(start: '2026-04-01'), self::complaint(start: '2026-06-01'), self::complaint(start: '2026-08-01')];
		$this->noStore = true;

		$this->assertSame(expected: 0, actual: $this->alert()->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: [], actual: $this->query);
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testWithoutTheObjectServiceNobodyHears()

	/**
	 * An unreadable record of earlier alerts counts as none, and one member who cannot be reached does not stop the others.
	 *
	 * @return void
	 */
	public function testAnUnreadableRecordAndAFailedSendStopNobody(): void {
		$this->cases = [self::complaint(start: '2026-04-01'), self::complaint(start: '2026-06-01'), self::complaint(start: '2026-08-01')];
		$this->config[EmployeeComplaintAlert::ALERTED_KEY] = 'not json';
		$this->failFor = 'both';

		$this->assertSame(expected: 1, actual: $this->alert()->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: ['hr', 'head'], actual: array_column($this->sent, 0));
		$this->assertSame(expected: ['Dossiq complaints: the employee threshold alert could not be sent'], actual: $this->warnings);
	}//end testAnUnreadableRecordAndAFailedSendStopNobody()

	/**
	 * The counts are stored under the keyed hash; a count stored under the old plain hash is read once and moved,
	 * so nobody is alerted twice for the same count.
	 *
	 * @return void
	 */
	public function testACountUnderTheOldPlainHashIsMovedNotAlertedAgain(): void {
		$this->cases = [self::complaint(start: '2026-04-01'), self::complaint(start: '2026-06-01'), self::complaint(start: '2026-08-01')];
		$plain = hash('sha256', 'j.jansen');
		$keyed = hash_hmac('sha256', 'j.jansen', self::SECRET);
		$this->config[EmployeeComplaintAlert::ALERTED_KEY] = (string)json_encode([$plain => 3]);

		$this->assertSame(expected: 0, actual: $this->alert()->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: [], actual: $this->sent);
		$this->assertSame(expected: [$keyed => 3], actual: json_decode($this->config[EmployeeComplaintAlert::ALERTED_KEY], true));

		$this->cases[] = self::complaint(start: '2026-08-20');
		$this->assertSame(expected: 1, actual: $this->alert()->run(secret: self::SECRET, today: '2026-08-31'));
		$this->assertSame(expected: 4, actual: $this->sent[0][2]['count']);
		$this->assertSame(expected: [$keyed => 4], actual: json_decode($this->config[EmployeeComplaintAlert::ALERTED_KEY], true));
	}//end testACountUnderTheOldPlainHashIsMovedNotAlertedAgain()
}//end class
