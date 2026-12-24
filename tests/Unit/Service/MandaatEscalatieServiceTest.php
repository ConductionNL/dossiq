<?php

/**
 * Unit tests for MandaatEscalatieService.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Mandate\EscalationHandover;
use OCA\Dossiq\Service\MandaatEscalatieService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\MandaatEscalatieService
 * @covers \OCA\Dossiq\Service\Mandate\EscalationHandover
 * @covers \OCA\Dossiq\Service\Mandate\RoleSeat
 * @covers \OCA\Dossiq\Service\Mandate\RegisterReader
 * @uses \OCA\Dossiq\Service\Support\ConfiguredSchemaWriter
 * @uses \OCA\Dossiq\Service\Support\ObjectSearch
 */
class MandaatEscalatieServiceTest extends TestCase {

	private FakeTermijnStore $objects;

	private MandaatEscalatieService $service;

	/**
	 * The role handover, over the same store.
	 *
	 * @var EscalationHandover
	 */
	private EscalationHandover $handover;

	protected function setUp(): void {
		$this->objects = new FakeTermijnStore();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key): string {
				return match ($key) {
					'register' => 'dossiq',
					'mandaat_schema' => 'mandate',
					'medewerker_rol_toewijzing_schema' => 'medewerkerRolToewijzing',
					'mandaat_escalatie_schema' => 'mandaatEscalatie',
					default => '',
				};
			},
		);
		$this->service = new MandaatEscalatieService($settings, $this->createMock(LoggerInterface::class));
		$this->handover = new EscalationHandover($settings, $this->createMock(LoggerInterface::class));

		// Seed mandates + assignments.
		$this->objects->seed('mandate',
			[
				'id' => 'm-low',
				'mandateeRole' => 'rol-consulent',
				'terms' => ['plafondCents' => 500000, 'decisionTypes' => ['wmo-toekenning']],
				'status' => 'active',
			]
		);
		$this->objects->seed('mandate',
			[
				'id' => 'm-high',
				'mandateeRole' => 'rol-manager',
				'terms' => ['plafondCents' => 2500000, 'decisionTypes' => ['wmo-toekenning']],
				'status' => 'active',
			]
		);
		$this->objects->seed('medewerkerRolToewijzing',
			[
				'userId' => 'carol',
				'roleId' => 'rol-manager',
				'allocationType' => 'primair',
				'validFrom' => '2026-01-01',
			]
		);
	}//end setUp()

	/**
	 * Seed an open escalation of alice's towards carol under m-high, as CaseMandates::escalate() leaves it.
	 *
	 * @param string $caseId Case id.
	 * @param string $reason Escalation reason.
	 *
	 * @return array<string, mixed> The stored row, with its id.
	 */
	private function openEscalation(string $caseId, string $reason): array {
		return $this->objects->seed('mandaatEscalatie',
			[
				'caseId' => $caseId,
				'decisionType' => 'wmo-toekenning',
				'initiatorId' => 'alice',
				'escalationReason' => $reason,
				'targetMandateId' => 'm-high',
				'targetUserId' => 'carol',
				'status' => 'open',
			]
		);
	}//end openEscalation()

	/**
	 * @return void
	 */
	public function testResolveEscalatiePathFindsNextHigherHolder(): void {
		$path = $this->service->resolveEscalatiePath('wmo-toekenning', 'ceiling_exceeded');
		self::assertSame('carol', $path['userId']);
		self::assertSame('m-high', $path['mandaatId']);
	}//end testResolveEscalatiePathFindsNextHigherHolder()

	/**
	 * @return void
	 */
	public function testApproveByCorrectMandateHolder(): void {
		$created = $this->openEscalation('Z/2026/E2', 'non_competent');
		$approved = $this->service->approveEscalatie((string)$created['id'], 'carol');
		self::assertSame('approved', $approved['status']);
	}//end testApproveByCorrectMandateHolder()

	/**
	 * @return void
	 */
	public function testApproveByWrongUserRejects(): void {
		$created = $this->openEscalation('Z/2026/E3', 'non_competent');
		$this->expectException(RuntimeException::class);
		$this->service->approveEscalatie((string)$created['id'], 'bob');
	}//end testApproveByWrongUserRejects()

	/**
	 * @return void
	 */
	public function testRejectEscalatieRecordsReason(): void {
		$created = $this->openEscalation('Z/2026/E4', 'non_competent');
		$rejected = $this->service->rejectEscalatie((string)$created['id'], 'Onvoldoende onderbouwing');
		self::assertSame('rejected', $rejected['status']);
		self::assertSame('Onvoldoende onderbouwing', $rejected['rejectedReason']);
	}//end testRejectEscalatieRecordsReason()

	/**
	 * @return void
	 */
	public function testAutoRerouteOnPersonnelChange(): void {
		$this->openEscalation('Z/2026/E5', 'non_competent');
		$this->openEscalation('Z/2026/E6', 'ceiling_exceeded');

		$count = $this->service->autoRerouteOnPersonnelChange('carol', 'dave');
		self::assertSame(2, $count);

		foreach ($this->objects->store['mandaatEscalatie'] as $row) {
			self::assertSame('dave', $row['targetUserId']);
		}
	}//end testAutoRerouteOnPersonnelChange()
	/**
	 * When the role changes hands, its open escalations go to whoever holds it today: those under
	 * another role's mandate, already decided, or already with a current holder stay put.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function testRerouteForRoleHandsTheOpenEscalationsToTheCurrentHolder(): void {
		$yesterday = (new \DateTimeImmutable('-1 day'))->format('Y-m-d');
		foreach ($this->objects->store['medewerkerRolToewijzing'] as $id => $row) {
			$this->objects->store['medewerkerRolToewijzing'][$id]['validUntil'] = $yesterday;
		}

		$this->objects->seed('medewerkerRolToewijzing', ['userId' => 'frank', 'roleId' => 'rol-manager', 'allocationType' => 'primair', 'validFrom' => $yesterday]);
		$this->objects->seed('medewerkerRolToewijzing', ['userId' => 'erin', 'roleId' => 'rol-manager', 'allocationType' => 'observer']);

		$this->openEscalation('Z/2026/R1', 'non_competent');
		$this->openEscalation('Z/2026/R2', 'ceiling_exceeded');
		$decided = $this->objects->seed('mandaatEscalatie', ['caseId' => 'Z/2026/R3', 'targetMandateId' => 'm-high', 'targetUserId' => 'carol', 'status' => 'approved']);
		$other   = $this->objects->seed('mandaatEscalatie', ['caseId' => 'Z/2026/R4', 'targetMandateId' => 'm-low', 'targetUserId' => 'carol', 'status' => 'open']);
		$current = $this->objects->seed('mandaatEscalatie', ['caseId' => 'Z/2026/R5', 'targetMandateId' => 'm-high', 'targetUserId' => 'erin', 'status' => 'open']);

		self::assertSame(2, $this->handover->rerouteForRole('rol-manager'));

		$byCase = [];
		foreach ($this->objects->store['mandaatEscalatie'] as $row) {
			$byCase[$row['caseId']] = $row;
		}

		foreach (['Z/2026/R1', 'Z/2026/R2'] as $caseId) {
			self::assertSame('frank', $byCase[$caseId]['targetUserId'], 'the primair holder takes it, before the observer');
			self::assertSame('carol', $byCase[$caseId]['previousTargetUserId']);
		}

		self::assertSame('carol', $byCase[$decided['caseId']]['targetUserId']);
		self::assertSame('carol', $byCase[$other['caseId']]['targetUserId']);
		self::assertSame('erin', $byCase[$current['caseId']]['targetUserId']);
		self::assertArrayNotHasKey('previousTargetUserId', $byCase[$current['caseId']]);

		self::assertSame(0, $this->handover->rerouteForRole('rol-manager'), 'a second run finds nothing stale');
	}//end testRerouteForRoleHandsTheOpenEscalationsToTheCurrentHolder()

	/**
	 * Nothing moves to an empty seat, for an unknown role, or for a role without a mandate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function testRerouteForRoleLeavesEscalationsWithoutAHolderInPlace(): void {
		$yesterday = (new \DateTimeImmutable('-1 day'))->format('Y-m-d');
		foreach ($this->objects->store['medewerkerRolToewijzing'] as $id => $row) {
			$this->objects->store['medewerkerRolToewijzing'][$id]['validUntil'] = $yesterday;
		}

		$this->openEscalation('Z/2026/R6', 'non_competent');
		self::assertSame(0, $this->handover->rerouteForRole('rol-manager'));
		self::assertSame(0, $this->handover->rerouteForRole(''));

		$this->objects->seed('medewerkerRolToewijzing', ['userId' => 'gina', 'roleId' => 'rol-unmandated', 'allocationType' => 'primair']);
		self::assertSame(0, $this->handover->rerouteForRole('rol-unmandated'));

		foreach ($this->objects->store['mandaatEscalatie'] as $row) {
			self::assertSame('carol', $row['targetUserId']);
		}
	}//end testRerouteForRoleLeavesEscalationsWithoutAHolderInPlace()

	/**
	 * The path: the highest applicable mandate whose role has a holder, a primair holder before
	 * an observer, a role without holders skipped; no path without configuration or holder.
	 *
	 * @return void
	 */
	public function testTheEscalationPathAndItsDeadEnds(): void {
		$this->objects->seed('mandate', ['id' => 'm-top', 'mandateeRole' => 'rol-nobody', 'terms' => ['plafondCents' => 9000000], 'status' => 'active']);
		$this->objects->seed('mandate', ['id' => 'm-norole', 'terms' => ['plafondCents' => 8000000], 'status' => 'active']);
		$this->objects->seed('medewerkerRolToewijzing', ['userId' => 'dave', 'roleId' => 'rol-manager', 'allocationType' => 'observer']);
		$this->objects->seed('medewerkerRolToewijzing', ['userId' => '', 'roleId' => 'rol-consulent', 'allocationType' => 'primair']);

		self::assertSame(['mandaatId' => 'm-high', 'userId' => 'carol'], $this->service->resolveEscalatiePath('wmo-toekenning'));
		self::assertSame(['mandaatId' => '', 'userId' => ''], $this->service->resolveEscalatiePath('omgevingsvergunning'));

		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'mandaat_schema' => 'mandate', 'medewerker_rol_toewijzing_schema' => 'nobodyHere'][$key] ?? '');
		$service = new MandaatEscalatieService($settings, $logger);
		self::assertSame(['mandaatId' => '', 'userId' => ''], $service->resolveEscalatiePath('wmo-toekenning', 'ceiling_exceeded'));
		self::assertSame([['Mandaat escalation path unresolved', ['decisionType' => 'wmo-toekenning', 'reason' => 'ceiling_exceeded']]], $warnings);

		$bare = $this->createMock(SettingsService::class);
		$bare->method('getObjectService')->willReturn($this->objects);
		$bare->method('getConfigValue')->willReturn('');
		self::assertSame(['mandaatId' => '', 'userId' => ''], (new MandaatEscalatieService($bare, $logger))->resolveEscalatiePath('wmo-toekenning'));
		self::assertCount(1, $warnings, 'an unconfigured store is no dead end to log');
	}//end testTheEscalationPathAndItsDeadEnds()
}//end class
