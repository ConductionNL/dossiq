<?php

/**
 * MandateCopyToDecidiq read-failure test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Mandate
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
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\MandateCopyToDecidiq;
use OCA\Dossiq\Service\Mandate\MandateDelegationProjection;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A matrix that cannot be read blocks the copy and writes nothing.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Mandate\MandateCopyToDecidiq::class)]
#[UsesClass(\OCA\Dossiq\Service\Mandate\MandateDelegationProjection::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class MandateCopyToDecidiqCoverageTest extends TestCase {

	/**
	 * A failing read answers blocked with the failure, and nothing is counted.
	 *
	 * @return void
	 */
	public function testFailingReadBlocksTheCopy(): void {
		$store = new class {
			/**
			 * @var int
			 */
			public int $saves = 0;

			/**
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				throw new RuntimeException('register offline');
			}

			/**
			 * @return array<string, mixed>
			 */
			public function saveObject(): array {
				$this->saves++;
				return [];
			}
		};

		$config = [
			'register'                         => '5',
			'mandaterings_besluit_schema'      => '11',
			'mandaat_schema'                   => '12',
			'organisatie_rol_schema'           => '13',
			'medewerker_rol_toewijzing_schema' => '14',
		];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		$summary = (new MandateCopyToDecidiq(settingsService: $settings, projection: new MandateDelegationProjection(), logger: new NullLogger()))
			->copy(write: true, today: '2026-06-01');

		$this->assertSame(expected: 'blocked', actual: $summary['status']);
		$this->assertSame(
			expected: 'Could not read the mandate matrix or decidiq\'s delegations: register offline',
			actual: $summary['message']
		);
		$this->assertSame(expected: 0, actual: $summary['copied']);
		$this->assertSame(expected: 0, actual: $store->saves);
	}//end testFailingReadBlocksTheCopy()

	/**
	 * The config values an install stores.
	 *
	 * @return array<string, string>
	 */
	private static function config(): array {
		return [
			'register'                         => '5',
			'mandaterings_besluit_schema'      => '11',
			'mandaat_schema'                   => '12',
			'organisatie_rol_schema'           => '13',
			'medewerker_rol_toewijzing_schema' => '14',
		];
	}//end config()

	/**
	 * The service over a store and logger.
	 *
	 * @param object|null     $store  The store.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return MandateCopyToDecidiq
	 */
	private function service(?object $store, LoggerInterface $logger = new NullLogger()): MandateCopyToDecidiq {
		$config   = self::config();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new MandateCopyToDecidiq(settingsService: $settings, projection: new MandateDelegationProjection(), logger: $logger);
	}//end service()

	/**
	 * Without OpenRegister there are no local delegations to answer with.
	 *
	 * @return void
	 */
	public function testLocalDelegationsWithoutStoreIsNull(): void {
		$this->assertNull(actual: $this->service(store: null)->localDelegations(today: '2026-06-01'));
	}//end testLocalDelegationsWithoutStoreIsNull()

	/**
	 * A local matrix that cannot be read answers null and logs a warning.
	 *
	 * @return void
	 */
	public function testLocalDelegationsReadFailureIsNullAndWarns(): void {
		$store = new class {
			/**
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				throw new RuntimeException('register offline');
			}
		};

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq could not read the local mandate matrix: register offline',
			['app' => 'dossiq']
		);

		$this->assertNull(actual: $this->service(store: $store, logger: $logger)->localDelegations(today: '2026-06-01'));
	}//end testLocalDelegationsReadFailureIsNullAndWarns()

	/**
	 * The local matrix projects to one delegation per holder of a granted mandate; skipped pairs are left out.
	 *
	 * @return void
	 */
	public function testLocalDelegationsProjectEachHolderOfAGrantedMandate(): void {
		$local = [
			11 => [['id' => 'b-1', 'decisionName' => 'Mandaatbesluit', 'status' => 'determined', 'effectiveFrom' => '2026-01-01']],
			12 => [
				['id' => 'm-held', 'mandateNumber' => 'm-held', 'mandateDecision' => 'b-1', 'mandateeRole' => 'r-1', 'competenceType' => 'mandate', 'status' => 'active', 'validFrom' => '2026-01-01', 'terms' => ['decisionTypes' => ['vergunning']]],
				['id' => 'm-lapsed', 'mandateNumber' => 'm-lapsed', 'mandateDecision' => 'b-1', 'mandateeRole' => 'r-1', 'competenceType' => 'mandate', 'status' => 'lapsed', 'validFrom' => '2026-01-01', 'terms' => ['decisionTypes' => ['vergunning']]],
			],
			13 => [['id' => 'r-1', 'roleName' => 'Vergunningverlener']],
			14 => [
				['id' => 'a-1', 'userId' => 'lars', 'roleId' => 'r-1', 'allocationType' => 'primair', 'validFrom' => '2026-01-01'],
				['id' => 'a-2', 'userId' => 'noor', 'roleId' => 'r-1', 'allocationType' => 'observer', 'validFrom' => '2026-04-01'],
			],
		];
		$store = new class($local) {
			/**
			 * @param array<int, array<int, array<string, mixed>>> $local Rows by schema id.
			 */
			public function __construct(private array $local) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query): array {
				return ($this->local[(int)($query['@self']['schema'] ?? 0)] ?? []);
			}

			/**
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				return $operation();
			}
		};

		$delegations = $this->service(store: $store)->localDelegations(today: '2026-06-01');

		$this->assertIsArray(actual: $delegations);
		$this->assertCount(expectedCount: 2, haystack: $delegations);
		$this->assertSame(expected: ['lars', 'noor'], actual: array_column($delegations, 'delegateUser'));
		$this->assertSame(expected: ['Vergunningverlener', 'Vergunningverlener'], actual: array_column($delegations, 'delegateRole'));
		$this->assertSame(
			expected: ['dossiq:mandate/m-held/assignment/a-1', 'dossiq:mandate/m-held/assignment/a-2'],
			actual: array_column($delegations, 'migratedFromObject')
		);
	}//end testLocalDelegationsProjectEachHolderOfAGrantedMandate()
}//end class
