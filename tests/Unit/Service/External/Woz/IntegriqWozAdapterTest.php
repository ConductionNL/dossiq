<?php

/**
 * Tests for IntegriqWozAdapter.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Woz
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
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
 * A WOZ lookup validates its input, asks integriq's WOZ source and maps the
 * records it returns; it builds no HTTP request itself.
 */
#[CoversClass(IntegriqWozAdapter::class)]
#[UsesClass(WozResponseMapper::class)]
#[UsesClass(\OCA\Dossiq\Service\External\Woz\WozLookupResult::class)]
#[UsesClass(\OCA\Dossiq\Service\External\RegisterValues::class)]
class IntegriqWozAdapterTest extends TestCase {
	/**
	 * An adapter over a record source that answers what it is told to.
	 *
	 * @param array|string $search What a search answers.
	 * @param array|string $record What a record read answers.
	 * @param array        $asked  Filled with the calls made.
	 *
	 * @return IntegriqWozAdapter
	 */
	private function adapter(array|string $search, array|string $record, array &$asked = []): IntegriqWozAdapter {
		$source = $this->createStub(type: IntegriqRecordSource::class);
		$source->method('search')->willReturnCallback(
			static function (string $source, string $query) use ($search, &$asked): array|string {
				$asked[] = ['search', $source, $query];

				return $search;
			}
		);
		$source->method('record')->willReturnCallback(
			static function (string $source, string $identifier) use ($record, &$asked): array|string {
				$asked[] = ['record', $source, $identifier];

				return $record;
			}
		);

		return new IntegriqWozAdapter(source: $source, mapper: new WozResponseMapper());
	}//end adapter()

	/**
	 * An address becomes one integriq query, letter and addition included, and the records come back mapped.
	 *
	 * @return void
	 */
	public function testAnAddressIsLookedUpThroughIntegriq(): void {
		$asked   = [];
		$adapter = $this->adapter(search: [['wozobjectnummer' => '0363'], ['wozobjectnummer' => '0364']], record: [], asked: $asked);

		$plain = $adapter->lookupAddress(postcode: '3904 jb', houseNumber: '119');
		$adapter->lookupAddress(postcode: '3904JB', houseNumber: '119', huisletter: 'a', toevoeging: '2');

		$this->assertSame(
			expected: [['search', IntegriqWozAdapter::SOURCE, '3904JB 119'], ['search', IntegriqWozAdapter::SOURCE, '3904JB 119A-2']],
			actual: $asked
		);
		$this->assertSame(expected: 'FOUND', actual: $plain->lookupStatus);
		$this->assertSame(expected: 2, actual: $plain->extras['count']);
		$this->assertSame(expected: '0363', actual: $plain->wozObject['wozobjectnummer']);
	}//end testAnAddressIsLookedUpThroughIntegriq()

	/**
	 * A malformed address is refused before integriq is asked.
	 *
	 * @return void
	 */
	public function testAMalformedAddressIsRefusedWithoutAsking(): void {
		$asked   = [];
		$adapter = $this->adapter(search: [], record: [], asked: $asked);

		$this->assertSame(expected: 'invalid-postcode', actual: $adapter->lookupAddress(postcode: '0904JB', houseNumber: '1')->extras['reason']);
		$this->assertSame(expected: 'invalid-huisnummer', actual: $adapter->lookupAddress(postcode: '3904JB', houseNumber: '1a')->extras['reason']);
		$this->assertSame(expected: 'invalid-nummeraanduiding-id', actual: $adapter->lookupByNummeraanduiding(addressDesignationId: '')->extras['reason']);
		$this->assertSame(expected: 'invalid-wozobjectnummer', actual: $adapter->lookupByWozObjectNummer(wozobjectnummer: '')->extras['reason']);
		$this->assertSame(expected: [], actual: $asked);
	}//end testAMalformedAddressIsRefusedWithoutAsking()

	/**
	 * A nummeraanduiding searches integriq; nothing found and no answer are different results.
	 *
	 * @return void
	 */
	public function testANummeraanduidingSearchesAndReportsWhyNothingCame(): void {
		$asked = [];
		$none  = $this->adapter(search: [], record: [], asked: $asked)->lookupByNummeraanduiding(addressDesignationId: '0345200000012345');
		$down  = $this->adapter(search: IntegriqRecordSource::REASON_NOT_INSTALLED, record: [])
			->lookupByNummeraanduiding(addressDesignationId: '0345200000012345');

		$this->assertSame(expected: [['search', IntegriqWozAdapter::SOURCE, '0345200000012345']], actual: $asked);
		$this->assertSame(expected: 'NOT_FOUND', actual: $none->lookupStatus);
		$this->assertSame(expected: 'LOOKUP_ERROR', actual: $down->lookupStatus);
		$this->assertSame(expected: IntegriqRecordSource::REASON_NOT_INSTALLED, actual: $down->extras['reason']);
	}//end testANummeraanduidingSearchesAndReportsWhyNothingCame()

	/**
	 * A WOZ object is read by its number, or reports why it could not be.
	 *
	 * @return void
	 */
	public function testAnObjectIsReadThroughIntegriq(): void {
		$asked = [];
		$found = $this->adapter(search: [], record: ['wozobjectnummer' => '036300012345'], asked: $asked)
			->lookupByWozObjectNummer(wozobjectnummer: '036300012345');
		$down  = $this->adapter(search: [], record: IntegriqRecordSource::REASON_UNREACHABLE)->lookupByWozObjectNummer(wozobjectnummer: '0363');

		$this->assertSame(expected: [['record', IntegriqWozAdapter::SOURCE, '036300012345']], actual: $asked);
		$this->assertSame(expected: 'FOUND', actual: $found->lookupStatus);
		$this->assertSame(expected: '036300012345', actual: $found->wozObject['wozobjectnummer']);
		$this->assertSame(expected: 'LOOKUP_ERROR', actual: $down->lookupStatus);
		$this->assertSame(expected: IntegriqRecordSource::REASON_UNREACHABLE, actual: $down->extras['reason']);
	}//end testAnObjectIsReadThroughIntegriq()

	/**
	 * An empty record is NOT_FOUND, not a FOUND with an empty WOZ object.
	 *
	 * @return void
	 */
	public function testAnEmptyRecordIsNotFound(): void {
		$result = $this->adapter(search: [], record: [])->lookupByWozObjectNummer(wozobjectnummer: '0363');

		$this->assertSame(expected: 'NOT_FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: [], actual: $result->wozObject);
	}//end testAnEmptyRecordIsNotFound()
}//end class
