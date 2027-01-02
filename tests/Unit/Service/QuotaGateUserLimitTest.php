<?php

/**
 * The user limit set on the organisation refuses the next user
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/tenant-quotas/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\QuotaGate;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TenantContext;
use OCA\Dossiq\Service\TenantQuotaService;
use OCP\IL10N;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Adding a user past the organisation's user limit.
 */
#[CoversClass(\OCA\Dossiq\Service\QuotaGate::class)]
#[UsesClass(\OCA\Dossiq\Service\QuotaLimitLabel::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\TenantQuotaService::class)]
class QuotaGateUserLimitTest extends TestCase {

	/**
	 * A gate for a bound tenant whose active_users quota is the given row.
	 *
	 * @param array<string, mixed> $quota The quota row.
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

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static fn (string $singular, string $plural, int $count): string => str_replace('%n', (string)$count, $count === 1 ? $singular : $plural)
		);

		return new QuotaGate(
			quotas: $quotas,
			tenant: $tenant,
			settings: $this->createMock(SettingsService::class),
			notifications: $this->createMock(INotificationManager::class),
			l10n: $l10n,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end gate()

	/**
	 * A new tenant user consumes the active_users quota.
	 *
	 * @return void
	 */
	public function testANewTenantUserConsumesTheActiveUsersQuota(): void {
		self::assertSame('active_users', $this->gate(quota: [])->quotaTypeFor('tenantUser'));
	}//end testANewTenantUserConsumesTheActiveUsersQuota()

	/**
	 * With 5 of 5 users counted and the quota blocking, the sixth user is refused, naming "5 users".
	 *
	 * @return void
	 */
	public function testTheSixthUserIsRefusedNamingFiveUsers(): void {
		$refusal = $this->gate(quota: ['limit' => 5, 'currentUsage' => 5, 'enforcement' => 'block'])
			->refusal(quotaType: 'active_users');

		self::assertSame('Your organisation reached its limit of 5 users on the basic plan.', $refusal['message']);
		self::assertSame(5, $refusal['limit']);
		self::assertSame('active_users', $refusal['quotaType']);
	}//end testTheSixthUserIsRefusedNamingFiveUsers()

	/**
	 * The fifth user still fits, and a quota that only warns never refuses.
	 *
	 * @return void
	 */
	public function testTheFifthUserFitsAndAWarningQuotaNeverRefuses(): void {
		self::assertNull($this->gate(quota: ['limit' => 5, 'currentUsage' => 4, 'enforcement' => 'block'])->refusal(quotaType: 'active_users'));
		self::assertNull($this->gate(quota: ['limit' => 5, 'currentUsage' => 5, 'enforcement' => 'warn'])->refusal(quotaType: 'active_users'));
	}//end testTheFifthUserFitsAndAWarningQuotaNeverRefuses()
}//end class
