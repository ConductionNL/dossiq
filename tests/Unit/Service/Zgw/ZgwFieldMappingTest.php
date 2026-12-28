<?php

/**
 * ZGW field mapping test.
 *
 * The mapping built straight on the class rather than through ZgwService
 * (ZgwMappingStepsGoldenTest and ZgwCommunicationChannelBoundaryTest cover
 * that path): what the engine is handed each way, what is nulled or dropped
 * afterwards, and that only a zaak goes through the channel mapping.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\CommunicationChannel;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwInboundMapping;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwQueryFilters::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
class ZgwFieldMappingTest extends TestCase {

	/**
	 * Every input the engine was handed, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $inputs = [];

	/**
	 * Every channel call, as its direction.
	 *
	 * @var array<int, string>
	 */
	public array $channelCalls = [];

	/**
	 * The mapper over an engine answering $answer and a channel mapping that marks what it did.
	 *
	 * @param array<string, mixed> $answer What the engine answers.
	 *
	 * @return ZgwFieldMapping
	 */
	private function mapper(array $answer): ZgwFieldMapping {
		$engine = new class ($this, $answer) {
			/**
			 * Constructor.
			 *
			 * @param ZgwFieldMappingTest  $test   The test, to record the input.
			 * @param array<string, mixed> $answer The answer.
			 */
			public function __construct(private ZgwFieldMappingTest $test, private array $answer) {
			}

			/**
			 * Record the input and answer.
			 *
			 * @param object               $mapping The mapping.
			 * @param array<string, mixed> $input   The input.
			 *
			 * @return array<string, mixed>
			 */
			public function executeMapping(object $mapping, array $input): array {
				$this->test->inputs[] = $input;
				return $this->answer;
			}
		};

		$channels = $this->createMock(originalClassName: CommunicationChannel::class);
		$channels->method('outbound')->willReturnCallback(function (array $case, array $mapped): array {
			$this->channelCalls[] = 'outbound';
			return $mapped + ['communicatiekanaal' => 'https://channel/' . ($case['communicationChannel'] ?? '')];
		});
		$channels->method('inbound')->willReturnCallback(function (array $body, array $mapped): array {
			$this->channelCalls[] = 'inbound';
			return $mapped + ['communicationChannel' => 'slug'];
		});

		return new ZgwFieldMapping(mappingService: $engine, channels: $channels);
	}//end mapper()

	/**
	 * Outbound, a document gets its markers and download URL, and the nullable fields left empty become null.
	 *
	 * @return void
	 */
	public function testAnOutboundDocumentGetsItsMarkersAndNulls(): void {
		$outbound = new ZgwOutboundMapping(
			mapping: (object)[],
			mappingConfig: ['zgwResource' => 'enkelvoudiginformatieobject', 'valueMapping' => ['v' => 1], 'nullableFields' => ['titel', 'ontbreekt']],
			baseUrl: 'https://zgw.test/eio'
		);

		$mapped = $this->mapper(answer: ['titel' => '', 'auteur' => ''])->outbound(
			objectData: ['title' => 'Nota', '@self' => ['id' => 'd-1', 'created' => 'c', 'updated' => 'u']],
			outbound: $outbound
		);

		$this->assertSame(expected: ['titel' => null, 'auteur' => ''], actual: $mapped);
		$this->assertSame(
			expected: [
				'title' => 'Nota', '@self' => ['id' => 'd-1', 'created' => 'c', 'updated' => 'u'], '_baseUrl' => 'https://zgw.test/eio',
				'_valueMappings' => ['v' => 1], '_uuid' => 'd-1', '_created' => 'c', '_updated' => 'u',
				'_downloadUrl' => 'https://zgw.test/eio/d-1/download',
			],
			actual: $this->inputs[0]
		);
		$this->assertSame(expected: [], actual: $this->channelCalls);
	}//end testAnOutboundDocumentGetsItsMarkersAndNulls()

	/**
	 * Outbound, a document without an id gets no download URL, and only a zaak goes through the channel mapping.
	 *
	 * @return void
	 */
	public function testOnlyAZaakIsChannelMappedAndAnIdlessDocumentHasNoDownload(): void {
		$mapper = $this->mapper(answer: ['x' => 1]);
		$document = new ZgwOutboundMapping(mapping: (object)[], mappingConfig: ['zgwResource' => 'enkelvoudiginformatieobject'], baseUrl: 'b');
		$mapper->outbound(objectData: [], outbound: $document);
		$this->assertArrayNotHasKey(key: '_downloadUrl', array: $this->inputs[0]);
		$this->assertSame(expected: '', actual: $this->inputs[0]['_uuid']);

		$zaak = $mapper->outbound(
			objectData: ['id' => 'z-1', 'communicationChannel' => 'post'],
			outbound: new ZgwOutboundMapping(mapping: (object)[], mappingConfig: ['zgwResource' => 'zaak'], baseUrl: 'b')
		);
		$this->assertSame(expected: ['x' => 1, 'communicatiekanaal' => 'https://channel/post'], actual: $zaak);
		$this->assertSame(expected: ['outbound'], actual: $this->channelCalls);
	}//end testOnlyAZaakIsChannelMappedAndAnIdlessDocumentHasNoDownload()

	/**
	 * Inbound, the routing parameters are dropped and the default nullables that came back empty are removed.
	 *
	 * @return void
	 */
	public function testAnInboundBodyDropsRoutingAndEmptyDefaultNullables(): void {
		$mapped = $this->mapper(answer: ['endDate' => '', 'deadline' => '2026-01-01', 'title' => '', 'parentCase' => ''])->inbound(
			body: ['_route' => 'r', 'zgwApi' => 'zaken', 'resource' => 'zaken', 'uuid' => 'u', 'omschrijving' => 'o'],
			inbound: new ZgwInboundMapping(mapping: (object)[], mappingConfig: ['zgwResource' => 'status', 'valueMapping' => ['v' => 2]])
		);

		$this->assertSame(expected: ['deadline' => '2026-01-01', 'title' => ''], actual: $mapped);
		$this->assertSame(expected: ['omschrijving' => 'o', '_valueMappings' => ['v' => 2]], actual: $this->inputs[0]);
		$this->assertSame(expected: [], actual: $this->channelCalls);
	}//end testAnInboundBodyDropsRoutingAndEmptyDefaultNullables()

	/**
	 * Inbound, a mapping's own nullable list replaces the default, and a zaak goes through the channel mapping.
	 *
	 * @return void
	 */
	public function testAnInboundZaakUsesItsOwnNullablesAndTheChannel(): void {
		$mapped = $this->mapper(answer: ['endDate' => '', 'title' => ''])->inbound(
			body: ['omschrijving' => 'o'],
			inbound: new ZgwInboundMapping(mapping: (object)[], mappingConfig: ['zgwResource' => 'zaak', 'inboundNullable' => ['title']])
		);

		$this->assertSame(expected: ['endDate' => '', 'communicationChannel' => 'slug'], actual: $mapped);
		$this->assertSame(expected: ['inbound'], actual: $this->channelCalls);
	}//end testAnInboundZaakUsesItsOwnNullablesAndTheChannel()
	public function testTheEntitiesMapOnlyWhatTheirDirectionNames(): void {
		$mapper = new ZgwFieldMapping(mappingService: null);
		$config = [
			'zgwResource' => 'zaken',
			'propertyMapping' => ['identificatie' => '{{ identifier }}'],
			'reverseMapping' => ['identifier' => '{{ identificatie }}'],
			'reverseUnset' => ['url'],
			'cast' => ['vertrouwelijk' => 'bool'],
		];

		$this->assertSame(
			expected: [
				'name' => 'zgw-outbound-zaken',
				'mapping' => ['identificatie' => '{{ identifier }}'],
				'unset' => [],
				'cast' => ['vertrouwelijk' => 'bool'],
				'passThrough' => false,
			],
			actual: $mapper->outboundEntity(mappingConfig: $config)->fields
		);
		$this->assertSame(
			expected: [
				'name' => 'zgw-inbound-unknown',
				'mapping' => [],
				'unset' => [],
				'cast' => [],
				'passThrough' => false,
			],
			actual: $mapper->inboundEntity(mappingConfig: [])->fields
		);
		$this->assertSame(
			expected: ['url'],
			actual: $mapper->inboundEntity(mappingConfig: $config)->fields['unset']
		);
	}//end testTheEntitiesMapOnlyWhatTheirDirectionNames()

	/**
	 * `outboundFor` and `inboundFor` run with the entity of the configuration they are given.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function testTheForRunsUseTheEntityOfTheirOwnConfiguration(): void {
		$mapper = new class extends ZgwFieldMapping {
			/**
			 * The runs seen, in order.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $runs = [];

			/**
			 * Constructor.
			 */
			public function __construct() {
				parent::__construct(mappingService: null);
			}

			/**
			 * @param array $mappingConfig The configuration.
			 *
			 * @return object
			 */
			public function outboundEntity(array $mappingConfig): object {
				return (object)['for' => 'out ' . $mappingConfig['zgwResource']];
			}

			/**
			 * @param array $mappingConfig The configuration.
			 *
			 * @return object
			 */
			public function inboundEntity(array $mappingConfig): object {
				return (object)['for' => 'in ' . $mappingConfig['zgwResource']];
			}

			/**
			 * @param array              $objectData The object.
			 * @param ZgwOutboundMapping $outbound   The run.
			 *
			 * @return array
			 */
			public function outbound(array $objectData, ZgwOutboundMapping $outbound): array {
				$this->runs[] = [$outbound->mapping->for, $outbound->mappingConfig, $outbound->baseUrl];
				return ['out' => $objectData];
			}

			/**
			 * @param array             $body    The body.
			 * @param ZgwInboundMapping $inbound The run.
			 *
			 * @return array
			 */
			public function inbound(array $body, ZgwInboundMapping $inbound): array {
				$this->runs[] = [$inbound->mapping->for, $inbound->mappingConfig];
				return ['in' => $body];
			}
		};

		$this->assertSame(expected: ['out' => ['id' => 'z-1']], actual: $mapper->outboundFor(objectData: ['id' => 'z-1'], mappingConfig: ['zgwResource' => 'zaak'], baseUrl: 'https://zgw.test/zaken'));
		$this->assertSame(expected: ['in' => ['titel' => 't']], actual: $mapper->inboundFor(body: ['titel' => 't'], mappingConfig: ['zgwResource' => 'status']));
		$this->assertSame(
			expected: [
				['out zaak', ['zgwResource' => 'zaak'], 'https://zgw.test/zaken'],
				['in status', ['zgwResource' => 'status']],
			],
			actual: $mapper->runs
		);
	}//end testTheForRunsUseTheEntityOfTheirOwnConfiguration()
	/**
	 * `queryFilters()` translates mapped ZGW query parameters and drops the reserved ones.
	 *
	 * @return void
	 */
	public function testQueryFiltersTranslateMappedParameters(): void {
		$mapper = new ZgwFieldMapping(mappingService: null);

		$filters = $mapper->queryFilters(
			params: ['identificatie' => 'Z-1', 'page' => 2, 'onbekend' => 'x'],
			mappingConfig: ['queryParameterMapping' => ['identificatie' => ['field' => 'identifier']]]
		);

		self::assertSame(expected: ['identifier' => 'Z-1'], actual: $filters);
	}//end testQueryFiltersTranslateMappedParameters()
}//end class
