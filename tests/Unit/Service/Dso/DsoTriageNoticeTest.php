<?php

/**
 * Tests for the DSO triage notification.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Dso;

use OCA\Dossiq\Notification\Notifier;
use OCA\Dossiq\Service\Dso\DsoTriageNotice;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Dso\DsoTriageNotice::class)]
class DsoTriageNoticeTest extends TestCase {

	/**
	 * The users notified, with the subject parameters.
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $sent = [];

	/**
	 * The user whose notification fails, or '' for none.
	 *
	 * @var string
	 */
	private string $failOn = '';

	/**
	 * A configured user is told, with the case and the activities.
	 *
	 * @return void
	 */
	public function testAConfiguredUserIsTold(): void {
		$told = $this->notice(recipient: 'triage', users: ['triage'], groups: [])->tell('case-1', 'va-1', ['Experiment', 'Proef']);

		self::assertSame(1, $told);
		self::assertSame([['triage', Notifier::SUBJECT_DSO_TRIAGE, ['caseId' => 'case-1', 'verzoekId' => 'va-1', 'activities' => 'Experiment, Proef']]], $this->sent);
	}//end testAConfiguredUserIsTold()

	/**
	 * A configured group: every member is told.
	 *
	 * @return void
	 */
	public function testEveryMemberOfAConfiguredGroupIsTold(): void {
		self::assertSame(2, $this->notice(recipient: 'vth', users: [], groups: ['vth' => ['ann', 'bob']])->tell('case-1', 'va-1', ['x']));
		self::assertSame(['ann', 'bob'], array_column($this->sent, 0));
	}//end testEveryMemberOfAConfiguredGroupIsTold()

	/**
	 * Nothing configured: the admins are told, so the verzoek reaches somebody.
	 *
	 * @return void
	 */
	public function testWithoutARecipientTheAdminsAreTold(): void {
		self::assertSame(1, $this->notice(recipient: '', users: [], groups: ['admin' => ['root']])->tell('case-1', 'va-1', ['x']));
		self::assertSame('root', $this->sent[0][0]);
	}//end testWithoutARecipientTheAdminsAreTold()

	/**
	 * An unknown recipient tells nobody, and does not throw.
	 *
	 * @return void
	 */
	public function testAnUnknownRecipientTellsNobody(): void {
		self::assertSame(0, $this->notice(recipient: 'ghost', users: [], groups: [])->tell('case-1', 'va-1', ['x']));
	}//end testAnUnknownRecipientTellsNobody()

	/**
	 * A failing notification is logged, not thrown, and the count says who was told before it failed.
	 *
	 * @return void
	 */
	public function testAFailingNotificationIsLoggedNotThrown(): void {
		$this->failOn = 'bob';
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(
			self::stringContains('DSO triage notification failed'),
			self::callback(static fn (array $context): bool => $context['error'] === 'push down' && $context['case'] === 'case-1')
		);

		$told = $this->notice(recipient: 'vth', users: [], groups: ['vth' => ['ann', 'bob', 'cas']], logger: $logger)->tell('case-1', 'va-1', ['x']);

		self::assertSame(1, $told);
		self::assertSame(['ann'], array_column($this->sent, 0));
	}//end testAFailingNotificationIsLoggedNotThrown()

	/**
	 * The notice over in-memory users and groups.
	 *
	 * @param string                            $recipient The configured recipient.
	 * @param array<int, string>                $users     The user ids that exist.
	 * @param array<string, array<int, string>> $groups    The groups and their members.
	 * @param LoggerInterface|null              $logger    The logger, or a silent one.
	 *
	 * @return DsoTriageNotice
	 */
	private function notice(string $recipient, array $users, array $groups, ?LoggerInterface $logger = null): DsoTriageNotice {
		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(function (): INotification {
			$notification = $this->createMock(INotification::class);
			$state = new \ArrayObject();
			foreach (['setApp', 'setDateTime', 'setObject'] as $method) {
				$notification->method($method)->willReturnSelf();
			}

			$notification->method('setUser')->willReturnCallback(static function (string $uid) use ($notification, $state) {
				$state['user'] = $uid;
				return $notification;
			});
			$notification->method('setSubject')->willReturnCallback(static function (string $subject, array $parameters) use ($notification, $state) {
				$state['subject'] = [$subject, $parameters];
				return $notification;
			});
			$notification->method('getUser')->willReturnCallback(static fn (): string => $state['user']);
			$notification->method('getSubjectParameters')->willReturnCallback(static fn (): array => $state['subject'][1]);
			$notification->method('getSubject')->willReturnCallback(static fn (): string => $state['subject'][0]);

			return $notification;
		});
		$manager->method('notify')->willReturnCallback(function (INotification $notification): void {
			if ($notification->getUser() === $this->failOn) {
				throw new \RuntimeException('push down');
			}

			$this->sent[] = [$notification->getUser(), $notification->getSubject(), $notification->getSubjectParameters()];
		});

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $users, true));

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturnCallback(function (string $gid) use ($groups): ?IGroup {
			if (isset($groups[$gid]) === false) {
				return null;
			}

			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn(array_map(function (string $uid): IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				return $user;
			}, $groups[$gid]));

			return $group;
		});

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($recipient);

		return new DsoTriageNotice(
			notifications: $manager,
			users: $userManager,
			groups: $groupManager,
			appConfig: $appConfig,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
		);
	}//end notice()
}//end class
