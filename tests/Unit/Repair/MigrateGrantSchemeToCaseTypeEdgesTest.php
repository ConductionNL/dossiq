<?php

/**
 * MigrateGrantSchemeToCaseType edge-case unit tests
 *
 * The step name, an unavailable OpenRegister, a failing store, an unscoped
 * case-type probe, a case type saved without an id, an entity returned by the
 * save, a name that cannot be slugified and an unconfigured propertyDefinition
 * schema.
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
 * @spec openspec/changes/archive/2026-09-09-subsidieregeling-is-a-casetype/proposal.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use JsonSerializable;
use OCA\Dossiq\Repair\MigrateGrantSchemeToCaseType;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge cases of MigrateGrantSchemeToCaseType.
 */
#[CoversClass(\OCA\Dossiq\Repair\MigrateGrantSchemeToCaseType::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\PropertyDefinitionRecord::class)]
#[UsesClass(\OCA\Dossiq\Repair\MigratedScheme::class)]
class MigrateGrantSchemeToCaseTypeEdgesTest extends TestCase {

	/**
	 * Every save the store received: [payload, schema].
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string}>
	 */
	public array $saved = [];

	/**
	 * The settings mock.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The output mock.
	 *
	 * @var IOutput&MockObject
	 */
	private IOutput $output;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->output = $this->createMock(IOutput::class);
	}

	/**
	 * Build the step with config overrides.
	 *
	 * @param array<string, string> $config App config overrides.
	 *
	 * @return MigrateGrantSchemeToCaseType The step.
	 */
	private function step(array $config = []): MigrateGrantSchemeToCaseType {
		$config = array_merge(
			[
				'register' => '1',
				'subsidie_regeling_schema' => '2',
				'case_type_schema' => '3',
				'property_definition_schema' => '4',
			],
			$config
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new MigrateGrantSchemeToCaseType(
			settingsService: $this->settings,
			appConfig: $appConfig,
			logger: $this->logger,
		);
	}

	/**
	 * A store that returns the given schemes and answers saves with $saveResult.
	 *
	 * @param array<int, mixed> $schemes    The stored subsidieRegelingen.
	 * @param mixed             $saveResult What saveObject returns for a case type.
	 *
	 * @return void
	 */
	private function store(array $schemes, mixed $saveResult): void {
		$test = $this;
		$store = new class ($test, $schemes, $saveResult) {
			/**
			 * @param MigrateGrantSchemeToCaseTypeEdgesTest $test       The test.
			 * @param array<int, mixed>                     $schemes    The schemes.
			 * @param mixed                                 $saveResult The save answer.
			 */
			public function __construct(private $test, private array $schemes, private mixed $saveResult) {
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config): array {
				return (($config['filters']['schema'] ?? '') === '2') ? $this->schemes : [];
			}

			/**
			 * @param array<string, mixed> $payload The object.
			 * @param ObjectSaveOptions    $options The target.
			 *
			 * @return mixed
			 */
			public function saveObject(array $payload, ObjectSaveOptions $options): mixed {
				$this->test->saved[] = [$payload, (string) $options->target->schema];
				return $this->saveResult;
			}
		};
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getObjectService')->willReturn($store);
	}

	/**
	 * The step names itself for `occ upgrade`.
	 *
	 * @return void
	 */
	public function testGetNameIsTheUpgradeLabel(): void {
		$this->assertSame('Dossiq: migrate subsidieregelingen onto case types', $this->step()->getName());
	}

	/**
	 * Without OpenRegister the step warns and touches nothing.
	 *
	 * @return void
	 */
	public function testUnavailableOpenRegisterSkipsWithAWarning(): void {
		$this->settings->method('isOpenRegisterAvailable')->willReturn(false);
		$this->settings->expects($this->never())->method('getObjectService');
		$this->output->expects($this->once())->method('warning')
			->with('OpenRegister is not available. Skipping the subsidieregeling migration.');

		$this->step()->run($this->output);
	}

	/**
	 * A store that throws is reported on the output and logged, not propagated.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsWarnedAndLogged(): void {
		$failure = new RuntimeException('store down');
		$store = new class ($failure) {
			/**
			 * @param RuntimeException $failure What to throw.
			 */
			public function __construct(private RuntimeException $failure) {
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config): array {
				throw $this->failure;
			}
		};
		$this->settings->method('isOpenRegisterAvailable')->willReturn(true);
		$this->settings->method('getObjectService')->willReturn($store);
		// Recorded and asserted afterwards: an expectation thrown from inside
		// run() would be swallowed by the very catch under test.
		$warnings = [];
		$this->output->method('warning')->willReturnCallback(static function (string $m) use (&$warnings): void {
			$warnings[] = $m;
		});
		$errors = [];
		$this->logger->method('error')->willReturnCallback(static function (string $m, array $c) use (&$errors): void {
			$errors[] = [$m, $c];
		});

		$this->step()->run($this->output);

		$this->assertSame(['Could not migrate subsidieregelingen: store down'], $warnings);
		$this->assertSame([['Dossiq subsidieregeling migration failed', ['exception' => $failure]]], $errors);
	}

	/**
	 * Without a case-type schema id the probe refuses, so nothing is created.
	 *
	 * @return void
	 */
	public function testAnUnscopedCaseTypeProbeTreatsTheSchemeAsMigrated(): void {
		$this->store(schemes: [['schemeName' => 'Fonds']], saveResult: ['id' => 'x']);
		$messages = [];
		$this->output->method('info')->willReturnCallback(static function (string $m) use (&$messages): void {
			$messages[] = $m;
		});

		$this->step(['case_type_schema' => ''])->run($this->output);

		$this->assertSame([], $this->saved);
		$this->assertSame(
			'Subsidieregeling migration: 0 migrated, 1 already present or unusable, 1 seen.',
			end($messages)
		);
	}

	/**
	 * A case type saved without a readable id gets no property definitions.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutAnIdLinksNoProperties(): void {
		$this->store(schemes: [['schemeName' => 'Fonds', 'plafond' => 10]], saveResult: ['title' => 'Fonds']);
		$this->output->expects($this->once())->method('warning')
			->with('Case type for "Fonds" was created without an id — its properties cannot be linked.');

		$this->step()->run($this->output);

		$this->assertCount(1, $this->saved);
		$this->assertSame('3', $this->saved[0][1]);
	}

	/**
	 * An entity answer is serialised to read its id; a name with no slug
	 * characters yields no slug; without a propertyDefinition schema the
	 * properties are dropped with a warning.
	 *
	 * @return void
	 */
	public function testEntityAnswerUnslugifiableNameAndNoPropertySchema(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'uuid-1'];
			}
		};
		$this->store(schemes: [['schemeName' => '!!!', 'plafond' => 10]], saveResult: $entity);
		$this->output->expects($this->once())->method('warning')
			->with('propertyDefinition schema id is not configured — "!!!" keeps its case type but loses its properties.');

		$this->step(['property_definition_schema' => ''])->run($this->output);

		$this->assertCount(1, $this->saved);
		$this->assertSame(['title' => '!!!'], $this->saved[0][0]);
		$this->assertSame('3', $this->saved[0][1]);
	}
}
