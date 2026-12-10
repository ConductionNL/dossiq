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
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A matrix that cannot be read blocks the copy and writes nothing.
 *
 * @covers \OCA\Dossiq\Service\Mandate\MandateCopyToDecidiq
 *
 * @uses \OCA\Dossiq\Service\Mandate\MandateDelegationProjection
 * @uses \OCA\Dossiq\Service\Support\SearchesObjects
 */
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
		$settings = $this->createMock(originalClassName: SettingsService::class);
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
}//end class
