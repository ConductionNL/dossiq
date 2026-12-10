<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\MandaatGebruikService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The case's mandate audit trail reads the uses decidiq recorded beside the local rows.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
final class MandaatGebruikDecidiqTrailTest extends TestCase {

	/**
	 * The service with no local store and the given decidiq adapter.
	 *
	 * @param DecidiqMandates|null $decidiq The adapter, or null.
	 *
	 * @return MandaatGebruikService
	 */
	private function service(?DecidiqMandates $decidiq): MandaatGebruikService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('');

		return new MandaatGebruikService(settingsService: $settings, logger: new NullLogger(), decidiq: $decidiq);
	}//end service()

	/**
	 * Decidiq's uses come back in the local row shape, amounts in cents, marked with their source.
	 *
	 * @return void
	 */
	public function testTheTrailCarriesDecidiqUses(): void {
		$decidiq = $this->createMock(DecidiqMandates::class);
		$decidiq->method('usesOf')->willReturnCallback(
			static fn (string $caseId): ?array => [
				['id' => 'use-1', 'actor' => 'anna', 'act' => 'sign', 'subject' => $caseId, 'amount' => 125.5, 'allocation' => 'del-7', 'usedAt' => '2026-12-07T10:00:00+00:00'],
				['id' => 'use-2', 'actor' => 'bob', 'act' => 'sign', 'subject' => $caseId, 'amount' => null, 'allocation' => 'del-8', 'usedAt' => '2026-12-07T11:00:00+00:00'],
			]
		);

		$this->assertSame(
			[
				['id' => 'use-1', 'caseId' => 'case-1', 'mandateId' => 'del-7', 'userId' => 'anna', 'moment' => '2026-12-07T10:00:00+00:00', 'act' => 'sign', 'amountCents' => 12550, 'source' => 'decidiq'],
				['id' => 'use-2', 'caseId' => 'case-1', 'mandateId' => 'del-8', 'userId' => 'bob', 'moment' => '2026-12-07T11:00:00+00:00', 'act' => 'sign', 'amountCents' => null, 'source' => 'decidiq'],
			],
			$this->service(decidiq: $decidiq)->getDecisionAuditTrail(caseId: 'case-1')
		);
	}//end testTheTrailCarriesDecidiqUses()

	/**
	 * Without decidiq, or with a decidiq that cannot answer, the trail is the local rows alone.
	 *
	 * @return void
	 */
	public function testWithoutDecidiqTheTrailIsLocalOnly(): void {
		$this->assertSame([], $this->service(decidiq: null)->getDecisionAuditTrail(caseId: 'case-1'));

		$silent = $this->createMock(DecidiqMandates::class);
		$silent->method('usesOf')->willReturn(null);
		$this->assertSame([], $this->service(decidiq: $silent)->getDecisionAuditTrail(caseId: 'case-1'));
	}//end testWithoutDecidiqTheTrailIsLocalOnly()
}//end class
