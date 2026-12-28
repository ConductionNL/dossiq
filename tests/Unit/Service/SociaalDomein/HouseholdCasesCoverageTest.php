<?php

/**
 * HouseholdCases plan, case and domain edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\SociaalDomein
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\SociaalDomein;

use OCA\Dossiq\Service\SociaalDomein\CrossDomainExistence;
use OCA\Dossiq\Service\SociaalDomein\HouseholdCases;
use OCA\Dossiq\Service\SociaalDomein\SociaalDomeinStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Service\Support\TrustedRevealRead::class)]
#[CoversClass(\OCA\Dossiq\Service\SociaalDomein\HouseholdCases::class)]
class HouseholdCasesCoverageTest extends TestCase {

	/**
	 * The store.
	 *
	 * @var SociaalDomeinStore&MockObject
	 */
	private SociaalDomeinStore&MockObject $store;

	/**
	 * The service under test.
	 *
	 * @var HouseholdCases
	 */
	private HouseholdCases $cases;

	/**
	 * Builds the service over a mocked store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(originalClassName: SociaalDomeinStore::class);
		$this->cases = new HouseholdCases(store: $this->store, existence: $this->createMock(originalClassName: CrossDomainExistence::class));
	}//end setUp()

	/**
	 * The named plan's members give each BSN once; malformed and blank members are skipped.
	 *
	 * @return void
	 */
	public function testNamedPlanGivesEachBsnOnce(): void {
		$this->store->expects($this->once())->method('read')->with('gezinsplan', 'plan-1')->willReturn(
			['gezinsleden' => ['not a member', ['bsn' => '123456782'], ['bsn' => ' 123456782 '], ['bsn' => '']]]
		);

		$this->assertSame(expected: ['123456782'], actual: $this->cases->householdBsns(case: ['gezinsplanId' => 'plan-1']));
	}//end testNamedPlanGivesEachBsnOnce()

	/**
	 * A case with neither a plan nor an id has no household, and nothing is searched.
	 *
	 * @return void
	 */
	public function testCaseWithoutIdHasNoHousehold(): void {
		$this->store->expects($this->never())->method('rows');

		$this->assertSame(expected: [], actual: $this->cases->householdBsns(case: ['title' => 'x']));
	}//end testCaseWithoutIdHasNoHousehold()

	/**
	 * A case is read from the store.
	 *
	 * @return void
	 */
	public function testReadCaseReadsTheStore(): void {
		$this->store->expects($this->once())->method('read')->with('case', 'c-1')->willReturn(['id' => 'c-1']);

		$this->assertSame(expected: ['id' => 'c-1'], actual: $this->cases->readCase(caseId: 'c-1'));
	}//end testReadCaseReadsTheStore()

	/**
	 * A case without a case type has no domain, so no same-domain cases.
	 *
	 * @return void
	 */
	public function testNoCaseTypeNoSameDomainCases(): void {
		$this->store->expects($this->never())->method('read');
		$this->store->expects($this->never())->method('rows');

		$this->assertSame(
			expected: [],
			actual: $this->cases->sameDomain(case: ['id' => 'c-1'], bsns: ['123456782'], canRead: static fn (): bool => true)
		);
	}//end testNoCaseTypeNoSameDomainCases()

	/**
	 * A person found by BSN without an id brings in no cases, and no case search is made for them.
	 *
	 * @return void
	 */
	public function testAPersonWithoutAnIdBringsNoCases(): void {
		$this->store->method('read')->with('caseType', 'ct-1')->willReturn(['category' => 'jeugd']);
		$searched = [];
		$this->store->method('rows')->willReturnCallback(
			static function (string $schema, array $filters) use (&$searched): array {
				$searched[] = $schema;
				return $schema === 'brpPerson' ? [['citizenServiceNumber' => '123456782']] : [['id' => 'c-2', 'caseType' => 'ct-1']];
			}
		);

		$this->assertSame(
			expected: [],
			actual: $this->cases->sameDomain(case: ['id' => 'c-1', 'caseType' => 'ct-1'], bsns: ['123456782'], canRead: static fn (): bool => true)
		);
		$this->assertSame(expected: ['brpPerson'], actual: $searched);
	}//end testAPersonWithoutAnIdBringsNoCases()
}//end class
