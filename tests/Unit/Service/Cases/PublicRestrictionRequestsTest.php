<?php

/**
 * The public-restriction requests a decision asks for.
 *
 * Pins the null answers (a decision without a case, a case without a case
 * type, a case type that declares no restriction), and one request per
 * distinct BAG address carrying the decision's date and reference.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Cases
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Cases;

use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;
use OCA\Dossiq\Service\Cases\PublicRestrictionRequests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Cases\PublicRestrictionRequests::class)]
class PublicRestrictionRequestsTest extends TestCase {

	/**
	 * The requests for a decision, over a case and its case type.
	 *
	 * @param array<string, mixed>             $decision  The decision.
	 * @param array<string, mixed>|null        $case      The case the reader answers.
	 * @param array<string, mixed>|null        $caseType  The case type the reader answers.
	 * @param array<int, array<string, mixed>> $locations The case's locations.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function requests(array $decision, ?array $case, ?array $caseType, array $locations = []): ?array {
		$cases = $this->createMock(CaseObjectReaderInterface::class);
		$cases->method('fetchCaseById')->willReturn(value: $case);
		$cases->method('loadCaseType')->willReturn(value: $caseType);
		$registry = $this->createMock(ConfiguredRegistryServiceInterface::class);
		$registry->method('list')->willReturn(value: $locations);

		return (new PublicRestrictionRequests(cases: $cases, registry: $registry))->forDecision(decision: $decision);
	}//end requests()

	/**
	 * A decision without a case, a case without a case type and a case type without a restriction ask for nothing.
	 *
	 * @return void
	 */
	public function testNoDeclaredRestrictionAsksForNothing(): void {
		$declared = ['publicRestrictionType' => 'wkpb-last'];

		$this->assertNull(actual: $this->requests(decision: ['case' => '  '], case: ['caseType' => 'ct-1'], caseType: $declared));
		$this->assertNull(actual: $this->requests(decision: ['case' => 'case-1'], case: null, caseType: $declared));
		$this->assertNull(
			actual: $this->requests(decision: ['case' => 'case-1'], case: ['caseType' => 'ct-1'], caseType: ['title' => 'Omgevingsvergunning'])
		);
	}//end testNoDeclaredRestrictionAsksForNothing()

	/**
	 * A declared restriction asks once per distinct BAG address, with the decision's date and id; no address asks for none.
	 *
	 * @return void
	 */
	public function testOneRequestPerDistinctAddress(): void {
		$decision = ['case' => 'case-1', 'id' => 'dec-7', 'decisionDate' => '2026-12-01'];
		$case     = ['caseType' => 'ct-1'];
		$caseType = ['publicRestrictionType' => ' wkpb-last '];
		$restriction = ['restrictionType' => 'wkpb-last', 'decisionDate' => '2026-12-01', 'decisionReference' => 'dec-7'];

		$this->assertSame(
			expected: [
				['propertyReference' => '0363200000123456', 'restriction' => $restriction],
				['propertyReference' => '0363200000654321', 'restriction' => $restriction],
			],
			actual: $this->requests(
				decision: $decision,
				case: $case,
				caseType: $caseType,
				locations: [
					['addressDesignationId' => '0363200000123456'],
					['addressDesignationId' => ' 0363200000123456 '],
					['addressDesignationId' => ''],
					['name' => 'Perceel zonder adres'],
					['addressDesignationId' => '0363200000654321'],
				]
			)
		);
		$this->assertSame(expected: [], actual: $this->requests(decision: $decision, case: $case, caseType: $caseType));
	}//end testOneRequestPerDistinctAddress()
}//end class
