<?php

/**
 * WOZ contract test (brk-woz-register-adapters).
 *
 * Offline contract lane: feeds the integriq-backed adapter the WOZ records
 * from recorded fixtures of the Haal Centraal WOZ Bevragen search and
 * singular shapes, as integriq's WOZ property source hands them over, and
 * asserts the field mapping, most-recent-valuation selection included. No
 * network access is needed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Woz
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\External\Woz;

use OCA\Dossiq\Service\External\Integriq\IntegriqRecordSource;
use OCA\Dossiq\Service\External\Woz\IntegriqWozAdapter;
use OCA\Dossiq\Service\External\Woz\WozResponseMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The WOZ record shapes map to dossiq's WOZ object envelope.
 */
#[CoversClass(IntegriqWozAdapter::class)]
#[CoversClass(WozResponseMapper::class)]
#[UsesClass(\OCA\Dossiq\Service\External\Woz\WozLookupResult::class)]
#[UsesClass(\OCA\Dossiq\Service\External\RegisterValues::class)]
class WozContractTest extends TestCase {
	private const FIXTURES = __DIR__ . '/../../../../fixtures/contracts/woz';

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
	 * @return IntegriqWozAdapter
	 */
	private function adapter(array $records, array $record): IntegriqWozAdapter {
		$source = $this->createStub(type: IntegriqRecordSource::class);
		$source->method('search')->willReturn($records);
		$source->method('record')->willReturn($record);

		return new IntegriqWozAdapter(source: $source, mapper: new WozResponseMapper());
	}//end adapter()

	/**
	 * The search records map field by field.
	 *
	 * @return void
	 */
	public function testAddressContractAgainstSearchRecords(): void {
		$records = $this->fixture(fixture: 'wozobjecten-search.json')['_embedded']['wozObjecten'];

		$result = $this->adapter(records: $records, record: [])->lookupAddress(postcode: '1234AB', houseNumber: '10');

		$this->assertSame(expected: 'FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: '05180000001234', actual: $result->wozObject['wozobjectnummer']);
		$this->assertSame(expected: '0518010000123456', actual: $result->wozObject['addressDesignationId']);
		$this->assertSame(expected: 250, actual: $result->wozObject['grondoppervlakte']);
		$this->assertSame(expected: ['woonfunctie'], actual: $result->wozObject['gebruiksdoel']);
		$this->assertSame(expected: 385000, actual: $result->wozObject['value']);
		$this->assertSame(expected: '2025-01-01', actual: $result->wozObject['waardepeildatum']);
		$this->assertSame(expected: 'integriq', actual: $result->extras['tier']);
	}//end testAddressContractAgainstSearchRecords()

	/**
	 * The singular record maps with its most recent valuation.
	 *
	 * @return void
	 */
	public function testObjectContractAgainstSingularRecord(): void {
		$record = $this->fixture(fixture: 'wozobject-05180000001234.json')['wozObject'];

		$result = $this->adapter(records: [], record: $record)->lookupByWozObjectNummer(wozobjectnummer: '05180000001234');

		$this->assertSame(expected: 'FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: 385000, actual: $result->wozObject['value']);
		$this->assertSame(expected: '2025-01-01', actual: $result->wozObject['waardepeildatum']);
	}//end testObjectContractAgainstSingularRecord()
}//end class
