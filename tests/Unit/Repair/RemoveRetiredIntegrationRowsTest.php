<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The repair deletes the connection-status rows of the retired integration
 * schema and then forgets the schema's config key.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-old-integration-schema-is-gone-and-its-rows-with-it-req-admin-028
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\Repair\RemoveRetiredIntegrationRows;
use OCA\Dossiq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class RemoveRetiredIntegrationRowsTest extends TestCase {
	/** @var IAppConfig&MockObject The version gate and the schema key. */
	private IAppConfig&MockObject $appConfig;

	/** @var LoggerInterface&MockObject Where a row that stayed is named. */
	private LoggerInterface&MockObject $logger;

	/** @var object The stub object service answering the row pages and taking the deletes. */
	private object $objects;

	/** @var RemoveRetiredIntegrationRows The step under test. */
	private RemoveRetiredIntegrationRows $step;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/** @var array<int, array<string, mixed>> The rows, one page. */
			public array $rows = [];

			/** @var array<int, string> The ids deleted, in order. */
			public array $deleted = [];

			/** @var array<int, string> The ids whose delete throws. */
			public array $refuse = [];

			/** @var bool Whether the schema read throws, as for a schema that is gone. */
			public bool $schemaGone = false;

			/** @var array<int, string> The register and schema each delete targeted. */
			public array $targets = [];

			/**
			 * @param string $register The register.
			 * @param string $schema The schema.
			 * @param array<string, mixed> $filters The filters.
			 * @return array<int, array<string, mixed>> One page of rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				if ($this->schemaGone === true) {
					throw new RuntimeException('schema not found');
				}

				if ((int)($filters['_page'] ?? 1) > 1) {
					return [];
				}

				return $this->rows;
			}

			/**
			 * The id search a numeric schema id takes.
			 *
			 * @param array<string, mixed> $query The query, register and schema under `@self`.
			 * @return array<int, array<string, mixed>> One page of rows.
			 */
			public function searchObjects(array $query): array {
				return $this->searchObjectsBySlug(
					register: (string)$query['@self']['register'],
					schema: (string)$query['@self']['schema'],
					filters: $query,
				);
			}

			/**
			 * @param object $deletion The deletion command.
			 * @return bool True.
			 */
			public function deleteObject(object $deletion): bool {
				if (in_array($deletion->uuid, $this->refuse, true) === true) {
					throw new RuntimeException('locked');
				}

				$this->deleted[] = $deletion->uuid;
				$this->targets[] = $deletion->target->register . '/' . $deletion->target->schema;

				return true;
			}
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq'][$key] ?? $default)
		);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->step = new RemoveRetiredIntegrationRows(
			appConfig: $this->appConfig,
			settingsService: $settings,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Answer the schema key.
	 *
	 * @param string $schema What the schema key holds.
	 *
	 * @return void
	 */
	private function stored(string $schema): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ([
				RemoveRetiredIntegrationRows::SCHEMA_KEY => $schema,
			][$key] ?? $default)
		);
	}//end stored()

	/**
	 * Every row goes, then the schema key is dropped and the step marked done.
	 *
	 * @return void
	 */
	public function testEveryRowGoesAndTheKeyIsDropped(): void {
		$this->stored(schema: '412');
		$this->objects->rows = [
			['@self' => ['id' => 'row-zgw'], 'title' => 'ZGW'],
			['id' => 'row-brp', 'title' => 'BRP'],
			['@self' => []],
		];
		$this->appConfig->expects($this->once())->method('deleteKey')
			->with(Application::APP_ID, RemoveRetiredIntegrationRows::SCHEMA_KEY);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: 'removed 2'));

		$this->step->run(output: $output);

		$this->assertSame(expected: ['row-zgw', 'row-brp'], actual: $this->objects->deleted);
		$this->assertSame(expected: ['dossiq/412', 'dossiq/412'], actual: $this->objects->targets);
	}//end testEveryRowGoesAndTheKeyIsDropped()

	/**
	 * A row that could not go is logged and keeps the key, so the next repair retries.
	 *
	 * @return void
	 */
	public function testARowThatStaysKeepsTheStepOpen(): void {
		$this->stored(schema: '412');
		$this->objects->rows = [['id' => 'row-a'], ['id' => 'row-b']];
		$this->objects->refuse = ['row-a'];
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains(string: 'row-a'));
		$this->appConfig->expects($this->never())->method('deleteKey');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: 'removed 1 old connection-status row(s), kept 1'));

		$this->step->run(output: $output);

		$this->assertSame(expected: ['row-b'], actual: $this->objects->deleted);
	}//end testARowThatStaysKeepsTheStepOpen()

	/**
	 * An instance without the key (fresh, or already cleaned) does nothing and says nothing.
	 *
	 * @return void
	 */
	public function testNoSchemaKeyMeansNothingToDo(): void {
		$this->stored(schema: '');
		$this->objects->rows = [['id' => 'not-ours']];
		$this->appConfig->expects($this->never())->method('deleteKey');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->never())->method('info');

		$this->step->run(output: $output);

		$this->assertSame(expected: [], actual: $this->objects->deleted);
	}//end testNoSchemaKeyMeansNothingToDo()

	/**
	 * A schema OpenRegister no longer finds reads as empty: the key goes, nothing throws.
	 *
	 * @return void
	 */
	public function testASchemaThatIsGoneReadsAsEmpty(): void {
		$this->stored(schema: '412');
		$this->objects->schemaGone = true;
		$this->appConfig->expects($this->once())->method('deleteKey')
			->with(Application::APP_ID, RemoveRetiredIntegrationRows::SCHEMA_KEY);

		$this->step->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->objects->deleted);
	}//end testASchemaThatIsGoneReadsAsEmpty()

	/**
	 * Without OpenRegister the key stays, so the next repair tries again.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheKeyStays(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('dossiq');
		$step = new RemoveRetiredIntegrationRows(appConfig: $this->appConfig, settingsService: $settings, logger: $this->logger);
		$this->stored(schema: '412');
		$this->appConfig->expects($this->never())->method('deleteKey');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: 'unavailable'));

		$step->run(output: $output);
	}//end testWithoutOpenRegisterTheKeyStays()

	/**
	 * A fresh install imports no connection-status schema of dossiq's own, and no
	 * code but this repair step names the config key that pointed at one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-the-old-integration-schema-is-gone-and-its-rows-with-it-req-admin-028
	 */
	public function testAFreshInstallShipsNoIntegrationSchema(): void {
		$root = dirname(__DIR__, 3);
		$files = array_merge([$root . '/lib/Settings/dossiq_register.json'], (glob($root . '/lib/Settings/register.d/*.json') ?: []));
		$schemas = [];
		foreach ($files as $file) {
			$register = json_decode((string)file_get_contents($file), true);
			foreach (($register['components']['schemas'] ?? []) as $key => $schema) {
				$schemas[] = strtolower((string)$key);
				$schemas[] = strtolower((string)($schema['slug'] ?? ''));
			}
		}

		$this->assertContains(needle: 'casetype', haystack: $schemas, message: 'The scan must read the shipped schemas.');
		$this->assertSame(expected: [], actual: array_values(array_filter($schemas, static fn (string $slug): bool => in_array($slug, ['integration', 'integrations'], true))));

		$naming = [];
		$code = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($code as $file) {
			if ($file->getExtension() === 'php' && str_contains((string)file_get_contents($file->getPathname()), RemoveRetiredIntegrationRows::SCHEMA_KEY) === true) {
				$naming[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		$this->assertSame(expected: ['lib/Repair/RemoveRetiredIntegrationRows.php'], actual: $naming);
	}//end testAFreshInstallShipsNoIntegrationSchema()
}//end class
