<?php

/**
 * ZgwSearchScopes contract tests: the scope a ZGW mapping can be searched with.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwSearchScope;
use OCA\Dossiq\Service\Zgw\ZgwSearchScopes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * What counts as a scope OpenRegister's paginated search can actually use.
 *
 * The rule is not "looks like a reference" but "survives the `(int)` cast that
 * `ObjectService::buildSearchQuery()` applies". A slug and a uuid both name a
 * real register on the write side and both arrive at the mapper as `0`.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScopes::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScope::class)]
final class ZgwSearchScopesTest extends TestCase {
	/**
	 * A numeric id, as a string or an int, is the only searchable reference.
	 *
	 * @return void
	 */
	public function testNumericIdsAreSearchable(): void {
		$scope = (new ZgwSearchScopes())->ofMapping(
			mappingConfig: ['sourceRegister' => '12', 'sourceSchema' => 34]
		);

		$this->assertNotNull(actual: $scope);
		$this->assertSame(expected: 12, actual: $scope->register);
		$this->assertSame(expected: 34, actual: $scope->schema);
	}//end testNumericIdsAreSearchable()

	/**
	 * Every reference that `buildSearchQuery()` would turn into `0`.
	 *
	 * @return array<string, array{0: mixed, 1: mixed}> Register/schema pairs.
	 */
	public static function unsearchableReferences(): array {
		return [
			'register given as a slug' => ['dossiq', '34'],
			'schema given as a slug' => ['12', 'zaak'],
			'both given as slugs' => ['dossiq', 'zaak'],
			'schema uuid' => ['12', '6f1d2e40-0c1a-4f2e-9a3b-8d5c1e7f0a21'],
			'empty schema' => ['12', ''],
			'whitespace schema' => ['12', '   '],
			'missing schema' => ['12', null],
			'zero schema' => ['12', '0'],
			'negative register' => [-1, '34'],
			'schema id with a numeric prefix' => ['12', '34-zaak'],
		];
	}//end unsearchableReferences()

	/**
	 * A reference the search cannot resolve yields no scope at all.
	 *
	 * @param mixed $register The stored register reference.
	 * @param mixed $schema The stored schema reference.
	 *
	 * @return void
	 */
	#[DataProvider('unsearchableReferences')]
	public function testUnsearchableReferencesYieldNoScope(mixed $register, mixed $schema): void {
		$this->assertNull(
			actual: (new ZgwSearchScopes())->ofMapping(
				mappingConfig: ['sourceRegister' => $register, 'sourceSchema' => $schema]
			)
		);
	}//end testUnsearchableReferencesYieldNoScope()

	/**
	 * No mapping at all is not a searchable scope either.
	 *
	 * @return void
	 */
	public function testNullMappingIsNotSearchable(): void {
		$this->assertFalse(condition: (new ZgwSearchScopes())->isSearchable(mappingConfig: null));
		$this->assertFalse(condition: (new ZgwSearchScopes())->isSearchable(mappingConfig: []));
	}//end testNullMappingIsNotSearchable()

	/**
	 * Surrounding whitespace is trimmed off a numeric string, and such a mapping is searchable.
	 *
	 * @return void
	 */
	public function testAPaddedNumericStringIsTrimmedAndSearchable(): void {
		$mapping = ['sourceRegister' => ' 7 ', 'sourceSchema' => "\t8\n"];

		$scope = (new ZgwSearchScopes())->ofMapping(mappingConfig: $mapping);

		$this->assertNotNull(actual: $scope);
		$this->assertSame(expected: [7, 8], actual: [$scope->register, $scope->schema]);
		$this->assertTrue(condition: (new ZgwSearchScopes())->isSearchable(mappingConfig: $mapping));
	}//end testAPaddedNumericStringIsTrimmedAndSearchable()

	/**
	 * Zero in any spelling and non-string, non-int references are not ids.
	 *
	 * @return void
	 */
	public function testZeroAndOtherTypesAreNotIds(): void {
		foreach ([0, '00', 12.0, true, ['12']] as $reference) {
			$label = var_export(value: $reference, return: true);
			$this->assertNull(
				actual: (new ZgwSearchScopes())->ofMapping(mappingConfig: ['sourceRegister' => $reference, 'sourceSchema' => '34']),
				message: $label
			);
			$this->assertFalse(
				condition: (new ZgwSearchScopes())->isSearchable(mappingConfig: ['sourceRegister' => '12', 'sourceSchema' => $reference]),
				message: $label
			);
		}
	}//end testZeroAndOtherTypesAreNotIds()

	/**
	 * A scope built directly keeps its ids, and refuses an id no search can use.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAScopeBuiltDirectlyNeedsPositiveIds(): void {
		$scope = new ZgwSearchScope(register: 3, schema: 9);
		$this->assertSame(expected: [3, 9], actual: [$scope->register, $scope->schema]);

		foreach ([[0, 9], [3, 0], [-1, 9]] as [$register, $schema]) {
			try {
				new ZgwSearchScope(register: $register, schema: $schema);
				$this->fail(message: 'A scope with register ' . $register . ' and schema ' . $schema . ' was built.');
			} catch (\InvalidArgumentException $e) {
				$this->assertStringContainsString(needle: 'positive register and schema id', haystack: $e->getMessage());
			}
		}
	}//end testAScopeBuiltDirectlyNeedsPositiveIds()
}//end class
