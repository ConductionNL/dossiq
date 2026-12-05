<?php

/**
 * The tenant's clearance settings written into the document schema's classification block.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Kernel\Contracts\InformatieobjectAccessGuardInterface;
use OCA\Dossiq\Repair\WriteDocumentClearanceIntoSchema;
use OCA\Dossiq\Service\CaseDocuments\DocumentClearanceBlock;
use OCA\Dossiq\Service\CaseDocuments\DocumentClearanceSync;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\CaseDocuments\DocumentClearanceBlock
 * @covers \OCA\Dossiq\Service\CaseDocuments\DocumentClearanceSync
 * @covers \OCA\Dossiq\Repair\WriteDocumentClearanceIntoSchema
 */
class DocumentClearanceSyncTest extends TestCase {

	/**
	 * The shipped block, without clearances.
	 *
	 * @return array<string, mixed>
	 */
	private function shipped(): array {
		return [
			'property' => 'vertrouwelijkheidaanduiding',
			'levels' => InformatieobjectAccessGuardInterface::HIERARCHY,
			'default' => 'intern',
			'ceilings' => [['scope' => 'public', 'atOrAbove' => 'vertrouwelijk']],
			'floor' => ['property' => 'vertrouwelijkheidaanduiding', 'sourceRelation' => 'informatieobjecttype'],
		];
	}//end shipped()

	/**
	 * A mapped group becomes a clearance; the other keys stay.
	 *
	 * @return void
	 */
	public function testAMappedGroupBecomesAClearance(): void {
		$block = (new DocumentClearanceBlock())->withTenant(block: $this->shipped(), groupMap: 'juristen:geheim, raad:vertrouwelijk', default: 'intern');

		$this->assertSame([['group' => 'juristen', 'level' => 'geheim'], ['group' => 'raad', 'level' => 'vertrouwelijk']], $block['clearances']);
		$this->assertSame('intern', $block['default']);
		$this->assertSame($this->shipped()['floor'], $block['floor']);
		$this->assertSame($this->shipped()['ceilings'], $block['ceilings']);
	}//end testAMappedGroupBecomesAClearance()

	/**
	 * Unknown levels, empty groups and malformed pairs are ignored, as the guard ignores them.
	 *
	 * @return void
	 */
	public function testWhatTheGuardIgnoresIsLeftOut(): void {
		$block = (new DocumentClearanceBlock())->withTenant(block: $this->shipped(), groupMap: 'a:topgeheim,:geheim,broken,b:geheim', default: 'nonsense');

		$this->assertSame([['group' => 'b', 'level' => 'geheim']], $block['clearances']);
		$this->assertSame('intern', $block['default'], 'an unknown default falls back to intern');
	}//end testWhatTheGuardIgnoresIsLeftOut()

	/**
	 * A mapping below the default is left out, so the member keeps the default as the guard gives it.
	 *
	 * @return void
	 */
	public function testAMappingBelowTheDefaultIsLeftOut(): void {
		$block = (new DocumentClearanceBlock())->withTenant(block: $this->shipped(), groupMap: 'stagiairs:openbaar,juristen:geheim', default: 'zaakvertrouwelijk');

		$this->assertSame('zaakvertrouwelijk', $block['default']);
		$this->assertSame([['group' => 'juristen', 'level' => 'geheim']], $block['clearances']);
	}//end testAMappingBelowTheDefaultIsLeftOut()

	/**
	 * An empty map writes an empty list, so a removed mapping is removed from the block too.
	 *
	 * @return void
	 */
	public function testAnEmptyMapClearsTheClearances(): void {
		$stored = $this->shipped() + ['clearances' => [['group' => 'juristen', 'level' => 'geheim']]];

		$this->assertSame([], (new DocumentClearanceBlock())->withTenant(block: $stored, groupMap: '', default: 'intern')['clearances']);
	}//end testAnEmptyMapClearsTheClearances()

	/**
	 * The sync writes the block onto the stored schema through OpenRegister's mapper.
	 *
	 * @return void
	 */
	public function testTheSyncWritesTheStoredSchema(): void {
		$schema = new ClearanceSchemaDouble(configuration: ['objectNameField' => 'titel', DocumentClearanceBlock::ANNOTATION => $this->shipped()]);
		$mapper = new ClearanceMapperDouble(schema: $schema);
		$sync = $this->sync(mapper: $mapper, settings: ['dossier_informatieobject_schema' => '42', 'dossier_clearance_group_map' => 'juristen:geheim']);

		$this->assertSame('written', $sync->sync());
		$this->assertSame(1, $mapper->updates);
		$this->assertSame('titel', $schema->getConfiguration()['objectNameField']);
		$this->assertSame([['group' => 'juristen', 'level' => 'geheim']], $schema->getConfiguration()[DocumentClearanceBlock::ANNOTATION]['clearances']);

		$this->assertSame('unchanged', $sync->sync(), 'a second run writes nothing');
		$this->assertSame(1, $mapper->updates);
	}//end testTheSyncWritesTheStoredSchema()

