<?php

/**
 * Edge-case unit tests for DecidiqBesluitRecords.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use JsonSerializable;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Entities, junk rows, a missing OpenRegister and a malformed `@self` filter.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DecidiqDecisionStore::class)]
final class DecidiqBesluitRecordsCoverageTest extends TestCase {

	/**
	 * The records over the given object service.
	 *
	 * @param object|null $objects The object service, null when OpenRegister is absent.
	 *
	 * @return DecidiqBesluitRecords
	 */
	private function records(?object $objects): DecidiqBesluitRecords {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('decidiqDecisionSchemaId')->willReturn('77');
		$settings->method('getObjectService')->willReturn($objects);

		$dates = $this->createMock(originalClassName: CaseDateNormaliser::class);
		$store = new DecidiqDecisionStore(
			settings: $settings,
			delegation: $this->createMock(originalClassName: ContractDecisionDelegationService::class),
			dates: $dates,
			userSession: $this->createMock(originalClassName: IUserSession::class)
		);

		return new DecidiqBesluitRecords(settings: $settings, dates: $dates, store: $store);
	}//end records()

	/**
	 * An entity row, serialisable to JSON.
	 *
	 * @param array<string, mixed> $data The row's data.
	 *
	 * @return JsonSerializable
	 */
	private static function entity(array $data): JsonSerializable {
		return new class ($data) implements JsonSerializable {

			/**
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private readonly array $data) {
			}

			/**
			 * @return array<string, mixed> The data.
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * An object service answering fixed finds and search rows.
	 *
	 * @param mixed             $found The find answer.
	 * @param array<int, mixed> $rows  The search rows.
	 *
	 * @return object
	 */
	private static function objects(mixed $found, array $rows = []): object {
		return new class ($found, $rows) {

			/**
			 * @param mixed             $found The find answer.
			 * @param array<int, mixed> $rows  The search rows.
			 */
			public function __construct(private readonly mixed $found, private readonly array $rows) {
			}

			/**
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return mixed The find answer.
			 */
			public function find(string $id, mixed $options = null): mixed {
				return $this->found;
			}

			/**
			 * @param array $requestParams The parameters.
			 * @param mixed $register      The register.
			 * @param mixed $schema        The schema.
			 *
			 * @return array The query.
			 */
			public function buildSearchQuery(array $requestParams, mixed $register = null, mixed $schema = null): array {
				return $requestParams;
			}

			/**
			 * @param array $query The query.
			 *
			 * @return array{results: array, total: int} The rows.
			 */
			public function searchObjectsPaginated(array $query): array {
				return ['results' => $this->rows, 'total' => count($this->rows)];
			}
		};
	}//end objects()

	/**
	 * An entity decidiq answers is read through its JSON form.
	 *
	 * @return void
	 */
	public function testAnEntityIsReadThroughItsJsonForm(): void {
		$records = $this->records(
			objects: self::objects(
				found: self::entity(data: ['id' => 'dec-1', 'decisionType' => 'zgw-besluit', 'text' => 'Verleend.'])
			)
		);

		$besluit = $records->find(uuid: 'dec-1');

		self::assertNotNull(actual: $besluit);
		self::assertSame(expected: 'dec-1', actual: $besluit['id']);
		self::assertSame(expected: 'Verleend.', actual: $besluit['description']);
	}//end testAnEntityIsReadThroughItsJsonForm()

	/**
	 * A row that is neither an array nor an entity reads as empty: not a besluit, no source.
	 *
	 * @return void
	 */
	public function testARowThatIsNeitherArrayNorEntityReadsAsEmpty(): void {
		$records = $this->records(
			objects: self::objects(
				found: 'not-an-object',
				rows: ['junk', self::entity(data: ['externalReference' => 'dossiq:local-9'])]
			)
		);

		self::assertNull(actual: $records->find(uuid: 'dec-1'));
		self::assertSame(expected: ['local-9'], actual: $records->migratedSources());
	}//end testARowThatIsNeitherArrayNorEntityReadsAsEmpty()

	/**
	 * Without OpenRegister a read that must reach decidiq says so.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterAReadThrows(): void {
		$records = $this->records(objects: null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');

		$records->find(uuid: 'dec-1');
	}//end testWithoutOpenRegisterAReadThrows()

	/**
	 * A malformed `@self` filter is replaced by the migrated-UUID exclusion.
	 *
	 * @return void
	 */
	public function testAMalformedSelfFilterIsReplacedByTheExclusion(): void {
		$records = $this->records(
			objects: self::objects(found: null, rows: [['externalReference' => 'dossiq:local-1']])
		);

		$asked = [];
		$records->pageOverBothStores(
			filters: ['@self' => 'garbage'],
			offset: 0,
			limit: 10,
			localSearch: static function (array $params) use (&$asked): array {
				$asked = $params;
				return ['results' => [], 'total' => 0];
			}
		);

		self::assertSame(expected: ['uuid' => ['notIn' => ['local-1']]], actual: $asked['@self']);
	}//end testAMalformedSelfFilterIsReplacedByTheExclusion()
}//end class
