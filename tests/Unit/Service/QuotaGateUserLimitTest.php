<?php

/**
 * QuotaGate: the user limit of an organisation refuses the next user and names the limit.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-the-quota-card-and-the-refusal-read-the-same-limits-req-tq-enf-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\QuotaGate;
use OCA\Dossiq\Service\QuotaLimitLabel;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TenantContext;
use OCA\Dossiq\Service\TenantQuotaService;
use OCA\Dossiq\Tests\Unit\Service\Transitions\SourceL10n;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(QuotaGate::class)]
#[UsesClass(QuotaLimitLabel::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
class QuotaGateUserLimitTest extends TestCase {

	/**
	 * Build a gate over a tenant whose `active_users` quota row is the one given.
	 *
	 * The quota service keeps its own decision logic; only the read of the row is answered.
	 *
	 * @param array<string, mixed> $quota The `active_users` quota row.
	 *
	 * @return QuotaGate
	 */
	private function gate(array $quota): QuotaGate {
		$quotas = $this->createPartialMock(TenantQuotaService::class, ['getQuota']);
		$quotas->method('getQuota')->willReturn($quota);

		$tenant = $this->createMock(TenantContext::class);
		$tenant->method('isBound')->willReturn(true);
		$tenant->method('getTenantId')->willReturn('tenant-1');
		$tenant->method('getTenant')->willReturn(['tier' => 'basic']);

		return new QuotaGate(
			quotas: $quotas,
			tenant: $tenant,
			settings: $this->createMock(SettingsService::class),
			notifications: $this->createMock(INotificationManager::class),
			l10n: new SourceL10n(),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end gate()

	/**
	 * With a limit of 5 enforced as `block` and 5 users counted, the sixth is refused and the
	 * refusal names "5 users", the number the quota card shows.
	 *
	 * @return void
	 */
	public function testTheSixthUserPastAFiveUserLimitIsRefusedNamingFiveUsers(): void {
		$refusal = $this->gate(['limit' => 5, 'currentUsage' => 5, 'enforcement' => 'block'])->refusal(quotaType: 'active_users');

		$this->assertNotNull($refusal);
		$this->assertSame('Your organisation reached its limit of 5 users on the basic plan.', $refusal['message']);
		$this->assertSame('active_users', $refusal['quotaType']);
		$this->assertSame(5, $refusal['limit']);
	}//end testTheSixthUserPastAFiveUserLimitIsRefusedNamingFiveUsers()

	/**
	 * The fifth user still fits under the same limit, so nothing is refused.
	 *
	 * @return void
	 */
	public function testTheFifthUserUnderAFiveUserLimitIsNotRefused(): void {
		$this->assertNull($this->gate(['limit' => 5, 'currentUsage' => 4, 'enforcement' => 'block'])->refusal(quotaType: 'active_users'));
	}//end testTheFifthUserUnderAFiveUserLimitIsNotRefused()
}//end class
