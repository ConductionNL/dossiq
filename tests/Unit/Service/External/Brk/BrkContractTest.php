<?php

/**
 * BRK contract test (brk-woz-register-adapters).
 *
 * Offline contract lane: feeds the integriq-backed adapter the Kadaster
 * records from recorded fixtures of the Haal Centraal BRK Bevragen v2
 * search and singular shapes, as integriq's BRK property source hands them
 * over, and asserts the field mapping. No network access is needed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Brk
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\External\Brk;

use OCA\Dossiq\Service\External\Brk\BrkResponseMapper;
use OCA\Dossiq\Service\External\Brk\IntegriqBrkAdapter;
use OCA\Dossiq\Service\External\Integriq\IntegriqRecordSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The Kadaster record shapes map to dossiq's parcel envelope.
 */
#[CoversClass(IntegriqBrkAdapter::class)]
#[CoversClass(BrkResponseMapper::class)]
#[UsesClass(\OCA\Dossiq\Service\External\Brk\BrkLookupResult::class)]
#[UsesClass(\OCA\Dossiq\Service\External\RegisterValues::class)]
class BrkContractTest extends TestCase {
	private const FIXTURES = __DIR__ . '/../../../../fixtures/contracts/brk';

	/**
	 * A fixture, decoded.
	 *
	 * @param string $fixture The fixture file name.
	 *
	 * @return array<string,mixed>
	 */
	private function fixture(string $fixture): array {
		$body = file_get_contents(self::FIXTURES . '/' . $fixture);
		$this->assertIsString(actual: $body, message: "fixture {$fixture} must exist");

		return json_decode(json: $body, associative: true, flags: JSON_THROW_ON_ERROR);
	}//end fixture()

	/**
	 * An adapter whose integriq source answers the given records.
	 *
	 * @param array<int,array<string,mixed>> $records The search answer.
	 * @param array<string,mixed>            $record  The record answer.
	 *
	 * @return IntegriqBrkAdapter
	 */
	private function adapter(array $records, array $record): IntegriqBrkAdapter {
		$source = $this->createStub(type: IntegriqRecordSource::class);
		$source->method('search')->willReturn($records);
		$source->method('record')->willReturn($record);

		return new IntegriqBrkAdapter(source: $source, mapper: new BrkResponseMapper());
	}//end adapter()

	/**
	 * The search records map field by field.
	 *
	 * @return void
	 */
	public function testKadastraleAanduidingContractAgainstSearchRecords(): void {
		$records = $this->fixture(fixture: 'kadastraalonroerendezaken-search.json')['_embedded']['kadastraalOnroerendeZaken'];

		$result = $this->adapter(records: $records, record: [])
			->lookupByKadastraleAanduiding(municipalityCode: 'VBS01', section: 'A', perceelnummer: '1234');

		$this->assertSame(expected: 'FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: 'Voorbeeldstad', actual: $result->parcel['kadastraleGemeente']);
		$this->assertSame(expected: 'VBSTD', actual: $result->parcel['kadastraleGemeenteCode']);
		$this->assertSame(expected: 'A', actual: $result->parcel['sectie']);
		$this->assertSame(expected: 1234, actual: $result->parcel['perceelnummer']);
		$this->assertSame(expected: 350, actual: $result->parcel['oppervlakte']);
		$this->assertSame(expected: ['wonen'], actual: $result->parcel['soortCultuurBebouwd']);
		$this->assertSame(expected: 'ZG0001', actual: $result->parcel['zakelijkGerechtigden'][0]['identificatie']);
		$this->assertSame(expected: ['lng' => 4.4699, 'lat' => 51.9244], actual: $result->parcel['geo']);
		$this->assertSame(expected: 'integriq', actual: $result->extras['tier']);
	}//end testKadastraleAanduidingContractAgainstSearchRecords()

	/**
	 * The singular record maps, and without a centroid the geo is null.
	 *
	 * @return void
	 */
	public function testObjectContractAgainstSingularRecord(): void {
		$record = $this->fixture(fixture: 'kadastraalonroerendezaak-10280123450000.json')['kadastraalOnroerendeZaak'];

		$result = $this->adapter(records: [], record: $record)->lookupObject(id: '10280123450000');

		$this->assertSame(expected: 'FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: 350, actual: $result->parcel['oppervlakte']);
		$this->assertNull(actual: $result->parcel['geo'], message: 'the id-lookup fixture carries no centroideLL, so geo is null');
	}//end testObjectContractAgainstSingularRecord()
}//end class
