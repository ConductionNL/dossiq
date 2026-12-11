<?php

/**
 * Dossiq AdviceBottleneckSignalTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Notification\Notifier;
use OCA\Dossiq\Service\Cases\CaseRebindGate;
use OCA\Dossiq\Service\Consultation\AdviceBottleneckNotice;
use OCA\Dossiq\Service\Consultation\AdviceBottleneckSignal;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Consultation\ConsultationTerms;
use OCA\Dossiq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The coordinator's daily advice bottleneck signal (dossiq#5293).
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */
class AdviceBottleneckSignalTest extends TestCase {

	/**
	 * The notifications sent, as [user, subject, parameters].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $sent = [];

	/**
	 * The stored app settings.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * A newly flagged body is told to every coordinator; a body flagged at the last run is not told again.
	 *
	 * @return void
	 */
	public function testOnlyANewlyFlaggedBodyIsSignalledToEveryCoordinator(): void {
		$this->config[AdviceBottleneckSignal::SIGNALLED_KEY] = '["Brandweer"]';
		$signal = $this->signal(
			coordinators: ['coord-a', 'coord-b'],
			signals: [
				['adviceAuthority' => 'Brandweer', 'overdue' => 3, 'averageDays' => 12.0, 'previousAverageDays' => 9.0],
				['adviceAuthority' => 'Welstandscommissie', 'overdue' => 8, 'averageDays' => 25.0, 'previousAverageDays' => 10.0],
			]
		);

		self::assertSame(expected: 1, actual: $signal->run());
		self::assertSame(expected: ['coord-a', 'coord-b'], actual: array_column($this->sent, 0));
		self::assertSame(expected: Notifier::SUBJECT_ADVICE_BOTTLENECK, actual: $this->sent[0][1]);
		self::assertSame(
			expected: ['adviceAuthority' => 'Welstandscommissie', 'overdue' => 8, 'averageDays' => '25', 'previousAverageDays' => '10'],
			actual: $this->sent[0][2]
		);
		self::assertSame(expected: '["Brandweer","Welstandscommissie"]', actual: $this->config[AdviceBottleneckSignal::SIGNALLED_KEY]);
	}//end testOnlyANewlyFlaggedBodyIsSignalledToEveryCoordinator()

	/**
	 * A body that dropped below the threshold is forgotten, so passing it again is a new signal.
	 *
	 * @return void
	 */
	public function testABodyThatRecoveredIsForgotten(): void {
		$this->config[AdviceBottleneckSignal::SIGNALLED_KEY] = '["Brandweer"]';

		self::assertSame(expected: 0, actual: $this->signal(coordinators: ['coord-a'], signals: [])->run());
		self::assertSame(expected: [], actual: $this->sent);
		self::assertSame(expected: '[]', actual: $this->config[AdviceBottleneckSignal::SIGNALLED_KEY]);
	}//end testABodyThatRecoveredIsForgotten()

	/**
	 * Without a coordinators group nobody is told, and the run does not fail.
	 *
	 * @return void
	 */
	public function testWithoutCoordinatorsNobodyIsTold(): void {
		$signal = $this->signal(
			coordinators: null,
			signals: [['adviceAuthority' => 'Welstandscommissie', 'overdue' => 1, 'averageDays' => 5.0, 'previousAverageDays' => '–']]
		);

		self::assertSame(expected: 1, actual: $signal->run());
		self::assertSame(expected: [], actual: $this->sent);
	}//end testWithoutCoordinatorsNobodyIsTold()

	/**
	 * The signal under test, its figures given.
	 *
	 * @param array<int, string>|null          $coordinators The coordinators group's members, or null for no group.
	 * @param array<int, array<string, mixed>> $signals      The flagged bodies now.
	 *
	 * @return AdviceBottleneckSignal&MockObject
	 */
	private function signal(?array $coordinators, array $signals): AdviceBottleneckSignal {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$group  = null;
		if ($coordinators !== null) {
			$group = $this->createMock(originalClassName: IGroup::class);
			$group->method('getUsers')->willReturn(
				array_map(
					function (string $uid): IUser {
						$user = $this->createMock(originalClassName: IUser::class);
						$user->method('getUID')->willReturn($uid);
						return $user;
					},
					$coordinators
				)
			);
		}

		$groups->method('get')->with(CaseRebindGate::COORDINATOR_GROUP)->willReturn($group);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		$notifications = $this->createMock(originalClassName: INotificationManager::class);
		$notifications->method('createNotification')->willReturnCallback(fn (): INotification => $this->notification());

		$signal = $this->getMockBuilder(className: AdviceBottleneckSignal::class)
			->setConstructorArgs(
				[
					$this->createMock(originalClassName: ConsultationRepository::class),
					$this->createMock(originalClassName: ConsultationTerms::class),
					$this->createMock(originalClassName: SettingsService::class),
					new AdviceBottleneckNotice(groups: $groups, notifications: $notifications, logger: $this->createMock(originalClassName: LoggerInterface::class)),
					$appConfig,
					$this->createMock(originalClassName: LoggerInterface::class),
				]
			)
			->onlyMethods(['signals', 'arm'])
			->getMock();
		$signal->method('signals')->willReturn($signals);

		return $signal;
	}//end signal()

	/**
	 * A notification that records its user, subject and parameters into $this->sent on setSubject.
	 *
	 * @return INotification
	 */
	private function notification(): INotification {
		$notification = $this->createMock(originalClassName: INotification::class);
		$user         = '';
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setUser')->willReturnCallback(
			function (string $uid) use (&$user, $notification): INotification {
				$user = $uid;
				return $notification;
			}
		);
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters) use (&$user, $notification): INotification {
				$this->sent[] = [$user, $subject, $parameters];
				return $notification;
			}
		);

		return $notification;
	}//end notification()
}//end class
