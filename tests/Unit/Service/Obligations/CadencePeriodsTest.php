<?php

/**
 * Tests for dating the periods of a declared cadence.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Obligations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Obligations;

use OCA\Dossiq\Service\CaseDefinition\PackageDirectory;
use OCA\Dossiq\Service\Obligations\CadencePeriods;
use OCA\Dossiq\Service\Obligations\ObligationDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The periods of a declared cadence within one calendar year.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
#[CoversClass(CadencePeriods::class)]
#[UsesClass(ObligationDeclaration::class)]
#[UsesClass(PackageDirectory::class)]
class CadencePeriodsTest extends TestCase {

	/**
	 * A temporary package root, removed after each test.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Build a package root with one package declaring a quarterly cadence.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/dossiq-cadence-' . bin2hex(random_bytes(4));
		mkdir($this->root . '/grants', 0777, true);
		file_put_contents($this->root . '/grants/package.json', '{"id": "grants"}');
		file_put_contents(
			$this->root . '/grants/case-type.json',
			(string)json_encode(
				[
					'caseType' => [
						'obligationKinds' => [[
							'kind' => 'report',
							'cadences' => [
								'quarterly' => [
									['from' => '01-01', 'to' => '03-31'],
									['from' => '04-01', 'to' => '06-30'],
									['from' => '07-01', 'to' => '09-30'],
									['from' => '10-01', 'to' => '12-31'],
								],
							],
						]],
					],
				]
			)
		);
	}//end setUp()

	/**
	 * Remove the package root.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach (['package.json', 'case-type.json'] as $file) {
			@unlink($this->root . '/grants/' . $file);
		}

		@rmdir($this->root . '/grants');
		@rmdir($this->root);
	}//end tearDown()

	/**
	 * The periods under test, reading the temporary root.
	 *
	 * @return CadencePeriods
	 */
	private function periods(): CadencePeriods {
		return new CadencePeriods(packages: new PackageDirectory(root: $this->root), declaration: new ObligationDeclaration());
	}//end periods()

	/**
	 * A declared cadence yields one dated period per declared period.
	 *
	 * @return void
	 */
	public function testADeclaredCadenceIsDatedInTheYear(): void {
		self::assertSame(
			expected: [
				['start' => '2027-01-01', 'end' => '2027-03-31'],
				['start' => '2027-04-01', 'end' => '2027-06-30'],
				['start' => '2027-07-01', 'end' => '2027-09-30'],
				['start' => '2027-10-01', 'end' => '2027-12-31'],
			],
			actual: $this->periods()->forPackageKind(packageId: 'grants', kind: 'report', cadence: 'quarterly', year: 2027)
		);
	}//end testADeclaredCadenceIsDatedInTheYear()

	/**
	 * An undeclared cadence, kind or package has nothing that falls due.
	 *
	 * @return void
	 */
	public function testAnythingUndeclaredYieldsNoPeriods(): void {
		$periods = $this->periods();

		self::assertSame(expected: [], actual: $periods->forPackageKind(packageId: 'grants', kind: 'report', cadence: 'on_milestone', year: 2027));
		self::assertSame(expected: [], actual: $periods->forPackageKind(packageId: 'grants', kind: 'inspection', cadence: 'quarterly', year: 2027));
		self::assertSame(expected: [], actual: $periods->forPackageKind(packageId: 'missing', kind: 'report', cadence: 'quarterly', year: 2027));
	}//end testAnythingUndeclaredYieldsNoPeriods()

	/**
	 * A package whose case-type file is not JSON declares nothing.
	 *
	 * @return void
	 */
	public function testAMalformedCaseTypeFileDeclaresNothing(): void {
		file_put_contents($this->root . '/grants/case-type.json', 'not json');

		self::assertSame(expected: [], actual: $this->periods()->forPackageKind(packageId: 'grants', kind: 'report', cadence: 'quarterly', year: 2027));
	}//end testAMalformedCaseTypeFileDeclaresNothing()

	/**
	 * A day past the month's end is its last day, in and outside a leap year.
	 *
	 * @return void
	 */
	public function testADayPastTheMonthEndIsItsLastDay(): void {
		$declared = [['from' => '02-01', 'to' => '02-29']];
		$periods  = $this->periods();

		self::assertSame(expected: [['start' => '2027-02-01', 'end' => '2027-02-28']], actual: $periods->periodsIn(declared: $declared, year: 2027));
		self::assertSame(expected: [['start' => '2028-02-01', 'end' => '2028-02-29']], actual: $periods->periodsIn(declared: $declared, year: 2028));
	}//end testADayPastTheMonthEndIsItsLastDay()

	/**
	 * A malformed period, or one that ends before it starts, is left out.
	 *
	 * @return void
	 */
	public function testMalformedAndBackwardPeriodsAreLeftOut(): void {
		$declared = [
			['from' => '07-01', 'to' => '06-30'],
			['from' => '00-01', 'to' => '12-31'],
			['from' => '1-1', 'to' => '12-31'],
			'not a period',
			['from' => '05-01', 'to' => '05-31'],
		];

		$periods = $this->periods()->periodsIn(declared: $declared, year: 2027);

		self::assertSame(expected: [['start' => '2027-05-01', 'end' => '2027-05-31']], actual: $periods);
	}//end testMalformedAndBackwardPeriodsAreLeftOut()
}//end class
