<?php

/**
 * Tests for ComplaintCaseRows: complaint cases read as the rows the
 * complaint patterns count.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Complaint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Complaint;

use OCA\Dossiq\Service\Complaint\ComplaintCaseRows;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ComplaintCaseRows.
 *
 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
 */
class ComplaintCaseRowsTest extends TestCase {

	/**
	 * A case gives its start date, category and department properties, channel and deadline.
	 *
	 * @return void
	 */
	public function testACaseReadsAsAComplaint(): void {
		$rows = (new ComplaintCaseRows())->complaints(
			cases: [
				[
					'id' => 'c1',
					'startDate' => '2026-08-03',
					'intakeChannel' => 'balie',
					'deadline' => '2026-09-14',
					'assignee' => 'j.jansen',
					'properties' => [
						['propertyDefinition' => '', 'name' => 'klachtCategorie', 'value' => 'Wachttijd balie'],
						['name' => 'afdeling', 'value' => ' Publiekszaken '],
					],
				],
				['@self' => ['id' => 'c2'], 'receivedAt' => '2026-07-30T16:10:00+02:00'],
			]
		);

		$this->assertSame(
			expected: [
				[
					'id' => 'c1',
					'receiptDate' => '2026-08-03',
					'category' => 'Wachttijd balie',
					'involvedDepartment' => 'Publiekszaken',
					'receiptChannel' => 'balie',
					'afhandelDeadline' => '2026-09-14',
				],
				[
					'id' => 'c2',
					'receiptDate' => '2026-07-30',
					'category' => '',
					'involvedDepartment' => '',
					'receiptChannel' => '',
					'afhandelDeadline' => '',
				],
			],
			actual: $rows
		);
		$this->assertStringNotContainsString(needle: 'j.jansen', haystack: (string)json_encode($rows));
	}//end testACaseReadsAsAComplaint()

	/**
	 * Only a closed case has a disposition, with its latest verdict as the opinion.
	 *
	 * @return void
	 */
	public function testAClosedCaseCarriesItsLatestVerdict(): void {
		$dispositions = (new ComplaintCaseRows())->dispositions(
			cases: [
				['id' => 'c1', 'endDate' => '2026-08-20'],
				['id' => 'c2', 'endDate' => '2026-08-21'],
				['id' => 'c3', 'endDate' => '2026-08-22'],
				['id' => 'c4', 'endDate' => ''],
				['id' => '', 'endDate' => '2026-08-23'],
			],
			findings: [
				['case' => 'c1', 'verdict' => 'partly-upheld', 'recordedAt' => '2026-08-19T10:00:00+00:00'],
				['case' => 'c1', 'verdict' => 'dismissed', 'recordedAt' => '2026-08-10T10:00:00+00:00'],
				['case' => 'c2', 'verdict' => 'invented', 'recordedAt' => '2026-08-10T10:00:00+00:00'],
				['case' => 'c4', 'verdict' => 'upheld', 'recordedAt' => '2026-08-10T10:00:00+00:00'],
				['case' => '', 'verdict' => 'upheld'],
			]
		);

		$this->assertSame(
			expected: [
				'c1' => ['closureDate' => '2026-08-20', 'opinion' => 'partly_upheld'],
				'c2' => ['closureDate' => '2026-08-21', 'opinion' => ''],
				'c3' => ['closureDate' => '2026-08-22', 'opinion' => ''],
			],
			actual: $dispositions
		);
	}//end testAClosedCaseCarriesItsLatestVerdict()

	/**
	 * A property answered with a list reads as no value, not as "Array".
	 *
	 * @return void
	 */
	public function testAListValuedPropertyReadsAsNone(): void {
		$rows = (new ComplaintCaseRows())->complaints(
			cases: [
				[
					'id' => 'c1',
					'properties' => [
						['name' => 'klachtCategorie', 'value' => ['Wachttijd balie', 'Bejegening']],
						['name' => 'afdeling', 'value' => 'Publiekszaken'],
					],
				],
			]
		);

		$this->assertSame(expected: '', actual: $rows[0]['category']);
		$this->assertSame(expected: 'Publiekszaken', actual: $rows[0]['involvedDepartment']);
	}//end testAListValuedPropertyReadsAsNone()
}//end class
