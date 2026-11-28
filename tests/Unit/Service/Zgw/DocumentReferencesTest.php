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
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\DocumentReferences;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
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

	public function buildSearchQuery(array $requestParams, mixed $register, mixed $schema): array {
		return ['register' => $register, 'schema' => $schema, 'params' => $requestParams];
	}

	public function searchObjectsPaginated(array $query): array {
		$this->searches[] = $query;
		$key = $query['register'] . '|' . $query['schema'] . '|' . json_encode($query['params']);
		return $this->answers[$key] ?? ['results' => [], 'total' => 0];
	}

	public function deleteObject(ObjectDeletion $deletion): void {
		$this->deleted[] = $deletion->uuid;
	}
}//end class

/**
 * @covers \OCA\Dossiq\Service\Zgw\DocumentReferences
 */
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
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testTheFirstSchemaWithARelationAnswersExactBeforeFullText(): void {
		$service = new SearchTableObjectService(answers: [
			self::key('2', '20', ['_search' => self::DOC, '_limit' => 1]) => ['results' => [['id' => 'zio-1']]],
			self::key('3', '30', ['document' => self::DOC, '_limit' => 1]) => ['results' => [['@self' => ['id' => 'bio-1']]]],
		]);
		$schemas = [
			['register' => '1', 'schema' => '10'],
			['register' => '2', 'schema' => '20'],
			['register' => '3', 'schema' => '30'],
		];

		$ids = $this->references()->relationIds(objectService: $service, schemas: $schemas, eioUuid: self::DOC);

		self::assertSame(['zio-1'], $ids);
		self::assertSame(
			[
				['1', ['document' => self::DOC, '_limit' => 1]],
				['1', ['_search' => self::DOC, '_limit' => 1]],
				['2', ['document' => self::DOC, '_limit' => 1]],
				['2', ['_search' => self::DOC, '_limit' => 1]],
			],
			array_map(static fn (array $q): array => [$q['register'], $q['params']], $service->searches)
		);
	}//end testTheFirstSchemaWithARelationAnswersExactBeforeFullText()

	/**
	 * No relation anywhere answers [].
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testNoRelationAnswersNone(): void {
		$service = new SearchTableObjectService();

		self::assertSame([], $this->references()->relationIds(objectService: $service, schemas: [['register' => '1', 'schema' => '10']], eioUuid: self::DOC));
	}//end testNoRelationAnswersNone()

	/**
	 * A relation check that could not run is refused as not verified, under drc-008a.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testAnUncheckedDeleteIsRefusedAsNotVerified(): void {
		$refusal = $this->references()->relationCheckRefusal(uuid: self::DOC, cause: 'search down');

		self::assertFalse($refusal['valid']);
		self::assertGreaterThanOrEqual(400, $refusal['status']);
		self::assertStringContainsString('drc-008a', $refusal['detail']);
	}//end testAnUncheckedDeleteIsRefusedAsNotVerified()

	/**
	 * The gebruiksrechten of a document are deleted, each by its id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testTheUsageRightsOfADocumentAreDeleted(): void {
		$service = new SearchTableObjectService(answers: [
			self::key(4, 40, ['document' => '%' . self::DOC . '%', '_limit' => 100]) => [
				'results' => [['id' => 'gr-1'], ['@self' => ['id' => 'gr-2']], ['title' => 'no id']],
			],
		]);

		$searched = $this->references()->deleteUsageRightsOf(
			objectService: $service,
			grConfig: ['sourceRegister' => '4', 'sourceSchema' => 40],
			eioUuid: self::DOC
		);

		self::assertTrue($searched);
		self::assertSame(['gr-1', 'gr-2'], $service->deleted);
	}//end testTheUsageRightsOfADocumentAreDeleted()

	/**
	 * A mapping with no searchable register or schema is neither searched nor counted.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testAnUnsearchableMappingIsNotSearched(): void {
		$service = new SearchTableObjectService();
		$slugs = ['sourceRegister' => 'documenten', 'sourceSchema' => 'gebruiksrechten'];

		self::assertFalse($this->references()->deleteUsageRightsOf(objectService: $service, grConfig: $slugs, eioUuid: self::DOC));
		self::assertNull($this->references()->countUsageRightsOf(objectService: $service, grConfig: $slugs, eioUuid: self::DOC));
		self::assertSame([], $service->searches);
		self::assertSame([], $service->deleted);
	}//end testAnUnsearchableMappingIsNotSearched()

	/**
	 * The count is the total the search answers, else the rows it returns.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testTheCountIsTheSearchTotal(): void {
		$params = ['document' => self::DOC, '_limit' => 1];
		$withTotal = new SearchTableObjectService(answers: [self::key(4, 40, $params) => ['results' => [['id' => 'a']], 'total' => 3]]);
		$withoutTotal = new SearchTableObjectService(answers: [self::key(4, 40, $params) => ['results' => [['id' => 'a']]]]);
		$mapping = ['sourceRegister' => 4, 'sourceSchema' => 40];

		self::assertSame(3, $this->references()->countUsageRightsOf(objectService: $withTotal, grConfig: $mapping, eioUuid: self::DOC));
		self::assertSame(1, $this->references()->countUsageRightsOf(objectService: $withoutTotal, grConfig: $mapping, eioUuid: self::DOC));
	}//end testTheCountIsTheSearchTotal()
}//end class
