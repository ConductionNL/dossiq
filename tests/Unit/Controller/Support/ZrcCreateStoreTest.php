<?php

/**
 * Unit tests for the store side of a ZRC create (method-decomposition 8gq).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ZrcCreateStore;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\ZgwInboundMapping;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;

/**
 * The create store maps the body in through the resource's mapping, saves it where the mapping says, and maps it out.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCreateStoreTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The saved object's uuid comes from its id, else from its @self id, else is empty.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 *
	 * @return void
	 */
	public function testASavedObjectAnswersItsDataAndUuidFromWhereTheMappingSays(): void {
		$store = new class {
			/** @var array<int, array{0: array, 1: mixed, 2: mixed}> */
			public array $saved = [];
			/** @var array<int, array> */
			public array $answers = [];

			/**
			 * Record a save and answer the next row.
			 *
			 * @param array             $object  The object.
			 * @param ObjectSaveOptions $options The options.
			 *
			 * @return array
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->saved[] = [$object, $options->target->register, $options->target->schema];
				return array_shift($this->answers);
			}
		};
		$store->answers = [['id' => 'u-1', 'name' => 'a'], ['@self' => ['id' => 'u-2']], ['name' => 'c']];

		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->bridgeOf($zgw)->method('objectService')->willReturn($store);
		$create = new ZrcCreateStore(zgwService: $zgw, logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($zgw));
		$mapping = ['sourceRegister' => '12', 'sourceSchema' => '34'];

		$this->assertSame(
			expected: [['id' => 'u-1', 'name' => 'a'], 'u-1'],
			actual: $create->saveCreatedObject(englishData: ['name' => 'a'], mappingConfig: $mapping)
		);
		$this->assertSame(expected: 'u-2', actual: $create->saveCreatedObject(englishData: [], mappingConfig: $mapping)[1]);
		$this->assertSame(expected: '', actual: $create->saveCreatedObject(englishData: [], mappingConfig: $mapping)[1]);
		$this->assertSame(expected: [['name' => 'a'], '12', '34'], actual: $store->saved[0]);
	}//end testASavedObjectAnswersItsDataAndUuidFromWhereTheMappingSays()

	/**
	 * The body goes in through the resource's inbound mapping and comes out through its outbound one.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 *
	 * @return void
	 */
	public function testTheBodyIsMappedInAndTheSavedObjectOutByTheResourceMapping(): void {
		$mapping = ['sourceRegister' => '12', 'sourceSchema' => '34'];
		$inbound = new \stdClass();
		$outbound = new \stdClass();
		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->mappingOf($zgw)->method('inboundEntity')->with($mapping)->willReturn($inbound);
		$this->mappingOf($zgw)->method('outboundEntity')->with($mapping)->willReturn($outbound);
		$this->mappingOf($zgw)->expects($this->once())->method('inbound')
			->with(
				['omschrijving' => 'x'],
				$this->callback(callback: static fn (ZgwInboundMapping $run): bool => $run->mapping === $inbound && $run->mappingConfig === $mapping)
			)
			->willReturn(['description' => 'x']);
		$this->mappingOf($zgw)->expects($this->once())->method('outbound')
			->with(
				['description' => 'x'],
				$this->callback(
					callback: static fn (ZgwOutboundMapping $run): bool => $run->mapping === $outbound && $run->mappingConfig === $mapping && $run->baseUrl === 'https://h/zaken'
				)
			)
			->willReturn(['omschrijving' => 'x', 'url' => 'https://h/zaken/u-1']);
		$create = new ZrcCreateStore(zgwService: $zgw, logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($zgw));

		$this->assertSame(expected: ['description' => 'x'], actual: $create->inboundCreateData(body: ['omschrijving' => 'x'], mappingConfig: $mapping));
		$this->assertSame(
			expected: ['omschrijving' => 'x', 'url' => 'https://h/zaken/u-1'],
			actual: $create->mapCreatedOut(objectData: ['description' => 'x'], mappingConfig: $mapping, baseUrl: 'https://h/zaken')
		);
	}//end testTheBodyIsMappedInAndTheSavedObjectOutByTheResourceMapping()
}//end class
