<?php

/**
 * The tenant's clearance map and default reach the document schema's classification block.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\DocumentClearanceProjector;
use OCA\Dossiq\Service\Settings\SchemaSlugResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for {@see DocumentClearanceProjector}.
 */
class DocumentClearanceProjectorTest extends TestCase {

	/**
	 * OpenRegister's schema mapper, by its container name.
	 */
	private const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * The tenant's app config, key to value.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * A schema double with a configuration.
	 *
	 * @param array<string, mixed>|null $configuration The stored configuration.
	 *
	 * @return object The schema.
	 */
	private function schema(?array $configuration): object {
		return new class ($configuration) {
			/**
			 * @param array<string, mixed>|null $configuration The stored configuration.
			 */
			public function __construct(public ?array $configuration) {
			}

			/**
			 * @return array<string, mixed>|null
			 */
			public function getConfiguration(): ?array {
				return $this->configuration;
			}

			/**
			 * @param array<string, mixed>|null $configuration The configuration.
			 *
			 * @return void
			 */
			public function setConfiguration(?array $configuration): void {
				$this->configuration = $configuration;
			}
		};
	}//end schema()

	/**
	 * A schema mapper double counting its writes, optionally failing.
	 *
	 * @param bool $fails Whether update throws.
	 *
	 * @return object The mapper.
	 */
	private function mapper(bool $fails=false): object {
		return new class ($fails) {
			/**
			 * @var integer
			 */
			public int $writes = 0;

			/**
			 * @param bool $fails Whether update throws.
			 */
			public function __construct(private bool $fails) {
			}

			/**
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				if ($this->fails === true) {
					throw new RuntimeException('database gone');
				}

				$this->writes++;
				return $schema;
			}
		};
	}//end mapper()

	/**
	 * A projector over the real merged register, with the given schema, mapper and baseline store.
	 *
	 * @param array{schema?: object|null, mapper?: object|null, baselines?: object|null, logger?: LoggerInterface} $doubles The doubles.
	 *
	 * @return DocumentClearanceProjector
	 */
	private function projector(array $doubles): DocumentClearanceProjector {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => ($this->config[$key] ?? $default)
		);

		$mapper    = ($doubles['mapper'] ?? null);
		$baselines = ($doubles['baselines'] ?? null);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$held      = ['mapper' => $mapper, 'baselines' => $baselines];
		$container->method('has')->willReturnCallback(
			static fn (string $id): bool => ($held[self::heldKey(id: $id)] !== null)
		);
		$container->method('get')->willReturnCallback(
			static fn (string $id): ?object => $held[self::heldKey(id: $id)]
		);

		$slugs = $this->createMock(originalClassName: SchemaSlugResolver::class);
		$slugs->method('resolve')->willReturnCallback(
			function (object $schemaMapper, string $slug) use ($doubles): ?object {
				$this->assertSame(expected: 'informatieobject', actual: $slug);
				return ($doubles['schema'] ?? null);
			}
		);

		return new DocumentClearanceProjector(
			appConfig: $appConfig,
			slugs: $slugs,
			container: $container,
			logger: ($doubles['logger'] ?? $this->createMock(originalClassName: LoggerInterface::class)),
		);
	}//end projector()

	/**
	 * Which double the container answers for a name: the mapper, or else the baseline store.
	 *
	 * @param string $id The container name.
	 *
	 * @return string
	 */
	private static function heldKey(string $id): string {
		if ($id === self::SCHEMA_MAPPER) {
			return 'mapper';
		}

		return 'baselines';
	}//end heldKey()

	/**
	 * The shipped block is read from the merged register.
	 *
	 * @return void
	 */
	public function testTheShippedBlockIsReadFromTheRegister(): void {
		$shipped = $this->projector(doubles: [])->shippedBlock();

		$this->assertIsArray(actual: $shipped);
		$this->assertSame(expected: 'vertrouwelijkheidaanduiding', actual: $shipped['property']);
		$this->assertSame(expected: [], actual: $shipped['clearances']);
	}//end testTheShippedBlockIsReadFromTheRegister()

	/**
	 * A register file that is not a JSON object ships no block.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterShipsNoBlock(): void {
		foreach (['{not json' => 'not JSON', '"a string"' => 'not an object'] as $body => $why) {
			try {
				\OCA\Dossiq\Tests\Support\FunctionShadow::override(
					'file_get_contents',
					static fn (string $path, mixed ...$rest): string|false => (str_ends_with($path, '/dossiq_register.json') === true ? $body : \file_get_contents($path, ...$rest))
				);
				$this->assertNull($this->projector(doubles: [])->shippedBlock(), $why);
			} finally {
				\OCA\Dossiq\Tests\Support\FunctionShadow::reset();
			}
		}
	}//end testAnUnreadableRegisterShipsNoBlock()

	/**
	 * The tenant's map and default replace the shipped ones; the rest of the block stays.
	 *
	 * @return void
	 */
	public function testTheBlockCarriesTheTenantsMapAndDefault(): void {
		$shipped = [
			'property' => 'p',
			'levels' => ['intern', 'geheim'],
			'default' => 'intern',
			'clearances' => [],
			'ceilings' => [['scope' => 'public', 'atOrAbove' => 'geheim']],
		];
		$block   = $this->projector(doubles: [])->block(shipped: $shipped, tenant: ['map' => 'juristen:geheim', 'default' => ' geheim ']);

		$this->assertSame(expected: [['group' => 'juristen', 'level' => 'geheim']], actual: $block['clearances']);
		$this->assertSame(expected: 'geheim', actual: $block['default']);
		$this->assertSame(expected: $shipped['ceilings'], actual: $block['ceilings']);
		$this->assertSame(expected: 'p', actual: $block['property']);
	}//end testTheBlockCarriesTheTenantsMapAndDefault()

	/**
	 * A default outside the levels falls back to intern, as the guard does.
	 *
	 * @return void
	 */
	public function testAnUnknownDefaultFallsBackToIntern(): void {
		$block = $this->projector(doubles: [])->block(
			shipped: ['levels' => ['openbaar', 'intern', 'geheim']],
			tenant: ['map' => '', 'default' => 'topsecret']
		);

		$this->assertSame(expected: 'intern', actual: $block['default']);
		$this->assertSame(expected: [], actual: $block['clearances']);
	}//end testAnUnknownDefaultFallsBackToIntern()

	/**
	 * A lawyer mapped to geheim: the live block gains the clearance beside the other keys, written once.
	 *
	 * @return void
	 */
	public function testTheTenantsClearanceIsWrittenOnceBesideTheOtherKeys(): void {
		$this->config = ['dossier_clearance_group_map' => 'juristen:geheim', 'dossier_default_clearance' => 'zaakvertrouwelijk'];
		$schema       = $this->schema(configuration: ['objectNameField' => 'title']);
		$mapper       = $this->mapper();
		$projector    = $this->projector(doubles: ['schema' => $schema, 'mapper' => $mapper]);

		$this->assertTrue(condition: $projector->reapply());
		$block = $schema->configuration[DocumentClearanceProjector::ANNOTATION];
		$this->assertSame(expected: [['group' => 'juristen', 'level' => 'geheim']], actual: $block['clearances']);
		$this->assertSame(expected: 'zaakvertrouwelijk', actual: $block['default']);
		$this->assertSame(expected: 'top', actual: $block['administratorClearance']);
		$this->assertSame(expected: 'title', actual: $schema->configuration['objectNameField']);

		// Nothing changed: nothing written.
		$this->assertFalse(condition: $projector->reapply());
		$this->assertSame(expected: 1, actual: $mapper->writes);
	}//end testTheTenantsClearanceIsWrittenOnceBesideTheOtherKeys()

	/**
	 * A group taken off the map loses its clearance on the schema: the live block is not the base.
	 *
	 * @return void
	 */
	public function testAGroupTakenOffTheMapLosesItsClearance(): void {
		$schema = $this->schema(configuration: 
			[DocumentClearanceProjector::ANNOTATION => ['clearances' => [['group' => 'oud', 'level' => 'geheim']]]]
		);
		$this->config = ['dossier_clearance_group_map' => ''];

		$this->assertTrue(condition: $this->projector(doubles: ['schema' => $schema, 'mapper' => $this->mapper()])->reapply());
		$this->assertSame(expected: [], actual: $schema->configuration[DocumentClearanceProjector::ANNOTATION]['clearances']);
		$this->assertSame(expected: 'intern', actual: $schema->configuration[DocumentClearanceProjector::ANNOTATION]['default']);
	}//end testAGroupTakenOffTheMapLosesItsClearance()

	/**
	 * A schema without any configuration yet gets the block as its first key.
	 *
	 * @return void
	 */
	public function testASchemaWithoutConfigurationGetsTheBlock(): void {
		$schema = $this->schema(configuration: null);

		$this->assertTrue(condition: $this->projector(doubles: ['schema' => $schema, 'mapper' => $this->mapper()])->reapply());
		$this->assertSame(expected: [DocumentClearanceProjector::ANNOTATION], actual: array_keys((array)$schema->configuration));
	}//end testASchemaWithoutConfigurationGetsTheBlock()

	/**
	 * Without OpenRegister, or without the schema, nothing is written.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutOpenRegisterOrTheSchema(): void {
		$this->assertFalse(condition: $this->projector(doubles: [])->reapply());

		$mapper = $this->mapper();
		$this->assertFalse(condition: $this->projector(doubles: ['mapper' => $mapper])->reapply());
		$this->assertFalse(condition: $this->projector(doubles: ['mapper' => $mapper, 'schema' => new \stdClass()])->reapply());
		$this->assertSame(expected: 0, actual: $mapper->writes);
	}//end testNothingIsWrittenWithoutOpenRegisterOrTheSchema()

	/**
	 * A failing write is logged and answered false, so a save or an upgrade goes on.
	 *
	 * @return void
	 */
	public function testAFailingWriteIsLoggedNotThrown(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$projector = $this->projector(
			doubles: ['schema' => $this->schema(configuration: null), 'mapper' => $this->mapper(fails: true), 'logger' => $logger]
		);

		$this->assertFalse(condition: $projector->reapply());
	}//end testAFailingWriteIsLoggedNotThrown()

	/**
	 * The written block is recorded in the schema's shipped baseline, so OpenRegister does not keep it as a local change.
	 *
	 * @return void
	 */
	public function testTheShippedBaselineRecordsTheBlock(): void {
		$baselines = new class {
			/**
			 * @var array<string, mixed>|null
			 */
			public ?array $recorded = null;

			/**
			 * @var string
			 */
			public string $subject = '';

			/**
			 * @param string $slug The schema slug.
			 *
			 * @return string
			 */
			public function schemaSubject(string $slug): string {
				return 'schema:' . $slug;
			}

			/**
			 * @param string $subject The baseline subject.
			 *
			 * @return array<string, mixed>
			 */
			public function read(string $subject): array {
				return [
					'definition' => ['configuration' => ['objectNameField' => 'title']],
					'app' => 'dossiq',
					'appVersion' => '0.4.89',
				];
			}

			/**
			 * @param string $subject The baseline subject.
			 * @param object $shipped The shipped definition.
			 *
			 * @return bool
			 */
			public function record(string $subject, object $shipped): bool {
				$this->subject  = $subject;
				$this->recorded = $shipped->definition;
				return true;
			}
		};

		$this->config = ['dossier_clearance_group_map' => 'juristen:geheim'];
		$this->projector(doubles: ['schema' => $this->schema(configuration: []), 'mapper' => $this->mapper(), 'baselines' => $baselines])->reapply();

		$this->assertSame(expected: 'schema:informatieobject', actual: $baselines->subject);
		$this->assertSame(expected: 'title', actual: $baselines->recorded['configuration']['objectNameField']);
		$this->assertSame(
			expected: [['group' => 'juristen', 'level' => 'geheim']],
			actual: $baselines->recorded['configuration'][DocumentClearanceProjector::ANNOTATION]['clearances']
		);
	}//end testTheShippedBaselineRecordsTheBlock()

	/**
	 * A failing baseline store is logged as a warning and does not undo the schema write.
	 *
	 * @return void
	 */
	public function testAFailingBaselineStoreIsAWarning(): void {
		$baselines = new class {
			/**
			 * @param string $slug The schema slug.
			 *
			 * @return string
			 */
			public function schemaSubject(string $slug): string {
				throw new RuntimeException('no store');
			}
		};
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$logger->expects($this->never())->method('error');

		$schema = $this->schema(configuration: []);
		$projector = $this->projector(doubles: ['schema' => $schema, 'mapper' => $this->mapper(), 'baselines' => $baselines, 'logger' => $logger]);
		$this->assertTrue(condition: $projector->reapply());
		$this->assertArrayHasKey(key: DocumentClearanceProjector::ANNOTATION, array: $schema->configuration);
	}//end testAFailingBaselineStoreIsAWarning()
}//end class
