<?php

/**
 * RewriteRenamedLayoutIds coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 * @spec openspec/specs/ui-facing-names/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\RewriteRenamedLayoutIds;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The step's name, a system run that fails, and arrangements without a delta or id.
 */
#[CoversClass(\OCA\Dossiq\Repair\RewriteRenamedLayoutIds::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Dashboard\RenamedLayoutIds::class)]
class RewriteRenamedLayoutIdsCoverageTest extends TestCase {

	/**
	 * A store whose system run fails, or which holds the given rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 * @param boolean                          $fail Whether runAsSystem() fails.
	 *
	 * @return object
	 */
	private static function store(array $rows, bool $fail = false): object {
		return new class($rows, $fail) {
			/**
			 * The patched ids.
			 *
			 * @var array<int, string>
			 */
			public array $patched = [];

			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $rows The rows.
			 * @param boolean                          $fail Whether runAsSystem() fails.
			 */
			public function __construct(private array $rows, private bool $fail) {
			}//end __construct()

			/**
			 * Run as the system.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				if ($this->fail === true) {
					throw new RuntimeException('no system user');
				}

				return $operation();
			}//end runAsSystem()

			/**
			 * Search.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param boolean              $_rbac         RBAC.
			 * @param boolean              $_multitenancy Multitenancy.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return $this->rows;
			}//end searchObjectsBySlug()

			/**
			 * Record a patch.
			 *
			 * @param ObjectPatch $patch         The patch.
			 * @param boolean     $_rbac         RBAC.
			 * @param boolean     $_multitenancy Multitenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->patched[] = $patch->objectId;
				return $patch->data;
			}//end patchObject()
		};
	}//end store()

	/**
	 * The step under test over a store.
	 *
	 * @param object          $store  The store.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return RewriteRenamedLayoutIds
	 */
	private function step(object $store, LoggerInterface $logger): RewriteRenamedLayoutIds {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($store);

		return new RewriteRenamedLayoutIds(settingsService: $settings, logger: $logger);
	}//end step()

	/**
	 * The name occ upgrade prints.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = $this->step(store: self::store(rows: []), logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: 'Rewrite renamed widget and page ids in stored layouts', actual: $step->getName());
	}//end testName()

	/**
	 * A failing system run is logged as a warning and reports nothing.
	 *
	 * @return void
	 */
	public function testFailingRunIsLoggedAndReportsNothing(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: could not rewrite renamed ids in stored layouts; those widgets fall back to the shipped layout',
			['error' => 'no system user']
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->never())->method('info');

		$this->step(store: self::store(rows: [], fail: true), logger: $logger)->run(output: $output);
	}//end testFailingRunIsLoggedAndReportsNothing()

	/**
	 * Arrangements without a delta or without an id are left alone.
	 *
	 * @return void
	 */
	public function testArrangementsWithoutDeltaOrIdAreSkipped(): void {
		$store  = self::store(
			rows: [
				['@self' => ['id' => 'v-1'], 'register' => 'openbuild-dossiq'],
				['register' => 'openbuild-dossiq', 'manifestDelta' => ['menu' => [['id' => 'WooReportsMenu']]]],
			]
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->never())->method('info');

		$this->step(store: $store, logger: $this->createMock(originalClassName: LoggerInterface::class))->run(output: $output);

		$this->assertSame(expected: [], actual: $store->patched);
	}//end testArrangementsWithoutDeltaOrIdAreSkipped()
}//end class
