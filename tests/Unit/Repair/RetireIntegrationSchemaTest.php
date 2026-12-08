<?php

/**
 * RetireIntegrationSchemaTest.
 *
 * The retired `dossiqIntegration` schema goes with its rows, its register link
 * and its setting, and a failure never fails the upgrade.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\RetireIntegrationSchema;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the removal, the unlink, the setting and the failure path.
 */
class RetireIntegrationSchemaTest extends TestCase {

	private IAppManager&MockObject $appManager;

	private ContainerInterface&MockObject $container;

	private IAppConfig&MockObject $appConfig;

	private IOutput&MockObject $output;

	/**
	 * Set up the mocks every case needs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appManager = $this->createMock(IAppManager::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->output = $this->createMock(IOutput::class);
	}

	/**
	 * The step under test.
	 *
	 * @return RetireIntegrationSchema The step.
	 */
	private function step(): RetireIntegrationSchema {
		return new RetireIntegrationSchema(
			appManager: $this->appManager,
			container: $this->container,
			appConfig: $this->appConfig,
			logger: $this->createMock(LoggerInterface::class),
		);
	}

	/**
	 * A row with an id, a slug and a schema list.
	 *
	 * @param integer           $id      The row id.
	 * @param array<int, mixed> $schemas The schema ids it lists (registers only).
	 *
	 * @return object The fake row.
	 */
	private function row(int $id, array $schemas = []): object {
		return new class($id, $schemas) {
			/**
			 * @param integer           $id      The row id.
			 * @param array<int, mixed> $schemas The schema ids.
			 */
			public function __construct(private readonly int $id, public array $schemas) {
			}

			/**
			 * @return integer The row id.
			 */
			public function getId(): int {
				return $this->id;
			}

			/**
			 * @return array<int, mixed> The schema ids.
			 */
			public function getSchemas(): array {
				return $this->schemas;
			}

			/**
			 * @param array<int, mixed> $schemas The schema ids.
			 *
			 * @return void
			 */
			public function setSchemas(array $schemas): void {
				$this->schemas = $schemas;
			}
		};
	}

