<?php

/**
 * Document References Test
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

use OCA\Dossiq\Service\Zgw\DocumentReferences;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * An object service that answers each search from a table keyed by register, schema and parameters.
 */
final class SearchTableObjectService {
	/**
	 * Every search asked, in order.
	 *
	 * @var array<int, array{register: mixed, schema: mixed, params: array}>
	 */
	public array $searches = [];

	/**
	 * Every uuid deleted, in order.
	 *
	 * @var array<int, string>
	 */
	public array $deleted = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, array> $answers The result of each search, keyed by register|schema|json(params).
	 */
	public function __construct(private readonly array $answers = []) {
	}

	/**
	 * The query: the register, schema and parameters as given.
	 *
	 * @param array $requestParams The argument.
	 * @param mixed $register The argument.
	 * @param mixed $schema The argument.
	 *
	 * @return array
	 */
	public function buildSearchQuery(array $requestParams, mixed $register, mixed $schema): array {
		return ['register' => $register, 'schema' => $schema, 'params' => $requestParams];
	}

	/**
	 * Record the search and answer it from the table.
	 *
	 * @param array $query The argument.
	 *
	 * @return array
	 */
	public function searchObjectsPaginated(array $query): array {
		$this->searches[] = $query;
		$key = $query['register'] . '|' . $query['schema'] . '|' . json_encode($query['params']);
		return $this->answers[$key] ?? ['results' => [], 'total' => 0];
	}

	/**
	 * Record the deleted uuid.
	 *
	 * @param ObjectDeletion $deletion The argument.
	 *
	 * @return void
	 */
	public function deleteObject(ObjectDeletion $deletion): void {
		$this->deleted[] = $deletion->uuid;
	}
}//end class

#[UsesClass(\OCA\Dossiq\Controller\EioRelationLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RelationSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScope::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScopes::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleResults::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcHelperFactory::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
final class DocumentReferencesTest extends TestCase {
	private const DOC = '11111111-2222-3333-4444-555555555555';

	/**
	 * The references, logging nowhere.
	 *
	 * @return DocumentReferences
	 */
	private function references(): DocumentReferences {
		return new DocumentReferences(logger: new NullLogger(), objects: new MappedObjectCalls());
	}//end references()

	/**
	 * The search key the fake answers on.
	 *
	 * @param mixed $register The register.
	 * @param mixed $schema   The schema.
	 * @param array $params   The parameters.
	 *
	 * @return string
	 */
	private static function key(mixed $register, mixed $schema, array $params): string {
		return $register . '|' . $schema . '|' . json_encode($params);
	}//end key()

