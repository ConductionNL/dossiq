<?php

/**
 * Structural guard: dossiq never writes a contact moment's case set itself.
 *
 * Which cases a contact moment is filed on is pipelinq's record
 * (`caseReferences`, `primaryCaseReference`). Dossiq files and unfiles through
 * pipelinq's own act, so the set has one writer. A second writer would not
 * error, it would race pipelinq's and leave a call on a case pipelinq no
 * longer lists.
 *
 * This is a scan and not a claim: it fails when a dossiq backend or frontend
 * file names either field, which is how a direct write would have to arrive.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pipelinq-consumption/spec.md#requirement-a-case-shows-every-contact-moment-it-is-a-member-of-and-says-when-one-is-shared-req-plq-03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scans lib/ and src/ for pipelinq's case-set fields.
 */
#[CoversNothing]
class ContactMomentCaseSetIsPipelinqsTest extends TestCase {

	/**
	 * The fields only pipelinq writes.
	 *
	 * @var list<string>
	 */
	private const FIELDS = ['caseReferences', 'primaryCaseReference'];

	/**
	 * Scenario "Dossiq never writes the set itself": no dossiq source names the fields.
	 *
	 * @return void
	 */
	public function testNoDossiqSourceNamesPipelinqsCaseSet(): void {
		$root = dirname(__DIR__, 3);
		$offenders = [];
		$scanned = 0;
		foreach (['lib', 'src'] as $dir) {
			$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir));
			foreach ($files as $file) {
				if ($file->isFile() === false || preg_match('/\.(php|js|ts|vue)$/', $file->getFilename()) !== 1) {
					continue;
				}

				$scanned++;
				$text = (string)file_get_contents($file->getPathname());
				foreach (self::FIELDS as $field) {
					if (str_contains($text, $field) === true) {
						$offenders[] = substr($file->getPathname(), strlen($root) + 1) . ': ' . $field;
					}
				}
			}
		}

		self::assertGreaterThan(100, $scanned, 'the scan must actually read the sources');
		self::assertSame(
			[],
			$offenders,
			'File and unfile a contact moment through pipelinq (ContactMomentBridge), never by writing its case set.'
		);
	}//end testNoDossiqSourceNamesPipelinqsCaseSet()
}//end class
