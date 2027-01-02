<?php

/**
 * Unit tests for DecidiqDecisionRecords.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionRecords;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * decidiq's besluiten are found, corrected and listed in the BRC's field names.
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\DecidiqDecisionRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DecidiqDecisionStore::class)]
final class DecidiqDecisionRecordsTest extends TestCase {

	/**
	 * A ZGW besluit as decidiq holds it.
	 *
	 * @var array<string, mixed>
	 */
	private const DECISION = [
		'id' => 'dec-1',
		'uuid' => 'dec-1',
		'decisionType' => 'zgw-besluit',
		'lifecycle' => 'decided',
		'title' => 'Omgevingsvergunning Lindelaan 4',
		'text' => 'Vergunning verleend.',
		'background' => 'Getoetst aan het bestemmingsplan.',
		'besluittype' => 'https://ztc.example/besluittypen/7',
		'subjectId' => 'case-1',
		'decisionDate' => '2026-11-20T00:00:00+01:00',
		'externalReference' => 'brc:dec-1',
	];

	/**
	 * The fake object service the records talk to.
	 *
	 * @var FakeDecisionObjects
	 */
	private FakeDecisionObjects $objects;

	/**
	 * The records over a fake object service.
	 *
	 * @param string $schemaId decidiq's decision schema id, '' when decidiq is absent.
	 *
	 * @return DecidiqDecisionRecords
	 */
	private function records(string $schemaId = '77'): DecidiqDecisionRecords {
		$this->objects ??= new FakeDecisionObjects();

		$settings = $this->createMock(SettingsService::class);
		$settings->method('decidiqDecisionSchemaId')->willReturn($schemaId);
		$settings->method('getObjectService')->willReturn($this->objects);

		$dates = $this->createMock(CaseDateNormaliser::class);
		$dates->method('toMoment')->willReturnCallback(
			static fn (mixed $value): string => $value.'T00:00:00+01:00'
		);

		$store = new DecidiqDecisionStore(
			settings: $settings,
			delegation: $this->createMock(ContractDecisionDelegationService::class),
			dates: $dates,
			userSession: $this->createMock(IUserSession::class)
		);

		return new DecidiqDecisionRecords(settings: $settings, dates: $dates, store: $store);
	}//end records()

	/**
	 * A besluit decidiq holds is answered in the BRC's field names.
	 *
	 * @return void
	 */
	public function testABesluitDecidiqHoldsIsFoundInTheBrcNames(): void {
		$records = $this->records();
		$this->objects->rows['dec-1'] = self::DECISION;

		$besluit = $records->find(uuid: 'dec-1');

		self::assertNotNull(actual: $besluit);
		self::assertSame(expected: 'Vergunning verleend.', actual: $besluit['description']);
		self::assertSame(expected: 'https://ztc.example/besluittypen/7', actual: $besluit['decisionType']);
		self::assertSame(expected: 'case-1', actual: $besluit['case']);
		self::assertSame(expected: 'Getoetst aan het bestemmingsplan.', actual: $besluit['explanation']);
	}//end testABesluitDecidiqHoldsIsFoundInTheBrcNames()

	/**
	 * A UUID decidiq does not hold, or holds as another kind of decision, is not a besluit there.
	 *
	 * @return void
	 */
	public function testAnUnknownUuidOrAnotherDecisionIsNotFound(): void {
		$records = $this->records();
		$this->objects->rows['raad-1'] = array_merge(self::DECISION, ['id' => 'raad-1', 'decisionType' => 'council-resolution']);

		self::assertNull(actual: $records->find(uuid: 'local-1'));
		self::assertNull(actual: $records->find(uuid: 'raad-1'));
	}//end testAnUnknownUuidOrAnotherDecisionIsNotFound()

	/**
	 * Without decidiq nothing is looked up there.
	 *
	 * @return void
	 */
	public function testWithoutDecidiqNothingIsLookedUp(): void {
		$records = $this->records(schemaId: '');
		$this->objects->rows['dec-1'] = self::DECISION;

		self::assertFalse(condition: $records->readsBeside(mappingConfig: ['sourceSchema' => '50']));
		self::assertNull(actual: $records->find(uuid: 'dec-1'));
		self::assertSame(expected: 0, actual: $this->objects->finds);
	}//end testWithoutDecidiqNothingIsLookedUp()

	/**
	 * A besluit decidiq holds is reached through decidiq's register and schema; any other UUID keeps the local mapping.
	 *
	 * @return void
	 */
	public function testTheMappingForABesluitDecidiqHoldsIsDecidiqs(): void {
		$records = $this->records();
		$this->objects->rows['dec-1'] = self::DECISION;
		$local = ['sourceRegister' => '5', 'sourceSchema' => '50', 'propertyMapping' => ['x' => 'y']];

		self::assertSame(
			expected: ['sourceRegister' => 'decidiq', 'sourceSchema' => '77', 'propertyMapping' => ['x' => 'y']],
			actual: $records->mappingFor(uuid: 'dec-1', mappingConfig: $local)
		);
		self::assertSame(expected: $local, actual: $records->mappingFor(uuid: 'local-1', mappingConfig: $local));
	}//end testTheMappingForABesluitDecidiqHoldsIsDecidiqs()

	/**
	 * Decidiq is read beside a local mapping, never beside a mapping onto its own schema or without decidiq.
	 *
	 * @return void
	 */
	public function testDecidiqIsReadBesideALocalMappingOnly(): void {
		self::assertTrue(condition: $this->records()->readsBeside(mappingConfig: ['sourceSchema' => '50']));
		self::assertFalse(condition: $this->records()->readsBeside(mappingConfig: ['sourceSchema' => '77']));
		self::assertFalse(condition: $this->records(schemaId: '')->readsBeside(mappingConfig: ['sourceSchema' => '50']));

		$this->objects->rows['dec-1'] = self::DECISION;
		$own = ['sourceRegister' => 'decidiq', 'sourceSchema' => '77'];
		self::assertSame(expected: $own, actual: $this->records()->mappingFor(uuid: 'dec-1', mappingConfig: $own));
	}//end testDecidiqIsReadBesideALocalMappingOnly()

	/**
	 * A correction is written over the decision, keeping decidiq's own fields.
	 *
	 * @return void
	 */
	public function testACorrectionKeepsTheDecisionsOwnFields(): void {
		$records = $this->records();
		$this->objects->rows['dec-1'] = self::DECISION;

		$besluit = $records->save(
			uuid: 'dec-1',
			besluit: ['title' => 'Gewijzigd', 'description' => 'Nieuwe tekst.', 'decisionDate' => '2026-11-22', 'case' => 'case-1', 'id' => 'dec-1']
		);

		$stored = $this->objects->rows['dec-1'];
		self::assertSame(expected: 'Nieuwe tekst.', actual: $stored['text']);
		self::assertSame(expected: '2026-11-22T00:00:00+01:00', actual: $stored['decisionDate']);
		self::assertSame(expected: 'zgw-besluit', actual: $stored['decisionType'], message: 'the decision stays a ZGW besluit');
		self::assertSame(expected: 'decided', actual: $stored['lifecycle']);
		self::assertSame(expected: 'brc:dec-1', actual: $stored['externalReference']);
		self::assertSame(expected: 'https://ztc.example/besluittypen/7', actual: $stored['besluittype'], message: 'an omitted field stays');
		self::assertSame(expected: ['register' => 'decidiq', 'schema' => '77', 'uuid' => 'dec-1'], actual: $this->objects->savedTo);
		self::assertSame(expected: 'Gewijzigd', actual: $besluit['title']);
	}//end testACorrectionKeepsTheDecisionsOwnFields()

	/**
	 * A correction of a besluit decidiq does not hold is refused.
	 *
	 * @return void
	 */
	public function testACorrectionOfAnUnknownBesluitIsRefused(): void {
		$records = $this->records();

		$this->expectException(exception: RuntimeException::class);
		$records->save(uuid: 'local-1', besluit: ['title' => 'x']);
	}//end testACorrectionOfAnUnknownBesluitIsRefused()

	/**
	 * Filters are renamed to decidiq's fields and narrowed to ZGW besluiten.
	 *
	 * @return void
	 */
	public function testAPageAsksDecidiqForBesluitenUnderItsOwnNames(): void {
		$records = $this->records();
		$this->objects->rows['dec-1'] = self::DECISION;

		$filters = ['case' => 'case-1', 'decisionType' => 'https://ztc.example/besluittypen/7', 'title' => 'x'];
		$page    = $records->page(filters: $filters, offset: 0, limit: 20);

		$asked = $this->objects->searches[0];
		self::assertSame(expected: 'case-1', actual: $asked['subjectId']);
		self::assertSame(expected: 'https://ztc.example/besluittypen/7', actual: $asked['besluittype']);
		self::assertSame(expected: 'zgw-besluit', actual: $asked['decisionType']);
		self::assertSame(expected: 'x', actual: $asked['title']);
		self::assertSame(expected: 'Vergunning verleend.', actual: $page['results'][0]['description']);
	}//end testAPageAsksDecidiqForBesluitenUnderItsOwnNames()

	/**
	 * Every decision of a page is listed, in order.
	 *
	 * @return void
	 */
	public function testAPageListsEveryDecisionItHolds(): void {
		$records = $this->records();
		$this->objects->rows['dec-1'] = self::DECISION;
		$this->objects->rows['dec-2'] = array_merge(self::DECISION, ['id' => 'dec-2']);

		$page = $records->page(filters: [], offset: 0, limit: 20);

		self::assertCount(expectedCount: 2, haystack: $page['results']);
		self::assertSame(expected: 'dec-2', actual: $page['results'][1]['id']);
	}//end testAPageListsEveryDecisionItHolds()

	/**
	 * Both stores fill one window, decidiq first, and the totals add up.
	 *
	 * @return void
	 */
	public function testAWindowListsDecidiqFirstThenTheLocalSchema(): void {
		$records = $this->records();
		$this->objects->rows['dec-1'] = self::DECISION;
		$asked = [];

		$page = $records->pageOverBothStores(
			filters: [],
			offset: 0,
			limit: 3,
			localSearch: static function (array $params) use (&$asked): array {
				$asked = $params;
				return ['results' => [['id' => 'local-1'], ['id' => 'local-2'], ['id' => 'local-3']], 'total' => 5];
			}
		);

		self::assertSame(expected: ['dec-1', 'local-1', 'local-2'], actual: array_column($page['results'], 'id'));
		self::assertSame(expected: 6, actual: $page['total']);
		self::assertSame(expected: 2, actual: $asked['_limit']);
		self::assertSame(expected: 0, actual: $asked['_offset']);
	}//end testAWindowListsDecidiqFirstThenTheLocalSchema()

	/**
	 * A window past decidiq's rows reads the local schema from the right offset.
	 *
	 * @return void
	 */
	public function testAWindowPastDecidiqsRowsStartsInTheLocalSchema(): void {
		$records = $this->records();
		$this->objects->rows['dec-1'] = self::DECISION;
		$asked = [];

		$page = $records->pageOverBothStores(
			filters: [],
			offset: 20,
			limit: 20,
			localSearch: static function (array $params) use (&$asked): array {
				$asked = $params;
				return ['results' => [['id' => 'local-20']], 'total' => 21];
			}
		);

		self::assertSame(expected: ['local-20'], actual: array_column($page['results'], 'id'));
		self::assertSame(expected: 19, actual: $asked['_offset']);
		self::assertSame(expected: 22, actual: $page['total']);
	}//end testAWindowPastDecidiqsRowsStartsInTheLocalSchema()

	/**
	 * A migrated besluit is listed once, from decidiq.
	 *
	 * @return void
	 */
	public function testAMigratedBesluitIsLeftOutOfTheLocalHalf(): void {
		$records = $this->records();
		$this->objects->rows['dec-2'] = array_merge(self::DECISION, ['id' => 'dec-2', 'externalReference' => 'dossiq:local-9']);
		$asked = [];

		$records->pageOverBothStores(
			filters: ['@self' => ['owner' => 'x']],
			offset: 0,
			limit: 20,
			localSearch: static function (array $params) use (&$asked): array {
				$asked = $params;
				return ['results' => [], 'total' => 0];
			}
		);

		self::assertSame(expected: ['notIn' => ['local-9']], actual: $asked['@self']['uuid']);
		self::assertSame(expected: 'x', actual: $asked['@self']['owner'], message: 'other metadata filters stay');
	}//end testAMigratedBesluitIsLeftOutOfTheLocalHalf()

	/**
	 * With nothing migrated the local filters are left as they are.
	 *
	 * @return void
	 */
	public function testWithNothingMigratedTheLocalFiltersStay(): void {
		$records = $this->records();
		$this->objects->rows['dec-1'] = self::DECISION;
		$asked = [];

		$records->pageOverBothStores(
			filters: ['title' => 'x'],
			offset: 0,
			limit: 20,
			localSearch: static function (array $params) use (&$asked): array {
				$asked = $params;
				return ['results' => [], 'total' => 0];
			}
		);

		self::assertArrayNotHasKey(key: '@self', array: $asked);
		self::assertSame(expected: 'x', actual: $asked['title'], message: 'the local half keeps the BRC names');
	}//end testWithNothingMigratedTheLocalFiltersStay()
}//end class