	/**
	 * The first schema with a relation answers, exact match before the full-text fallback.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheFirstSchemaWithARelationAnswersExactBeforeFullText(): void {
		$service = new SearchTableObjectService(answers: [
			self::key(register: '2', schema: '20', params: ['_search' => self::DOC, '_limit' => 1]) => ['results' => [['id' => 'zio-1']]],
			self::key(register: '3', schema: '30', params: ['document' => self::DOC, '_limit' => 1]) => ['results' => [['@self' => ['id' => 'bio-1']]]],
		]);
		$schemas = [
			['register' => '1', 'schema' => '10'],
			['register' => '2', 'schema' => '20'],
			['register' => '3', 'schema' => '30'],
		];

		$ids = $this->references()->relationIds(objectService: $service, schemas: $schemas, eioUuid: self::DOC);

		self::assertSame(expected: ['zio-1'], actual: $ids);
		self::assertSame(
			expected: [
				['1', ['document' => self::DOC, '_limit' => 1]],
				['1', ['_search' => self::DOC, '_limit' => 1]],
				['2', ['document' => self::DOC, '_limit' => 1]],
				['2', ['_search' => self::DOC, '_limit' => 1]],
			],
			actual: array_map(static fn (array $q): array => [$q['register'], $q['params']], $service->searches)
		);
	}//end testTheFirstSchemaWithARelationAnswersExactBeforeFullText()

	/**
	 * An exact match answers at once: no full-text fallback, no later schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAnExactMatchSkipsTheFullTextSearch(): void {
		$service = new SearchTableObjectService(answers: [
			self::key(register: '1', schema: '10', params: ['document' => self::DOC, '_limit' => 1]) => ['results' => [['@self' => ['id' => 'oio-1']]]],
			self::key(register: '1', schema: '10', params: ['_search' => self::DOC, '_limit' => 1]) => ['results' => [['id' => 'full-text-hit']]],
		]);
		$schemas = [
			['register' => '1', 'schema' => '10'],
			['register' => '2', 'schema' => '20'],
		];

		$ids = $this->references()->relationIds(objectService: $service, schemas: $schemas, eioUuid: self::DOC);

		self::assertSame(expected: ['oio-1'], actual: $ids);
		self::assertSame(
			expected: [['1', ['document' => self::DOC, '_limit' => 1]]],
			actual: array_map(static fn (array $q): array => [$q['register'], $q['params']], $service->searches)
		);
	}//end testAnExactMatchSkipsTheFullTextSearch()

	/**
	 * No relation anywhere answers [].
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testNoRelationAnswersNone(): void {
		$service = new SearchTableObjectService();

		$ids = $this->references()->relationIds(objectService: $service, schemas: [['register' => '1', 'schema' => '10']], eioUuid: self::DOC);

		self::assertSame(expected: [], actual: $ids);
	}//end testNoRelationAnswersNone()

	/**
	 * A relation check that could not run is refused as not verified, under drc-008a.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAnUncheckedDeleteIsRefusedAsNotVerified(): void {
		$refusal = $this->references()->relationCheckRefusal(uuid: self::DOC, cause: 'search down');

		self::assertFalse(condition: $refusal['valid']);
		self::assertGreaterThanOrEqual(expected: 400, actual: $refusal['status']);
		self::assertStringContainsString(needle: 'drc-008a', haystack: $refusal['detail']);
	}//end testAnUncheckedDeleteIsRefusedAsNotVerified()

	/**
	 * The gebruiksrechten of a document are deleted, each by its id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheUsageRightsOfADocumentAreDeleted(): void {
		$service = new SearchTableObjectService(answers: [
			self::key(register: 4, schema: 40, params: ['document' => '%' . self::DOC . '%', '_limit' => 100]) => [
				'results' => [['id' => 'gr-1'], ['@self' => ['id' => 'gr-2']], ['title' => 'no id']],
			],
		]);

		$searched = $this->references()->deleteUsageRightsOf(
			objectService: $service,
			grConfig: ['sourceRegister' => '4', 'sourceSchema' => 40],
			eioUuid: self::DOC
		);

		self::assertTrue(condition: $searched);
		self::assertSame(expected: ['gr-1', 'gr-2'], actual: $service->deleted);
	}//end testTheUsageRightsOfADocumentAreDeleted()

	/**
	 * A mapping with no searchable register or schema is neither searched nor counted.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAnUnsearchableMappingIsNotSearched(): void {
		$service = new SearchTableObjectService();
		$slugs = ['sourceRegister' => 'documenten', 'sourceSchema' => 'gebruiksrechten'];

		self::assertFalse(condition: $this->references()->deleteUsageRightsOf(objectService: $service, grConfig: $slugs, eioUuid: self::DOC));
		self::assertNull(actual: $this->references()->countUsageRightsOf(objectService: $service, grConfig: $slugs, eioUuid: self::DOC));
		self::assertSame(expected: [], actual: $service->searches);
		self::assertSame(expected: [], actual: $service->deleted);
	}//end testAnUnsearchableMappingIsNotSearched()

	/**
	 * The count is the total the search answers, else the rows it returns.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheCountIsTheSearchTotal(): void {
		$params = ['document' => self::DOC, '_limit' => 1];
		$withTotal = new SearchTableObjectService(
			answers: [self::key(register: 4, schema: 40, params: $params) => ['results' => [['id' => 'a']], 'total' => 3]]
		);
		$withoutTotal = new SearchTableObjectService(answers: [self::key(register: 4, schema: 40, params: $params) => ['results' => [['id' => 'a']]]]);
		$mapping = ['sourceRegister' => 4, 'sourceSchema' => 40];

		self::assertSame(expected: 3, actual: $this->references()->countUsageRightsOf(objectService: $withTotal, grConfig: $mapping, eioUuid: self::DOC));
		$rows = $this->references()->countUsageRightsOf(objectService: $withoutTotal, grConfig: $mapping, eioUuid: self::DOC);
		self::assertSame(expected: 1, actual: $rows);
	}//end testTheCountIsTheSearchTotal()
}//end class
