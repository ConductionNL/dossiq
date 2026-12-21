<?php

/**
 * CopyShippedStatusPhases unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\CopyShippedStatusPhases;
use OCA\Dossiq\Repair\Support\ShippedStatusPhases;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A stored status type from before phases gets the shipped phase, once; nothing else changes.
 *
 * @covers \OCA\Dossiq\Repair\CopyShippedStatusPhases
 *
 * @covers \OCA\Dossiq\Repair\Support\ShippedStatusPhases
 *
 * @uses \OCA\Dossiq\Service\Settings\RegisterFragmentMerger
 *
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 */
class CopyShippedStatusPhasesTest extends TestCase {

	/**
	 * The phase the shipped register gives Omgevingsvergunning's "In behandeling".
	 */
	private const ASSESSMENT = ['nl' => 'Beoordeling', 'en' => 'Assessment'];

	/**
	 * The store the step reads and writes.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * A fresh store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
	}//end setUp()

	/**
	 * The step over the store and the given register.
	 *
	 * @param string $registerFile The register file; '' for the shipped one.
	 * @param string $fragmentDir  The fragments; '' for the shipped ones.
	 *
	 * @return CopyShippedStatusPhases
	 */
	private function step(string $registerFile = '', string $fragmentDir = ''): CopyShippedStatusPhases {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'status_type_schema' => 'statusType'][$key] ?? $default)
		);

		return new CopyShippedStatusPhases(
			settingsService: $settings,
			logger: new NullLogger(),
			shipped: new ShippedStatusPhases(registerFile: $registerFile, fragmentDir: $fragmentDir)
		);
	}//end step()

	/**
	 * A stored status type from before phases gets the shipped phase, and a second run writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	public function testAStoredStatusWithoutAPhaseGetsTheShippedOneOnce(): void {
		$this->store->seed(schema: 'statusType', uuid: 'stored-1', row: ['name' => 'In behandeling', 'caseType' => 'ct-1']);
		$this->store->slug(schema: 'statusType', slug: 'omgevingsvergunning-in-behandeling', uuid: 'stored-1');

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('Copied the phase onto 1 stored status type(s).');
		$this->step()->run(output: $output);

		$row = $this->store->row(schema: 'statusType', uuid: 'stored-1');
		$this->assertSame(expected: self::ASSESSMENT, actual: $row['phase']);
		$this->assertSame(expected: 'In behandeling', actual: $row['name']);
		$this->assertSame(expected: 'ct-1', actual: $row['caseType']);

		$writes = $this->store->writes;
		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));
		$this->assertSame(expected: $writes, actual: $this->store->writes);
	}//end testAStoredStatusWithoutAPhaseGetsTheShippedOneOnce()

	/**
	 * A phase an administrator set is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	public function testAnOwnPhaseIsKept(): void {
		$own = ['nl' => 'Advies', 'en' => 'Advice'];
		$this->store->seed(schema: 'statusType', uuid: 'stored-1', row: ['name' => 'In behandeling', 'phase' => $own]);
		$this->store->slug(schema: 'statusType', slug: 'omgevingsvergunning-in-behandeling', uuid: 'stored-1');

		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: $own, actual: $this->store->row(schema: 'statusType', uuid: 'stored-1')['phase']);
		$this->assertSame(expected: 0, actual: $this->store->writes);
	}//end testAnOwnPhaseIsKept()

	/**
	 * A fragment's phase wins over the register file's, nothing is created, and rows without a phase or of another schema are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	public function testFragmentsMergeAndNothingIsCreated(): void {
		$dir = sys_get_temp_dir() . '/dq-phase-' . bin2hex(random_bytes(4));
		mkdir($dir);
		mkdir($dir . '/register.d');
		file_put_contents($dir . '/register.json', json_encode(['components' => ['objects' => [
			['@self' => ['schema' => 'statusType', 'slug' => 'held'], 'name' => 'Ontvangen', 'phase' => 'Ontvangst'],
			['@self' => ['schema' => 'statusType', 'slug' => 'not-held'], 'name' => 'Besluit', 'phase' => 'Besluit'],
			['@self' => ['schema' => 'statusType', 'slug' => 'final'], 'name' => 'Afgehandeld'],
			['@self' => ['schema' => 'caseType', 'slug' => 'a-type'], 'phase' => 'Ontvangst'],
		]]]));
		file_put_contents($dir . '/register.d/10-a.json', json_encode(['components' => ['objects' => [
			['@self' => ['schema' => 'statusType', 'slug' => 'fragment'], 'name' => 'Lakken', 'phase' => 'Beoordeling'],
		]]]));
		foreach (['held' => 'h', 'final' => 'f', 'a-type' => 't', 'fragment' => 'g'] as $slug => $uuid) {
			$schema = 'statusType';
			if ($slug === 'a-type') {
				$schema = 'caseType';
			}

			$this->store->seed(schema: $schema, uuid: $uuid, row: ['name' => $slug]);
			$this->store->slug(schema: $schema, slug: $slug, uuid: $uuid);
		}

		try {
			$this->step(registerFile: $dir . '/register.json', fragmentDir: $dir . '/register.d')
				->run(output: $this->createMock(originalClassName: IOutput::class));
		} finally {
			unlink($dir . '/register.d/10-a.json');
			unlink($dir . '/register.json');
			rmdir($dir . '/register.d');
			rmdir($dir);
		}

		$this->assertSame(expected: 'Ontvangst', actual: $this->store->row(schema: 'statusType', uuid: 'h')['phase']);
		$this->assertSame(expected: 'Beoordeling', actual: $this->store->row(schema: 'statusType', uuid: 'g')['phase']);
		$this->assertArrayNotHasKey(key: 'phase', array: $this->store->row(schema: 'statusType', uuid: 'f'));
		$this->assertArrayNotHasKey(key: 'phase', array: $this->store->row(schema: 'caseType', uuid: 't'));
		$this->assertSame(expected: ['h', 'f', 'g'], actual: array_column($this->store->all(schema: 'statusType'), 'id'));
		$this->assertSame(expected: 2, actual: $this->store->writes);
	}//end testFragmentsMergeAndNothingIsCreated()

	/**
	 * Without OpenRegister the step says so and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	public function testWithoutOpenRegisterTheStepSkips(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: 'skipping'));

		(new CopyShippedStatusPhases(settingsService: $settings, logger: new NullLogger()))->run(output: $output);
	}//end testWithoutOpenRegisterTheStepSkips()
}//end class
