<?php

/**
 * Unit tests for RoleHolders: the accounts whose assignment names the role on the day.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Mandate\RoleHolders;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Mandate\RoleHolders::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class RoleHoldersTest extends TestCase {

	/**
	 * Holders over a fake object store.
	 *
	 * @param array<int, array<string, mixed>>|null $rows   The assignments; null when the store throws.
	 * @param array<string, string>                 $config The config values.
	 *
	 * @return RoleHolders
	 */
	private function holders(?array $rows, array $config=['register' => 'dossiq', 'medewerker_rol_toewijzing_schema' => 'medewerkerRolToewijzing']): RoleHolders {
		$store = new class ($rows) {
			public function __construct(private ?array $rows) {
			}

			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				if ($this->rows === null) {
					throw new RuntimeException('index down');
				}

				$role = ($filters['roleId'] ?? null);
				return array_values(array_filter($this->rows, static fn (array $row): bool => $role === null || ($row['roleId'] ?? '') === $role));
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new RoleHolders($settings, $this->createMock(LoggerInterface::class));
	}//end holders()

	public function testOnlyAssignmentsValidOnTheDayCountEachAccountOnce(): void {
		$holders = $this->holders(
			[
				['userId' => 'pieter', 'roleId' => 'r-vv', 'validFrom' => '2026-01-01'],
				['userId' => 'pieter', 'roleId' => 'Vergunningverlener'],
				['userId' => 'anna', 'roleId' => 'r-vv', 'validFrom' => '2026-12-01', 'validUntil' => '2026-12-31T00:00:00Z'],
				['userId' => 'kees', 'roleId' => 'r-vv', 'validUntil' => '2026-11-30'],
				['userId' => 'joost', 'roleId' => 'r-vv', 'validFrom' => '2027-01-01'],
				['userId' => '', 'roleId' => 'r-vv'],
				['userId' => 'els', 'roleId' => 'r-intake'],
				['userId' => 12345, 'roleId' => 'r-vv'],
			]
		);

		$this->assertSame(['pieter', 'anna', '12345'], $holders->holdersOf(['r-vv', 'Vergunningverlener', ''], new DateTimeImmutable('2026-12-07')));
	}//end testOnlyAssignmentsValidOnTheDayCountEachAccountOnce()

	public function testAnUnconfiguredStoreHasNoHoldersAndAFailingOneIsUnknown(): void {
		$this->assertSame([], $this->holders([['userId' => 'pieter', 'roleId' => 'r-vv']], ['register' => 'dossiq'])->holdersOf(['r-vv']));
		try {
			$this->holders(null)->holdersOf(['r-vv']);
			$this->fail('An unreadable store answered.');
		} catch (RefusedException $e) {
			$this->assertSame('role-assignments-unreadable', $e->getRule());
			$this->assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
		}
	}//end testAnUnconfiguredStoreHasNoHoldersAndAFailingOneIsUnknown()
	public function testAnAssignmentOfAnotherRoleIsNotCountedEvenWhenTheStoreReturnsIt(): void {
		$store = new class {
			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				// A store that ignores the filter, as a degraded index may.
				return [['userId' => 'els', 'roleId' => 'r-intake'], ['userId' => 'pieter', 'roleId' => 'r-vv']];
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'medewerker_rol_toewijzing_schema' => 'medewerkerRolToewijzing'][$key] ?? '');

		$holders = new RoleHolders($settings, $this->createMock(LoggerInterface::class));

		$this->assertSame(['pieter'], $holders->holdersOf(['r-vv'], new DateTimeImmutable('2026-12-07')));
	}//end testAnAssignmentOfAnotherRoleIsNotCountedEvenWhenTheStoreReturnsIt()
}//end class
