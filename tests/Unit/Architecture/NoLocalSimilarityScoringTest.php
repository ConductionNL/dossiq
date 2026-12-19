<?php

/**
 * dossiq holds no text-similarity scoring of its own.
 *
 * Report grouping asks hermiq which group a report belongs to
 * (ReportGroupingConsumer, feature `report-similarity`); the duplicate check
 * for one person filing twice reads OpenRegister's DuplicateDetectionService
 * (DuplicatePolicy, ADR-022). Neither scores text inside dossiq. A local
 * scorer would be a third, unreviewed copy of a rule two other components
 * own, so this sweep goes red naming the file that brings one back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/ai-features-on-the-case/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * @coversNothing Structural assertion over source files, not behaviour.
 */
class NoLocalSimilarityScoringTest extends TestCase {

	/**
	 * Calls that score how alike two strings are, and declarations of a
	 * similarity scorer.
	 *
	 * @var string
	 */
	private const SCORING_PATTERN = '/\b(similar_text|levenshtein|soundex|metaphone)\s*\(|\b(class|interface|trait|function)\s+\w*similarit/i';

	/**
	 * No file under lib/ scores text similarity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-features-on-the-case/spec.md
	 */
	public function testDossiqHoldsNoSimilarityScoringOfItsOwn(): void {
		$scoring = [];
		$scanned = 0;

		foreach ($this->libFiles() as $relative => $source) {
			$scanned++;
			if (preg_match(self::SCORING_PATTERN, $source) === 1) {
				$scoring[] = $relative;
			}
		}

		self::assertGreaterThan(100, $scanned, 'The sweep found almost no files under lib/: it is scanning the wrong tree.');
		self::assertSame(
			[],
			$scoring,
			"These files score text similarity inside dossiq. hermiq scores report similarity and OpenRegister scores duplicates; dossiq only reads their answers:\n - "
			. implode("\n - ", $scoring)
		);
	}//end testDossiqHoldsNoSimilarityScoringOfItsOwn()

	/**
	 * The duplicate check for one person filing twice is still there, and
	 * still reads OpenRegister's detection service rather than scoring.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-features-on-the-case/spec.md
	 */
	public function testTheDuplicateCheckIsUntouched(): void {
		$source = file_get_contents(dirname(__DIR__, 3) . '/lib/Service/Intake/DuplicatePolicy.php');

		self::assertIsString($source, 'lib/Service/Intake/DuplicatePolicy.php is gone: the duplicate check at intake must stay.');
		self::assertStringContainsString('DuplicateDetectionService', $source);
		self::assertSame(0, preg_match(self::SCORING_PATTERN, $source));
	}//end testTheDuplicateCheckIsUntouched()

	/**
	 * Every PHP source file under lib/.
	 *
	 * @return array<string, string> Relative path => source.
	 */
	private function libFiles(): array {
		$root = dirname(__DIR__, 3);
		$files = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/lib'));

		foreach ($iterator as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$source = file_get_contents($file->getPathname());
			self::assertIsString($source, 'Could not read ' . $file->getPathname());
			$files[substr($file->getPathname(), (strlen($root) + 1))] = $source;
		}

		return $files;
	}//end libFiles()
}//end class
