<?php

/**
 * Tests for IntegriqBrkAdapter.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Brk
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

namespace OCA\Dossiq\Tests\Unit\Service\External\Brk;

use OCA\Dossiq\Service\External\Brk\BrkResponseMapper;
use OCA\Dossiq\Service\External\Brk\IntegriqBrkAdapter;
use OCA\Dossiq\Service\External\Integriq\IntegriqRecordSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A BRK lookup validates the aanduiding, asks integriq's BRK source and maps
 * the records it returns; it builds no HTTP request itself.
 */
#[CoversClass(IntegriqBrkAdapter::class)]
#[UsesClass(BrkResponseMapper::class)]
#[UsesClass(\OCA\Dossiq\Service\External\Brk\BrkLookupResult::class)]
#[UsesClass(\OCA\Dossiq\Service\External\RegisterValues::class)]
class IntegriqBrkAdapterTest extends TestCase {
	/**
	 * A Kadaster record as integriq's BRK source returns it.
	 *
	 * @param string      $id        The identificatie.
	 * @param string|null $volgnummer The appartementsrecht volgnummer.
	 *
	 * @return array<string,mixed>
	 */
	private static function record(string $id, ?string $volgnummer = null): array {
		return [
			'identificatie' => $id,
			'kadastraleAanduiding' => [
				'kadastraleGemeentecode' => ['value' => 'ASD04'],
				'sectie' => 'K',
				'perceelnummer' => 1234,
				'appartementsrechtvolgnummer' => $volgnummer,
			],
		];
	}//end record()

	/**
	 * An adapter over a record source that answers what it is told to.
	 *
	 * @param array|string $search What a search answers.
	 * @param array|string $record What a record read answers.
	 * @param array        $asked  Filled with the calls made.
	 *
	 * @return IntegriqBrkAdapter
	 */
	private function adapter(array|string $search, array|string $record, array &$asked = []): IntegriqBrkAdapter {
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

		return new IntegriqBrkAdapter(source: $source, mapper: new BrkResponseMapper());
	}//end adapter()