/**
 * An in-memory stand-in for OpenRegister's object service over decidiq's decision schema.
 */
class FakeDecisionObjects {

	/**
	 * Stored decisions by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $rows = [];

	/**
	 * Search parameters asked, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $searches = [];

	/**
	 * Number of finds.
	 *
	 * @var integer
	 */
	public int $finds = 0;

	/**
	 * Where the last save went.
	 *
	 * @var array<string, string>
	 */
	public array $savedTo = [];

	/**
	 * @param string $id      The id.
	 * @param mixed  $options The find options.
	 *
	 * @return array<string, mixed>|null The decision.
	 */
	public function find(string $id, mixed $options = null): ?array {
		$this->finds++;
		return ($this->rows[$id] ?? null);
	}

	/**
	 * @param array<string, mixed> $object  The object.
	 * @param mixed                $options The save options.
	 *
	 * @return array<string, mixed> The stored object.
	 */
	public function saveObject(array $object, mixed $options = null): array {
		$this->savedTo = [
			'register' => (string)$options->target->register,
			'schema' => (string)$options->target->schema,
			'uuid' => (string)$options->uuid,
		];
		$this->rows[$object['id']] = $object;
		return $object;
	}

	/**
	 * @param array  $requestParams The parameters.
	 * @param mixed  $register      The register.
	 * @param mixed  $schema        The schema.
	 *
	 * @return array The query.
	 */
	public function buildSearchQuery(array $requestParams, mixed $register = null, mixed $schema = null): array {
		$this->searches[] = $requestParams;
		return $requestParams;
	}

	/**
	 * @param array $query The query.
	 *
	 * @return array{results: array, total: int} The matches.
	 */
	public function searchObjectsPaginated(array $query): array {
		$rows = array_values(
			array_filter(
				$this->rows,
				static function (array $row) use ($query): bool {
					$like = ($query['externalReference']['like'] ?? null);
					return $like === null || str_contains(haystack: (string)($row['externalReference'] ?? ''), needle: $like);
				}
			)
		);

		return ['results' => array_slice($rows, (int)$query['_offset'], (int)$query['_limit']), 'total' => count($rows)];
	}
}//end class