	/**
	 * Wire the three OpenRegister collaborators.
	 *
	 * @param object $schemaMapper   The schema mapper fake.
	 * @param object $registerMapper The register mapper fake.
	 * @param object $deletion       The deletion-service fake.
	 *
	 * @return void
	 */
	private function wire(object $schemaMapper, object $registerMapper, object $deletion): void {
		$this->container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Db\SchemaMapper' => $schemaMapper,
				'OCA\OpenRegister\Db\RegisterMapper' => $registerMapper,
				'OCA\OpenRegister\Service\SchemaDeletionService' => $deletion,
				default => throw new RuntimeException('unexpected lookup ' . $id),
			}
		);
	}

	/**
	 * A schema mapper answering a fixed list, recording the filters it was asked.
	 *
	 * @param array<int, object> $rows The schemas it answers.
	 *
	 * @return object The fake.
	 */
	private function schemaMapper(array $rows): object {
		return new class($rows) {
			/**
			 * @var array<string, mixed>
			 */
			public array $filters = [];

			/**
			 * @param array<int, object> $rows The schemas it answers.
			 */
			public function __construct(private readonly array $rows) {
			}

			/**
			 * @param array<string, mixed> $filters       The filters.
			 * @param boolean              $_rbac         Ignored.
			 * @param boolean              $_multitenancy Ignored.
			 *
			 * @return array<int, object> The rows.
			 */
			public function findAll(array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->filters = $filters;
				return $this->rows;
			}
		};
	}

	/**
	 * A register mapper over a fixed list, recording updates.
	 *
	 * @param array<int, object> $registers The registers.
	 *
	 * @return object The fake.
	 */
	private function registerMapper(array $registers): object {
		return new class($registers) {
			/**
			 * @var array<int, object>
			 */
			public array $updated = [];

			/**
			 * @param array<int, object> $registers The registers.
			 */
			public function __construct(private readonly array $registers) {
			}

			/**
			 * @param boolean $_rbac         Ignored.
			 * @param boolean $_multitenancy Ignored.
			 *
			 * @return array<int, object> The registers.
			 */
			public function findAll(bool $_rbac = true, bool $_multitenancy = true): array {
				return $this->registers;
			}

			/**
			 * @param object $register The register.
			 *
			 * @return object The register.
			 */
			public function update(object $register): object {
				$this->updated[] = $register;
				return $register;
			}
		};
	}

	/**
	 * A deletion service that deletes a fixed number of rows, or throws.
	 *
	 * @param integer $rows  Rows reported deleted.
	 * @param boolean $fails Whether it throws.
	 *
	 * @return object The fake.
	 */
	private function deletion(int $rows, bool $fails = false): object {
		return new class($rows, $fails) {
			/**
			 * @var array<int, int>
			 */
			public array $deleted = [];

			/**
			 * @param integer $rows  Rows reported deleted.
			 * @param boolean $fails Whether it throws.
			 */
			public function __construct(private readonly int $rows, private readonly bool $fails) {
			}

			/**
			 * @param object $schema The schema.
			 *
			 * @return array<string, int> The result.
			 */
			public function cascadeDeleteSchema(object $schema): array {
				if ($this->fails === true) {
					throw new RuntimeException('cannot delete');
				}

				$this->deleted[] = $schema->getId();
				return ['deletedCount' => $this->rows];
			}
		};
	}

	/**
	 * The schema goes with its rows, its register link and its setting.
	 *
	 * @return void
	 */
	public function testRemovesTheSchemaItsRowsItsLinkAndItsSetting(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['dossiq', 'openregister']);
		$schemas = $this->schemaMapper(rows: [$this->row(id: 42)]);
		$dossiq = $this->row(id: 1, schemas: [7, '42', 9]);
		$other = $this->row(id: 2, schemas: [7]);
		$registers = $this->registerMapper(registers: [$dossiq, $other]);
		$deletion = $this->deletion(rows: 10);
		$this->wire(schemaMapper: $schemas, registerMapper: $registers, deletion: $deletion);

		$this->appConfig->expects($this->once())->method('deleteKey')->with('dossiq', 'dossiq_integration_schema');
		$this->output->expects($this->once())->method('info')->with($this->stringContains('removed 1 schema(s) with 10 leftover row(s)'));

		$this->step()->run(output: $this->output);

		$this->assertSame(['application' => 'dossiq', 'slug' => 'dossiqIntegration'], $schemas->filters);
		$this->assertSame([42], $deletion->deleted);
		$this->assertSame([7, 9], $dossiq->getSchemas());
		$this->assertSame([$dossiq], $registers->updated, 'a register that does not list it is left alone');
	}//end testRemovesTheSchemaItsRowsItsLinkAndItsSetting()

	/**
	 * Run again after it is gone: nothing to do, said so.
	 *
	 * @return void
	 */
	public function testSaysSoWhenTheSchemaIsAlreadyGone(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['dossiq', 'openregister']);
		$deletion = $this->deletion(rows: 0);
		$this->wire(schemaMapper: $this->schemaMapper(rows: []), registerMapper: $this->registerMapper(registers: []), deletion: $deletion);

		$this->output->expects($this->once())->method('info')->with($this->stringContains('already gone'));

		$this->step()->run(output: $this->output);

		$this->assertSame([], $deletion->deleted);
	}//end testSaysSoWhenTheSchemaIsAlreadyGone()

	/**
	 * Without OpenRegister only the setting goes.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterOnlyTheSettingGoes(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['dossiq']);
		$this->container->expects($this->never())->method('get');
		$this->appConfig->expects($this->once())->method('deleteKey');

		$this->step()->run(output: $this->output);
	}//end testWithoutOpenRegisterOnlyTheSettingGoes()

	/**
	 * A failed deletion warns and never fails the upgrade.
	 *
	 * @return void
	 */
	public function testAFailedDeletionWarnsAndDoesNotThrow(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['dossiq', 'openregister']);
		$this->wire(
			schemaMapper: $this->schemaMapper(rows: [$this->row(id: 42)]),
			registerMapper: $this->registerMapper(registers: []),
			deletion: $this->deletion(rows: 0, fails: true)
		);

		$this->output->expects($this->once())->method('warning')->with($this->stringContains('cannot delete'));

		$this->step()->run(output: $this->output);
	}//end testAFailedDeletionWarnsAndDoesNotThrow()
}//end class