	/**
	 * The aanduiding goes to integriq's BRK source as one query, and each record comes back mapped.
	 *
	 * @return void
	 */
	public function testAnAanduidingIsLookedUpThroughIntegriq(): void {
		$asked  = [];
		$result = $this->adapter(search: [self::record(id: 'p1'), self::record(id: 'p2')], record: [], asked: $asked)
			->lookupByKadastraleAanduiding(municipalityCode: 'asd04', section: 'k', perceelnummer: '1234');

		$this->assertSame(expected: [['search', IntegriqBrkAdapter::SOURCE, 'ASD04 K 1234']], actual: $asked);
		$this->assertSame(expected: 'FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: 2, actual: $result->extras['count']);
		$this->assertSame(expected: 'ASD04', actual: $result->parcel['kadastraleGemeenteCode']);
		$this->assertSame(expected: 1234, actual: $result->parcel['perceelnummer']);
	}//end testAnAanduidingIsLookedUpThroughIntegriq()

	/**
	 * A volgnummer keeps only the apartment right it names.
	 *
	 * @return void
	 */
	public function testAVolgnummerNarrowsTheMatches(): void {
		$result = $this->adapter(search: [self::record(id: 'p1', volgnummer: 'A1'), self::record(id: 'p2', volgnummer: 'A2')], record: [])
			->lookupByKadastraleAanduiding(municipalityCode: 'ASD04', section: 'K', perceelnummer: '1234', sequenceNumber: 'a2');

		$this->assertSame(expected: 'FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: 1, actual: $result->extras['count']);
		$this->assertSame(expected: 'A2', actual: $result->parcel['appartementsrechtVolgnummer']);
	}//end testAVolgnummerNarrowsTheMatches()

	/**
	 * A volgnummer no record carries is NOT_FOUND; an empty volgnummer narrows nothing.
	 *
	 * @return void
	 */
	public function testAVolgnummerWithoutAMatchIsNotFoundAndAnEmptyOneIsIgnored(): void {
		$records = [self::record(id: 'p1', volgnummer: 'A1'), self::record(id: 'p2')];

		$none = $this->adapter(search: $records, record: [])
			->lookupByKadastraleAanduiding(municipalityCode: 'ASD04', section: 'K', perceelnummer: '1234', sequenceNumber: 'A9');
		$all  = $this->adapter(search: $records, record: [])
			->lookupByKadastraleAanduiding(municipalityCode: 'ASD04', section: 'K', perceelnummer: '1234', sequenceNumber: '');

		$this->assertSame(expected: 'NOT_FOUND', actual: $none->lookupStatus);
		$this->assertSame(expected: 'FOUND', actual: $all->lookupStatus);
		$this->assertSame(expected: 2, actual: $all->extras['count']);
	}//end testAVolgnummerWithoutAMatchIsNotFoundAndAnEmptyOneIsIgnored()

	/**
	 * No records is NOT_FOUND; an unanswered search is LOOKUP_ERROR with integriq's reason.
	 *
	 * @return void
	 */
	public function testNothingFoundAndNoAnswerAreDifferent(): void {
		$none = $this->adapter(search: [], record: [])->lookupByKadastraleAanduiding(municipalityCode: 'ASD04', section: 'K', perceelnummer: '1');
		$down = $this->adapter(search: IntegriqRecordSource::REASON_NOT_INSTALLED, record: [])
			->lookupByKadastraleAanduiding(municipalityCode: 'ASD04', section: 'K', perceelnummer: '1');

		$this->assertSame(expected: 'NOT_FOUND', actual: $none->lookupStatus);
		$this->assertSame(expected: 'LOOKUP_ERROR', actual: $down->lookupStatus);
		$this->assertSame(expected: IntegriqRecordSource::REASON_NOT_INSTALLED, actual: $down->extras['reason']);
	}//end testNothingFoundAndNoAnswerAreDifferent()

	/**
	 * A malformed aanduiding is refused before integriq is asked.
	 *
	 * @return void
	 */
	public function testAMalformedAanduidingIsRefusedWithoutAsking(): void {
		$asked   = [];
		$adapter = $this->adapter(search: [], record: [], asked: $asked);

		$refusals = [
			'invalid-gemeentecode' => ['', 'K', '1', null],
			'invalid-sectie' => ['ASD04', 'K1', '1', null],
			'invalid-perceelnummer' => ['ASD04', 'K', '123456', null],
			'invalid-volgnummer' => ['ASD04', 'K', '1', 'B1'],
		];
		foreach ($refusals as $reason => [$code, $section, $number, $volgnummer]) {
			$result = $adapter->lookupByKadastraleAanduiding(
				municipalityCode: $code,
				section: $section,
				perceelnummer: $number,
				sequenceNumber: $volgnummer
			);
			$this->assertSame(expected: 'INVALID_INPUT', actual: $result->lookupStatus);
			$this->assertSame(expected: $reason, actual: $result->extras['reason']);
		}

		$this->assertSame(expected: [], actual: $asked);
	}//end testAMalformedAanduidingIsRefusedWithoutAsking()

	/**
	 * An object is read by its identificatie through integriq.
	 *
	 * @return void
	 */
	public function testAnObjectIsReadThroughIntegriq(): void {
		$asked  = [];
		$result = $this->adapter(search: [], record: self::record(id: 'p9'), asked: $asked)->lookupObject(id: 'p9');

		$this->assertSame(expected: [['record', IntegriqBrkAdapter::SOURCE, 'p9']], actual: $asked);
		$this->assertSame(expected: 'FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: 'K', actual: $result->parcel['sectie']);
	}//end testAnObjectIsReadThroughIntegriq()

	/**
	 * An empty id is refused, and an unanswered read is LOOKUP_ERROR.
	 *
	 * @return void
	 */
	public function testAnObjectReadCanBeRefusedOrUnanswered(): void {
		$this->assertSame(expected: 'INVALID_INPUT', actual: $this->adapter(search: [], record: [])->lookupObject(id: '')->lookupStatus);

		$down = $this->adapter(search: [], record: IntegriqRecordSource::REASON_UNREACHABLE)->lookupObject(id: 'p9');
		$this->assertSame(expected: 'LOOKUP_ERROR', actual: $down->lookupStatus);
		$this->assertSame(expected: IntegriqRecordSource::REASON_UNREACHABLE, actual: $down->extras['reason']);
	}//end testAnObjectReadCanBeRefusedOrUnanswered()

	/**
	 * An empty record is NOT_FOUND, not a FOUND with an empty parcel.
	 *
	 * @return void
	 */
	public function testAnEmptyRecordIsNotFound(): void {
		$result = $this->adapter(search: [], record: [])->lookupObject(id: 'p9');

		$this->assertSame(expected: 'NOT_FOUND', actual: $result->lookupStatus);
		$this->assertSame(expected: [], actual: $result->parcel);
	}//end testAnEmptyRecordIsNotFound()
}//end class