	/**
	 * Without the block, the schema setting or OpenRegister nothing is written; a failure is logged, not thrown.
	 *
	 * @return void
	 */
	public function testTheSyncWritesNothingItCannotPlace(): void {
		$bare = new ClearanceMapperDouble(schema: new ClearanceSchemaDouble(configuration: []));
		$this->assertSame('unavailable', $this->sync(mapper: $bare, settings: ['dossier_informatieobject_schema' => '42'])->sync());
		$this->assertSame('unavailable', $this->sync(mapper: $bare, settings: [])->sync());
		$this->assertSame('unavailable', $this->sync(mapper: null, settings: ['dossier_informatieobject_schema' => '42'])->sync());
		$this->assertSame(0, $bare->updates);

		$failing = new ClearanceMapperDouble(schema: null);
		$this->assertSame('failed', $this->sync(mapper: $failing, settings: ['dossier_informatieobject_schema' => '42'])->sync());
	}//end testTheSyncWritesNothingItCannotPlace()

	/**
	 * A settings save syncs only when it touched a clearance setting.
	 *
	 * @return void
	 */
	public function testASaveSyncsOnlyWhenItTouchedAClearanceSetting(): void {
		$schema = new ClearanceSchemaDouble(configuration: [DocumentClearanceBlock::ANNOTATION => $this->shipped()]);
		$mapper = new ClearanceMapperDouble(schema: $schema);
		$sync = $this->sync(mapper: $mapper, settings: ['dossier_informatieobject_schema' => '42', 'dossier_default_clearance' => 'vertrouwelijk']);

		$this->assertSame('untouched', $sync->afterSave(saved: ['geo_default_zoom' => '7']));
		$this->assertSame('written', $sync->afterSave(saved: ['dossier_default_clearance' => 'vertrouwelijk']));
		$this->assertSame('vertrouwelijk', $schema->getConfiguration()[DocumentClearanceBlock::ANNOTATION]['default']);
	}//end testASaveSyncsOnlyWhenItTouchedAClearanceSetting()

	/**
	 * The repair step runs the sync and reports what it did.
	 *
	 * @return void
	 */
	public function testTheRepairStepRunsTheSync(): void {
		$schema = new ClearanceSchemaDouble(configuration: [DocumentClearanceBlock::ANNOTATION => $this->shipped()]);
		$step = new WriteDocumentClearanceIntoSchema(
			sync: $this->sync(mapper: new ClearanceMapperDouble(schema: $schema), settings: ['dossier_informatieobject_schema' => '42', 'dossier_clearance_group_map' => 'juristen:geheim'])
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Dossiq document clearance: written.');

		$step->run($output);
		$this->assertNotSame('', $step->getName());
	}//end testTheRepairStepRunsTheSync()

	/**
	 * A sync over doubles.
	 *
	 * @param ClearanceMapperDouble|null $mapper The schema mapper, null when OpenRegister is absent.
	 * @param array<string, string> $settings The app config.
	 *
	 * @return DocumentClearanceSync
	 */
	private function sync(?ClearanceMapperDouble $mapper, array $settings): DocumentClearanceSync {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($settings[$key] ?? $default)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn($mapper !== null);
		$container->method('get')->willReturn($mapper);

		return new DocumentClearanceSync(appConfig: $appConfig, container: $container, logger: $this->createMock(LoggerInterface::class));
	}//end sync()
}//end class

/**
 * A stored schema: its configuration only.
 */
class ClearanceSchemaDouble {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $configuration The stored configuration.
	 */
	public function __construct(
		private array $configuration,
	) {
	}//end __construct()

	/**
	 * The configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function getConfiguration(): array {
		return $this->configuration;
	}//end getConfiguration()

	/**
	 * Replace the configuration.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return void
	 */
	public function setConfiguration(array $configuration): void {
		$this->configuration = $configuration;
	}//end setConfiguration()
}//end class

/**
 * OpenRegister's schema mapper: find and update, counting updates.
 */
class ClearanceMapperDouble {

	/**
	 * How many updates were written.
	 *
	 * @var int
	 */
	public int $updates = 0;

	/**
	 * Constructor.
	 *
	 * @param ClearanceSchemaDouble|null $schema The schema find returns; null makes find throw.
	 */
	public function __construct(
		private readonly ?ClearanceSchemaDouble $schema,
	) {
	}//end __construct()

	/**
	 * Find the schema.
	 *
	 * @param string $id The schema id.
	 *
	 * @return ClearanceSchemaDouble
	 */
	public function find(string $id): ClearanceSchemaDouble {
		if ($this->schema === null) {
			throw new RuntimeException('no schema ' . $id);
		}

		return $this->schema;
	}//end find()

	/**
	 * Store the schema.
	 *
	 * @param ClearanceSchemaDouble $schema The schema.
	 *
	 * @return ClearanceSchemaDouble
	 */
	public function update(ClearanceSchemaDouble $schema): ClearanceSchemaDouble {
		$this->updates++;

		return $schema;
	}//end update()
}//end class
