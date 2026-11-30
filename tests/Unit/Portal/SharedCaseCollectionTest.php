<?php

/**
 * SharedCaseCollection Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\PortalContributionProvider;
use OCA\Dossiq\Portal\SharedCaseCollection;
use PHPUnit\Framework\TestCase;

/**
 * "Gedeelde zaken" reads cases through co-applicant role rows only, has a page
 * of its own, and leaves "Mijn zaken" on its own portalSubject scope.
 *
 * @covers \OCA\Dossiq\Portal\SharedCaseCollection
 * @covers \OCA\Dossiq\Portal\CitizenManifest
 * @covers \OCA\Dossiq\Portal\PortalPages
 * @covers \OCA\Dossiq\Portal\PortalContributionProvider
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
 */
class SharedCaseCollectionTest extends TestCase {

	/**
	 * The row with this id.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 * @param string                           $id   The id.
	 *
	 * @return array<string, mixed>|null The row.
	 */
	private function byId(array $rows, string $id): ?array {
		foreach ($rows as $row) {
			if (($row['id'] ?? null) === $id) {
				return $row;
			}
		}

		return null;
	}//end byId()

	/**
	 * The collection joins one hop over role rows of the co-applicant generic role only.
	 *
	 * @return void
	 */
	public function testItJoinsOverCoApplicantRoleRowsOnly(): void {
		$collection = (new SharedCaseCollection())->declaration();

		$this->assertSame('sharedCases', $collection['id']);
		$this->assertSame('case', $collection['schema']);
		$this->assertSame('Gedeelde zaken', $collection['label']);
		$this->assertArrayNotHasKey('scopeField', $collection);
		$this->assertSame(
			[
				'register' => 'dossiq',
				'schema' => 'role',
				'scopeField' => 'portalSubject',
				'targetField' => 'case',
				'when' => ['field' => 'genericRole', 'in' => ['co_initiator']],
			],
			$collection['via']
		);
	}//end testItJoinsOverCoApplicantRoleRowsOnly()

	/**
	 * It projects what "Mijn zaken" projects to a resident, and never kind `cases`:
	 * the resident's merged case list does not read role rows.
	 *
	 * @return void
	 */
	public function testItProjectsTheCitizenCaseFieldsAndStaysOutOfTheMergedCaseList(): void {
		$collection = (new SharedCaseCollection())->declaration();

		$this->assertSame(PortalContributionProvider::CITIZEN_CASE_FIELDS, $collection['fields']);
		$this->assertArrayNotHasKey('kind', $collection);
		$this->assertTrue($collection['listable']);
	}//end testItProjectsTheCitizenCaseFieldsAndStaysOutOfTheMergedCaseList()

	/**
	 * The citizen contribution declares it beside "Mijn zaken", which keeps its own scope,
	 * and gives it a page that lists and shows it.
	 *
	 * @return void
	 */
	public function testTheCitizenContributionDeclaresItWithAPage(): void {
		$contribution = (new PortalContributionProvider())->getContribution(['audience' => 'citizen']);

		$shared = $this->byId(rows: $contribution['collections'], id: SharedCaseCollection::ID);
		$own    = $this->byId(rows: $contribution['collections'], id: 'mijnZaken');
		$this->assertNotNull($shared);
		$this->assertSame('portalSubject', $own['scopeField']);
		$this->assertArrayNotHasKey('via', $own);

		$page = $this->byId(rows: $contribution['pages'], id: SharedCaseCollection::ID);
		$this->assertNotNull($page);
		$this->assertSame('Gedeelde zaken', $page['label']);
		$this->assertContains(['type' => 'collection', 'collection' => SharedCaseCollection::ID], $page['blocks']);
		$this->assertContains(['type' => 'detail', 'collection' => SharedCaseCollection::ID], $page['blocks']);
	}//end testTheCitizenContributionDeclaresItWithAPage()
}//end class
