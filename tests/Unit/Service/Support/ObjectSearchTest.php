<?php
/**
 * ObjectSearch Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\ObjectSearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class ObjectSearchTest extends TestCase {


	/**
	 * The search carries what it was built with.
	 *
	 * @return void
	 */
	public function testCarriesItsInputs(): void {
		$service = new stdClass();
		$search  = new ObjectSearch(objectService: $service, register: '5', schema: 'case', filters: ['a' => 1], scope: ['_rbac' => false]);

		self::assertSame($service, $search->objectService);
		self::assertSame('5', $search->register);
		self::assertSame('case', $search->schema);
		self::assertSame(['a' => 1], $search->filters);
		self::assertSame(['_rbac' => false], $search->scope);
	}//end testCarriesItsInputs()


	/**
	 * A numeric schema takes the id search, whatever the register is (dossiq#1361).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/or-object-search/spec.md#requirement-a-numeric-schema-id-takes-the-id-search-whatever-the-register-is-req-sst-002
	 */
	public function testTheSchemaDecidesThePath(): void {
		$service = new stdClass();

		self::assertTrue((new ObjectSearch(objectService: $service, register: 5, schema: '7', filters: [], scope: []))->bySchemaId());
		self::assertTrue((new ObjectSearch(objectService: $service, register: 'dossiq', schema: 7, filters: [], scope: []))->bySchemaId());
		self::assertTrue((new ObjectSearch(objectService: $service, register: 'dossiq', schema: '50', filters: [], scope: []))->bySchemaId());
		self::assertFalse((new ObjectSearch(objectService: $service, register: 5, schema: 'case', filters: [], scope: []))->bySchemaId());
		self::assertFalse((new ObjectSearch(objectService: $service, register: 'dossiq', schema: 'case', filters: [], scope: []))->bySchemaId());
	}//end testTheSchemaDecidesThePath()


	/**
	 * The register goes to the id search as an int when it is an id, as given when it is a slug.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/or-object-search/spec.md#requirement-a-numeric-schema-id-takes-the-id-search-whatever-the-register-is-req-sst-002
	 */
	public function testTheRegisterReference(): void {
		$service = new stdClass();

		self::assertSame(28, (new ObjectSearch(objectService: $service, register: '28', schema: 7, filters: [], scope: []))->registerReference());
		self::assertSame(28, (new ObjectSearch(objectService: $service, register: 28, schema: 7, filters: [], scope: []))->registerReference());
		self::assertSame('dossiq', (new ObjectSearch(objectService: $service, register: 'dossiq', schema: 7, filters: [], scope: []))->registerReference());
	}//end testTheRegisterReference()
}//end class
