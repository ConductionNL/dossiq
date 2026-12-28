<?php

/**
 * ZgwWriteMapping outbound and patch tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use JsonSerializable;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ResourceWrite;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use OCA\Dossiq\Service\Zgw\ZgwWriteMapping;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A saved entity is serialised before it is mapped out; a patch keeps what it does not name.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwWriteMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwPatchMerger::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwReadOnlyEcho::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwStoredStringFields::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\ZgwMappingFiles::class)]
class ZgwWriteMappingCoverageTest extends TestCase {

	/**
	 * The field mapping.
	 *
	 * @var ZgwFieldMapping&MockObject
	 */
	private ZgwFieldMapping $fieldMapping;

	/**
	 * The mapping under test.
	 *
	 * @var ZgwWriteMapping
	 */
	private ZgwWriteMapping $mapping;

	/**
	 * Build the mapping over a mocked ZGW service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fieldMapping = $this->createMock(originalClassName: ZgwFieldMapping::class);
		$parts = $this->createMock(originalClassName: ZgwRequestParts::class);
		$parts->method('baseUrl')->willReturn('https://nc.example/zaken/api/v1/zaken');

		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$zgw->method('fieldMapping')->willReturn($this->fieldMapping);
		$zgw->method('requestParts')->willReturn($parts);

		$this->mapping = new ZgwWriteMapping(zgw: $zgw);
	}//end setUp()

	/**
	 * A write on the zaken route.
	 *
	 * @param array|null $existing The stored object.
	 * @param array      $body     The request body.
	 *
	 * @return ResourceWrite
	 */
	private function write(?array $existing = null, array $body = []): ResourceWrite {
		return new ResourceWrite(
			route: new ResourceRoute(
				request: $this->createMock(originalClassName: IRequest::class),
				api: 'zaken',
				resource: 'zaken',
				uuid: 'case-1'
			),
			mapping: ['reverseMapping' => ['title' => '{{ omschrijving }}', 'status' => '{{ status }}']],
			existing: $existing,
			body: $body
		);
	}//end write()

	/**
	 * A saved entity that is not an array is serialised before it is mapped.
	 *
	 * @return void
	 */
	public function testASavedEntityIsSerialisedBeforeMapping(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * The serialised entity.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'case-1', 'title' => 'Dakkapel'];
			}
		};
		$this->fieldMapping->expects($this->once())
			->method('outboundFor')
			->with(['id' => 'case-1', 'title' => 'Dakkapel'], $this->anything(), 'https://nc.example/zaken/api/v1/zaken')
			->willReturn(['omschrijving' => 'Dakkapel']);

		$out = $this->mapping->outboundFor(write: $this->write(), object: $entity);

		$this->assertSame(expected: ['omschrijving' => 'Dakkapel'], actual: $out['mapped']);
		$this->assertSame(expected: ['id' => 'case-1', 'title' => 'Dakkapel'], actual: $out['objectData']);
		$this->assertSame(expected: 'https://nc.example/zaken/api/v1/zaken', actual: $out['baseUrl']);
	}//end testASavedEntityIsSerialisedBeforeMapping()

	/**
	 * A patch keeps the stored fields its body does not name.
	 *
	 * @return void
	 */
	public function testAPatchKeepsWhatItDoesNotName(): void {
		$this->fieldMapping->method('inboundFor')->willReturn(['title' => 'Nieuw', 'status' => null]);

		$data = $this->mapping->updatedData(
			write: $this->write(existing: ['title' => 'Oud', 'status' => 'open'], body: ['omschrijving' => 'Nieuw']),
			ruleResult: ['enrichedBody' => ['omschrijving' => 'Nieuw'], 'patch' => true]
		);

		$this->assertSame(expected: 'Nieuw', actual: $data['title']);
		$this->assertSame(expected: 'open', actual: $data['status']);
	}//end testAPatchKeepsWhatItDoesNotName()
}//end class
