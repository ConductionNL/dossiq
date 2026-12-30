<?php

/**
 * Unit tests for CaseRelatedFacts::describe: the Related card read from the case and its type.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseRelatedFacts;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\TranslatedText;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The facts a case type declares, read from the store, and the edges of a fact row.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseRelatedFacts::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class CaseRelatedFactsDescribeTest extends TestCase {

	/**
	 * A store double: find answers objects by id (an array, an entity or anything), searches answer $peers.
	 *
	 * @param array<string, mixed>       $byId   Objects by id.
	 * @param list<array<string, mixed>> $peers  What a search answers.
	 *
	 * @return object
	 */
	private function store(array $byId, array $peers=[]): object {
		return new class($byId, $peers) {
			public array $queries = [];
			public array $finds = [];
			public function __construct(private array $byId, private array $peers) {
			}
			public function find(string $id, object $options): mixed {
				$this->finds[] = [$id, $options->register, $options->schema];
				return ($this->byId[$id] ?? null);
			}
			public function searchObjects(array $query): array {
				$this->queries[] = $query;
				return $this->peers;
			}
		};
	}//end store()

	/**
	 * The service over a store and config, reading language maps in Dutch.
	 *
	 * @param ?object               $store  The object service.
	 * @param array<string, string> $config Config values.
	 *
	 * @return CaseRelatedFacts
	 */
	private function facts(?object $store, array $config=['register' => '4', 'case_schema' => '8', 'case_type_schema' => '9']): CaseRelatedFacts {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key) => ($config[$key] ?? ''));
		$text = $this->createMock(TranslatedText::class);
		$text->method('forReader')->willReturnCallback(static fn (mixed $v): string => (is_array($v) ? (string)($v['nl'] ?? '') : (string)$v));

		return new CaseRelatedFacts($settings, $text);
	}//end facts()

	/**
	 * The declared facts become rows: the case is read as an entity, the type as an array, peers by case type.
	 *
	 * @return void
	 */
	public function testTheDeclaredFactsBecomeRows(): void {
		$year = date('Y');
		$case = new class($year) {
			public function __construct(private string $year) {
			}
			public function jsonSerialize(): array {
				return ['id' => 'kl-1', 'caseType' => 'ct-1', 'startDate' => $this->year . '-03-01', 'properties' => ['afdeling' => 'Vergunningen', 'gaatOver' => 'Melding 7']];
			}
		};
		$type = ['relatedFacts' => [
			'not a fact',
			['field' => 'gaatOver', 'note' => ['nl' => 'onderwerp']],
			['field' => 'leeg'],
			['countSameField' => 'afdeling', 'text' => ['one' => ['nl' => '1 eerdere klacht'], 'other' => ['nl' => '{count} eerdere klachten']]],
		]];
		$peers = [
			['id' => 'kl-2', 'afdeling' => 'Vergunningen', '@self' => ['created' => $year . '-01-02T10:00:00']],
			['id' => 'kl-3', 'afdeling' => 'Vergunningen', 'startDate' => 'onbekend'],
		];
		$store = $this->store(['kl-1' => $case, 'ct-1' => $type], $peers);

		$rows = $this->facts($store)->describe('kl-1');

		self::assertSame([['title' => 'Melding 7', 'meta' => 'onderwerp'], ['title' => '1 eerdere klacht', 'meta' => '']], $rows);
		self::assertSame([['kl-1', '4', '8'], ['ct-1', '4', '9']], $store->finds);
		self::assertSame([['caseType' => 'ct-1', '_limit' => 1000, '@self' => ['register' => 4, 'schema' => 8]]], $store->queries);
	}//end testTheDeclaredFactsBecomeRows()

	/**
	 * No store, no register, no case, no type, no declared facts or facts not a list: no rows.
	 *
	 * @return void
	 */
	public function testNothingToDescribe(): void {
		$case = ['id' => 'c', 'caseType' => 't'];
		self::assertSame([], $this->facts(null)->describe('c'), 'no store');
		self::assertSame([], $this->facts($this->store(['c' => $case]), ['case_schema' => '8'])->describe('c'), 'no register');
		self::assertSame([], $this->facts($this->store(['t' => ['relatedFacts' => [['field' => 'x']]]]))->describe('c'), 'no case');
		self::assertSame([], $this->facts($this->store(['c' => ['id' => 'c'], 't' => ['relatedFacts' => [['field' => 'id']]]]))->describe('c'), 'case without type');
		self::assertSame([], $this->facts($this->store(['c' => $case, 't' => ['relatedFacts' => 'x']]))->describe('c'), 'facts not a list');
		self::assertSame([], $this->facts($this->store(['c' => $case, 't' => 'not an object']))->describe('c'), 'type unreadable');
		self::assertSame([], $this->facts($this->store(['c' => $case]), ['register' => '4', 'case_schema' => '8'])->describe('c'), 'no type schema');
	}//end testNothingToDescribe()

	/**
	 * Peers are not searched without a case schema; a count of zero, an empty text or text forms not a map give no row.
	 *
	 * @return void
	 */
	public function testACountRowNeedsACountAndAText(): void {
		$facts = $this->facts($this->store([]));
		$case = ['id' => 'c', 'afdeling' => 'A', 'startDate' => date('Y') . '-01-01'];
		$peer = ['id' => 'p', 'afdeling' => 'A', 'startDate' => date('Y') . '-02-01'];

		self::assertNull($facts->factRow(['countSameField' => 'afdeling', 'text' => ['other' => ['nl' => '{count}']]], $case, static fn (): array => []), 'zero');
		self::assertNull($facts->factRow(['countSameField' => 'afdeling', 'text' => 'x'], $case, static fn (): array => [$peer]), 'forms not a map');
		self::assertNull($facts->factRow(['countSameField' => 'afdeling', 'text' => ['one' => ['nl' => '']]], $case, static fn (): array => [$peer]), 'no other form');
		self::assertSame(['title' => '1 andere', 'meta' => ''], $facts->factRow(['countSameField' => 'afdeling', 'text' => ['other' => ['nl' => '{count} andere']]], $case, static fn (): array => [$peer]));
		self::assertNull($facts->factRow(['unknown' => 'x'], $case, static fn (): array => []), 'neither field nor count');
		self::assertSame(0, CaseRelatedFacts::countSame(['id' => 'c'], 'afdeling', [$peer], (int)date('Y')), 'no own value');
	}//end testACountRowNeedsACountAndAText()

	/**
	 * A value is read from a property list, a property map or the case itself; only strings and ints count.
	 *
	 * @return void
	 */
	public function testAValueIsReadFromPropertiesOrTheCase(): void {
		self::assertSame('7', CaseRelatedFacts::valueOf(['properties' => [['name' => 'n', 'value' => 7]]], 'n'));
		self::assertSame('a', CaseRelatedFacts::valueOf(['properties' => ['n' => ' a ']], 'n'));
		self::assertSame('b', CaseRelatedFacts::valueOf(['properties' => [['name' => 'x', 'value' => 'y']], 'n' => 'b'], 'n'));
		self::assertSame('', CaseRelatedFacts::valueOf(['n' => ['nested']], 'n'));
		self::assertSame('', CaseRelatedFacts::valueOf([], 'n'));
	}//end testAValueIsReadFromPropertiesOrTheCase()
}//end class
