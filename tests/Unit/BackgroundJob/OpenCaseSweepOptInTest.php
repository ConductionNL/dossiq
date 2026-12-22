<?php

/**
 * The auto-close sweep reads the opted-in case types first and never scans cases when none opts in.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\OpenCaseSweep;
use PHPUnit\Framework\TestCase;

/**
 * Opt-in first: one read of the case types, and a case query only for the types that opted in.
 */
class OpenCaseSweepOptInTest extends TestCase {

	/**
	 * A sweep over a scripted object service.
	 *
	 * @param OptInObjectService $objects The object service.
	 *
	 * @return OpenCaseSweep The sweep.
	 */
	private function sweep(OptInObjectService $objects): OpenCaseSweep {
		$sweep = new OpenCaseSweep();
		$sweep->objectService = $objects;
		$sweep->register = 'zaken';
		$sweep->schema = 'zaak';

		return $sweep;
	}//end sweep()

	/**
	 * No case type opted in: the case types are read once, and no case is queried.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testWithoutAnOptedInCaseTypeNoCaseIsQueried(): void {
		$objects = new OptInObjectService(rows: ['zaaktype' => [['id' => 'ct-1'], ['id' => 'ct-2', 'autoCloseOnSilence' => false]]]);
		$sweep = $this->sweep(objects: $objects);

		$types = $sweep->autoCloseCaseTypes(caseTypeSchema: 'zaaktype', limit: 500);

		$this->assertSame(expected: [], actual: $types);
		$this->assertSame(expected: [], actual: $sweep->openCasesOfTypes(caseTypes: $types, limit: 500));
		$this->assertSame(expected: [['zaaktype', ['_limit' => 500]]], actual: $objects->calls);
	}//end testWithoutAnOptedInCaseTypeNoCaseIsQueried()

	/**
	 * Only the cases of the opted-in case types are queried, bounded by the limit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testOnlyTheOptedInCaseTypesAreSwept(): void {
		$caseTypes = [['id' => 'ct-1', 'autoCloseOnSilence' => true], ['id' => 'ct-2'], ['@self' => ['id' => 'ct-3'], 'autoCloseOnSilence' => true]];
		$objects = new OptInObjectService(rows: ['zaaktype' => $caseTypes, 'zaak' => [['id' => 'case-1']]]);
		$sweep = $this->sweep(objects: $objects);

		$cases = $sweep->openCasesOfTypes(caseTypes: $sweep->autoCloseCaseTypes(caseTypeSchema: 'zaaktype', limit: 500), limit: 50);

		$this->assertSame(expected: [['id' => 'case-1']], actual: $cases);
		$filters = ['isFinalStatus' => 0, 'isDraft' => 0, 'caseType' => ['ct-1', 'ct-3'], '_limit' => 50];
		$this->assertSame(expected: ['zaak', $filters], actual: $objects->calls[1]);
	}//end testOnlyTheOptedInCaseTypesAreSwept()

	/**
	 * Without a configured case type schema nothing opts in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testWithoutACaseTypeSchemaNothingOptsIn(): void {
		$objects = new OptInObjectService(rows: []);
		$sweep = $this->sweep(objects: $objects);

		$this->assertSame(expected: [], actual: $sweep->autoCloseCaseTypes(caseTypeSchema: '', limit: 500));
		$this->assertSame(expected: [], actual: $objects->calls);
	}//end testWithoutACaseTypeSchemaNothingOptsIn()
}//end class

/**
 * An object service that answers searches per schema and records them.
 */
class OptInObjectService {

	/**
	 * The searches made: schema and filters.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	public array $calls = [];

	/**
	 * Script the rows per schema.
	 *
	 * @param array<string, list<array<string, mixed>>> $rows The rows per schema.
	 */
	public function __construct(private readonly array $rows) {
	}//end __construct()

	/**
	 * Search by slugs.
	 *
	 * @param string               $register The register.
	 * @param string               $schema   The schema.
	 * @param array<string, mixed> $filters  The filters.
	 *
	 * @return list<array<string, mixed>> The rows.
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
		unset($register);
		$this->calls[] = [$schema, $filters];

		return ($this->rows[$schema] ?? []);
	}//end searchObjectsBySlug()
}//end class
