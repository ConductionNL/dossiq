<?php

/**
 * ZgwService query parameter translation, characterised.
 *
 * How the ZGW query parameters of a list request become OpenRegister filters:
 * the reserved routing and paging parameters are dropped, an unmapped
 * parameter is dropped, a mapped one takes its field (or keeps its own name)
 * with an `.operator` suffix when declared, and a URL value is cut to its
 * last path segment only where the mapping asks for the UUID.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ZgwService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\ZgwService::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwQueryFilters::class)]
class ZgwServiceQueryParamsTest extends TestCase {

	/**
	 * The query mapping of a zaken list.
	 *
	 * @return array<string, mixed>
	 */
	private static function mappingConfig(): array {
		return [
			'queryParameterMapping' => [
				'zaaktype' => ['field' => 'caseType', 'extractUuid' => true],
				'startdatum__gte' => ['field' => 'startDate', 'operator' => 'gte'],
				'identificatie' => [],
				'bronorganisatie' => ['field' => 'sourceOrganisation', 'extractUuid' => false],
				'page' => ['field' => 'leaked'],
				'7' => ['operator' => 'in'],
			],
		];
	}//end mappingConfig()

	/**
	 * The service without its container-reading constructor; the translation reads nothing else.
	 *
	 * @return ZgwService
	 */
	private static function service(): ZgwService {
		$service = (new \ReflectionClass(ZgwService::class))->newInstanceWithoutConstructor();
		\Closure::bind(
			static function () use ($service): void {
				$service->fieldMapping = new \OCA\Dossiq\Service\Zgw\ZgwFieldMapping(mappingService: null);
			},
			null,
			ZgwService::class
		)();

		return $service;
	}//end service()

	/**
	 * Every rule of the translation, in the order the parameters came.
	 *
	 * @return void
	 */
	public function testTheQueryBecomesOpenRegisterFilters(): void {
		$filters = self::service()->fieldMapping()->queryFilters(
			params: [
				'_route' => 'dossiq.zrc.index',
				'zgwApi' => 'zaken',
				'resource' => 'zaken',
				'uuid' => 'u-1',
				'page' => '2',
				'pageSize' => '50',
				'zaaktype' => 'https://zgw.test/catalogi/api/v1/zaaktypen/zt-9/',
				'startdatum__gte' => '2026-01-01',
				'identificatie' => 'ZAAK-1',
				'bronorganisatie' => 'https://zgw.test/organisaties/123',
				'onbekend' => 'x',
				7 => 'seven',
			],
			mappingConfig: self::mappingConfig()
		);

		$this->assertSame(
			expected: [
				'caseType' => 'zt-9',
				'startDate.gte' => '2026-01-01',
				'identificatie' => 'ZAAK-1',
				'sourceOrganisation' => 'https://zgw.test/organisaties/123',
				'7.in' => 'seven',
			],
			actual: $filters
		);
	}//end testTheQueryBecomesOpenRegisterFilters()

	/**
	 * A value that is no string is never cut, and no mapping gives no filters.
	 *
	 * @return void
	 */
	public function testOnlyAStringIsCutAndNoMappingFiltersNothing(): void {
		$this->assertSame(
			expected: ['caseType' => ['a/b', 'c/d']],
			actual: self::service()->fieldMapping()->queryFilters(params: ['zaaktype' => ['a/b', 'c/d']], mappingConfig: self::mappingConfig())
		);
		$this->assertSame(
			expected: [],
			actual: self::service()->fieldMapping()->queryFilters(params: ['zaaktype' => 'zt-1'], mappingConfig: [])
		);
	}//end testOnlyAStringIsCutAndNoMappingFiltersNothing()
}//end class
