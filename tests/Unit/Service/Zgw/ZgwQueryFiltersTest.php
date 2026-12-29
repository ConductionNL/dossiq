<?php

/**
 * ZGW query filters test.
 *
 * The translation built straight on the class rather than through
 * ZgwService (ZgwServiceQueryParamsTest covers that path).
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

use OCA\Dossiq\Service\Zgw\ZgwQueryFilters;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwQueryFilters::class)]
class ZgwQueryFiltersTest extends TestCase {

	/**
	 * Every reserved parameter is dropped, even when the mapping names it.
	 *
	 * @return void
	 */
	public function testReservedParametersAreNeverFilters(): void {
		$reserved = ['page', 'pageSize', '_route', 'zgwApi', 'resource', 'uuid'];
		$mapping  = ['queryParameterMapping' => array_fill_keys($reserved, ['field' => 'leaked'])];

		$this->assertSame(
			expected: [],
			actual: (new ZgwQueryFilters())->fromQuery(params: array_fill_keys($reserved, 'x'), mappingConfig: $mapping)
		);
	}//end testReservedParametersAreNeverFilters()

	/**
	 * A mapped parameter takes its field and operator; the UUID is cut from a URL only where asked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md#scenario-translate-zgw-query-parameter-names-to-schema-property-names
	 */
	public function testAMappedParameterTakesItsFieldOperatorAndUuid(): void {
		$mapping = [
			'queryParameterMapping' => [
				'zaak' => ['field' => 'case', 'extractUuid' => true],
				'zaak__in' => ['field' => 'case', 'operator' => 'in'],
				'status' => ['operator' => 'ne'],
				'url' => ['field' => 'link'],
			],
		];

		$this->assertSame(
			expected: ['case' => 'z-1', 'case.in' => 'z-1,z-2', 'status.ne' => 'open', 'link' => 'https://zgw.test/a/b/'],
			actual: (new ZgwQueryFilters())->fromQuery(
				params: [
					'zaak' => 'https://zgw.test/zaken/api/v1/zaken/z-1/',
					'zaak__in' => 'z-1,z-2',
					'status' => 'open',
					'url' => 'https://zgw.test/a/b/',
					'x' => 'y',
				],
				mappingConfig: $mapping
			)
		);
	}//end testAMappedParameterTakesItsFieldOperatorAndUuid()

	/**
	 * A nested route's zaakUuid scopes the list as `?zaak=` does, over a query that names another zaak.
	 *
	 * @return void
	 */
	public function testTheZaakInThePathScopesTheList(): void {
		$mapping = ['queryParameterMapping' => ['zaak' => ['field' => 'case', 'extractUuid' => true]]];

		$this->assertSame(
			expected: ['case' => 'z-1'],
			actual: (new ZgwQueryFilters())->fromQuery(
				params: ['zaakUuid' => 'z-1', 'zaak' => 'https://zgw.test/zaken/api/v1/zaken/z-2'],
				mappingConfig: $mapping
			)
		);
	}//end testTheZaakInThePathScopesTheList()

	/**
	 * A resource without a `zaak` query parameter is not filtered by a zaakUuid it does not know.
	 *
	 * @return void
	 */
	public function testAPathScopeNeedsTheMappedQueryParameter(): void {
		$this->assertSame(
			expected: [],
			actual: (new ZgwQueryFilters())->fromQuery(params: ['zaakUuid' => 'z-1'], mappingConfig: ['queryParameterMapping' => []])
		);
	}//end testAPathScopeNeedsTheMappedQueryParameter()
}//end class
