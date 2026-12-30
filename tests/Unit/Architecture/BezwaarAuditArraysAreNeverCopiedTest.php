<?php

/**
 * No repair step copies the embedded bezwaar audit arrays onto OpenRegister's trail.
 *
 * The `auditTrail` arrays of a hearing session and an advice request stay as they were
 * written; an upgrade neither changes them nor writes them again as trail rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md#scenario-the-old-arrays-stay-as-written
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * @coversNothing Structural assertions over the repair steps, not behaviour.
 */
class BezwaarAuditArraysAreNeverCopiedTest extends TestCase {

	/**
	 * The source of every repair step registered in appinfo/info.xml.
	 *
	 * @return array<string, string> The class name mapped to its source.
	 */
	private function registeredRepairSteps(): array {
		$root = dirname(path: __DIR__, levels: 3);
		$xml = (string)file_get_contents(filename: $root . '/appinfo/info.xml');
		preg_match_all(pattern: '#<step>\s*OCA\\\\Dossiq\\\\Repair\\\\([A-Za-z0-9_\\\\]+)\s*</step>#', subject: $xml, matches: $found);
		self::assertGreaterThan(expected: 50, actual: count($found[1]), message: 'The sweep found almost no repair steps.');

		$sources = [];
		foreach (array_unique($found[1]) as $class) {
			$file = $root . '/lib/Repair/' . str_replace(search: '\\', replace: '/', subject: $class) . '.php';
			self::assertFileExists(filename: $file, message: 'Registered repair step ' . $class . ' has no file.');
			$sources[$class] = (string)file_get_contents(filename: $file);
		}

		return $sources;
	}//end registeredRepairSteps()

	/**
	 * No registered step reads an `auditTrail` array and writes it onto the trail with a provenance mark.
	 *
	 * @return void
	 */
	public function testNoRepairStepCopiesAnAuditTrailArrayOntoTheTrail(): void {
		$offenders = [];
		foreach ($this->registeredRepairSteps() as $class => $source) {
			$readsArray = preg_match(pattern: '/[\'"]auditTrail[\'"]/', subject: $source) === 1;
			$writesTrail = str_contains(haystack: $source, needle: 'RecordEntryTrail') || str_contains(haystack: $source, needle: 'AuditTrailMapper');
			if ($readsArray === true && $writesTrail === true) {
				$offenders[] = $class;
			}
		}

		self::assertSame(expected: [], actual: $offenders, message: 'A repair step copies an auditTrail array onto OpenRegister\'s trail.');
	}//end testNoRepairStepCopiesAnAuditTrailArrayOntoTheTrail()

	/**
	 * No registered step writes a row marked `migratedFrom: auditTrail`.
	 *
	 * @return void
	 */
	public function testNoRepairStepWritesARowMarkedAsMigratedFromTheAuditTrail(): void {
		$offenders = [];
		foreach ($this->registeredRepairSteps() as $class => $source) {
			if (preg_match(pattern: '/migratedFrom[\'"]?\s*(=>|=|:)\s*[\'"]auditTrail[\'"]/', subject: $source) === 1) {
				$offenders[] = $class;
			}
		}

		self::assertSame(expected: [], actual: $offenders, message: 'A repair step writes a migratedFrom auditTrail row.');
	}//end testNoRepairStepWritesARowMarkedAsMigratedFromTheAuditTrail()

	/**
	 * No step of any kind modifies the arrays: none writes an `auditTrail` key back to a schema object.
	 *
	 * @return void
	 */
	public function testNoRepairStepRewritesTheHearingOrAdviceArrays(): void {
		$offenders = [];
		foreach ($this->registeredRepairSteps() as $class => $source) {
			if (preg_match(pattern: '/[\'"]auditTrail[\'"]\s*(\]\s*=[^=]|=>)/', subject: $source) === 1) {
				$offenders[] = $class;
			}
		}

		self::assertSame(expected: [], actual: $offenders, message: 'A repair step rewrites an embedded auditTrail array.');
	}//end testNoRepairStepRewritesTheHearingOrAdviceArrays()
}//end class
