<?php

/**
 * QuotaGate edges: no quota row, a failed administrator lookup, a failed notice.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-tenant-past-its-hard-quota-cannot-create-more-req-tq-enf-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\QuotaGate;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TenantContext;
use OCA\Dossiq\Service\TenantQuotaService;
use OCP\IL10N;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * REQ-TQ-ENF-01 edges.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\QuotaGate::class)]
#[UsesClass(\OCA\Dossiq\Service\QuotaLimitLabel::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
class QuotaGateCoverageTest extends TestCase {

	private const TENANT = 'tenant-1';

	/**
	 * Build a gate.
	 *
	 * @param array<string, mixed>|null $quota         The quota row getQuota answers.
	 * @param array<string, mixed>      $consumed      What consume answers.
	 * @param object|null               $objectService What getObjectService answers.
	 * @param INotificationManager|null $notifications The notification manager.
	 * @param LoggerInterface|null      $logger        The logger.
	 *
	 * @return QuotaGate
	 */
	private function gate(
		?array $quota,
		array $consumed = [],
		?object $objectService = null,
		?INotificationManager $notifications = null,
		?LoggerInterface $logger = null,
	): QuotaGate {
		$quotas = $this->createMock(originalClassName: TenantQuotaService::class);
		$quotas->method('getQuota')->willReturn($quota);
		$quotas->method('consume')->willReturn($consumed);

		$tenant = $this->createMock(originalClassName: TenantContext::class);
		$tenant->method('isBound')->willReturn(true);
		$tenant->method('getTenantId')->willReturn(self::TENANT);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);

		return new QuotaGate(
			quotas: $quotas,
			tenant: $tenant,
			settings: $settings,
			notifications: $notifications ?? $this->createMock(originalClassName: INotificationManager::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			logger: $logger ?? $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end gate()

	/**
	 * A tenant with no row for the quota is not refused.
	 *
	 * @return void
	 */
	public function testNoQuotaRowIsNotRefused(): void {
		$this->assertNull($this->gate(quota: null)->refusal(quotaType: 'cases_per_month'));
	}//end testNoQuotaRowIsNotRefused()

	/**
	 * A quota without a limit counts but never notifies.
	 *
	 * @return void
	 */
	public function testRecordWithoutLimitSendsNoNotice(): void {
		$notifications = $this->createMock(originalClassName: INotificationManager::class);
		$notifications->expects($this->never())->method('createNotification');

		$this->gate(quota: ['currentUsage' => 10], consumed: ['currentUsage' => 11], notifications: $notifications)
			->record(quotaType: 'cases_per_month');
	}//end testRecordWithoutLimitSendsNoNotice()

	/**
	 * Crossing the soft limit without an ObjectService finds no administrators.
	 *
	 * @return void
	 */
	public function testCrossingWithoutObjectServiceNotifiesNobody(): void {
		$notifications = $this->createMock(originalClassName: INotificationManager::class);
		$notifications->expects($this->never())->method('createNotification');

		$this->gate(
			quota: ['limit' => 10, 'currentUsage' => 7, 'softLimitWarningPercent' => 80],
			consumed: ['currentUsage' => 8],
			objectService: null,
			notifications: $notifications,
		)->record(quotaType: 'cases_per_month');
	}//end testCrossingWithoutObjectServiceNotifiesNobody()

	/**
	 * A failed administrator lookup is logged and sends nothing.
	 *
	 * @return void
	 */
	public function testFailedAdminLookupIsLogged(): void {
		$register = new class {
			/**
			 * @param array<string, mixed> $config
			 * @return never
			 */
			public function findAll(array $config): array {
				throw new RuntimeException('register down');
			}
		};
		$notifications = $this->createMock(originalClassName: INotificationManager::class);
		$notifications->expects($this->never())->method('createNotification');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: tenant administrators lookup failed, no soft quota notice sent',
			['exception' => 'register down']
		);

		$this->gate(
			quota: ['limit' => 10, 'currentUsage' => 7],
			consumed: ['currentUsage' => 8],
			objectService: $register,
			notifications: $notifications,
			logger: $logger,
		)->record(quotaType: 'cases_per_month');
	}//end testFailedAdminLookupIsLogged()

	/**
	 * A failed notice to one administrator is logged and the next one still gets theirs.
	 *
	 * @return void
	 */
	public function testFailedNoticeIsLoggedAndOthersStillSent(): void {
		$register = new class {
			/**
			 * @param array<string, mixed> $config
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config): array {
				return [
					['userRef' => 'alice', 'role' => 'tenant_admin'],
					['userRef' => 'bob', 'role' => 'tenant_admin'],
				];
			}
		};

		$notified = [];
		$notifications = $this->createMock(originalClassName: INotificationManager::class);
		$notifications->method('createNotification')->willReturnCallback(function (): INotification {
			$notification = $this->createMock(originalClassName: INotification::class);
			$notification->method('setApp')->willReturnSelf();
			$notification->method('setDateTime')->willReturnSelf();
			$notification->method('setObject')->willReturnSelf();
			$notification->method('setSubject')->willReturnSelf();
			$notification->method('setUser')->willReturnCallback(
				function (string $user) use ($notification): INotification {
					if ($user === 'alice') {
						throw new RuntimeException('bad user');
					}
					return $notification;
				}
			);
			return $notification;
		});
		$notifications->method('notify')->willReturnCallback(
			function (INotification $n) use (&$notified): void {
				$notified[] = $n;
			}
		);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: soft quota notice failed',
			['tenantId' => self::TENANT, 'user' => 'alice', 'exception' => 'bad user']
		);

		$this->gate(
			quota: ['limit' => 10, 'currentUsage' => 7],
			consumed: ['currentUsage' => 8],
			objectService: $register,
			notifications: $notifications,
			logger: $logger,
		)->record(quotaType: 'cases_per_month');

		$this->assertCount(1, $notified);
	}//end testFailedNoticeIsLoggedAndOthersStillSent()
}//end class
