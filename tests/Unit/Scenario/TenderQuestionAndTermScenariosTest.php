<?php

/**
 * Tender questions are a register of their own, their nota van inlichtingen lives in docudesk,
 * and no tender term is computed by a service of dossiq.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dossiq-procurement-tender-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scenarios of REQ-TND-004 and REQ-TND-006 that the register and a scan of lib/ can prove.
 */
class TenderQuestionAndTermScenariosTest extends TestCase {

	/**
	 * The tender question schema as the register declares it.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private static function tenderQuestion(): array {
		$path     = dirname(__DIR__, 3) . '/lib/Settings/register.d/88-tender-records.json';
		$register = json_decode((string)file_get_contents($path), true);

		return $register['components']['schemas']['tenderQuestion'];
	}//end tenderQuestion()

	/**
	 * The paths of every PHP file under lib/, relative to lib/.
	 *
	 * @return list<string> The paths.
	 */
	private static function libFiles(): array {
		$root  = dirname(__DIR__, 3) . '/lib';
		$files = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$files[] = substr($file->getPathname(), (strlen($root) + 1));
			}
		}

		return $files;
	}//end libFiles()

	/**
	 * Scenario: A published NOI surfaces aggregated answers (one record per question, schema:Question).
	 *
	 * @return void
	 */
	public function testEveryQuestionIsOneRecordWithTheFieldsTheSpecLists(): void {
		$schema = self::tenderQuestion();

		$this->assertSame('schema:Question', $schema['x-schema-org']);
		foreach (['tender', 'lot', 'submittedBy', 'submittedAt', 'question', 'answer', 'publishedAt', 'noi', 'state'] as $field) {
			$this->assertArrayHasKey($field, $schema['properties'], $field . ' is not a field of the question');
		}

		$this->assertEqualsCanonicalizing(['tender', 'submittedBy', 'submittedAt', 'question', 'state'], $schema['required']);
		$this->assertSame('date-time', $schema['properties']['submittedAt']['format']);
	}//end testEveryQuestionIsOneRecordWithTheFieldsTheSpecLists()

	/**
	 * Scenario: A published NOI surfaces aggregated answers (the state carries the published answers).
	 *
	 * @return void
	 */
	public function testQuestionStatesEndInPublishedOrRejected(): void {
		$schema    = self::tenderQuestion();
		$lifecycle = $schema['configuration']['x-openregister-lifecycle'];

		$this->assertSame(
			['received', 'under-review', 'answered', 'published', 'rejected'],
			$schema['properties']['state']['enum']
		);
		$this->assertSame('received', $lifecycle['initial']);
		$this->assertSame(['published', 'rejected'], $lifecycle['final']);
	}//end testQuestionStatesEndInPublishedOrRejected()

	/**
	 * Scenario: A published NOI surfaces aggregated answers (the document is docudesk's, referenced by URI).
	 *
	 * @return void
	 */
	public function testTheNotaVanInlichtingenIsAReferenceNotAGeneratorInDossiq(): void {
		$this->assertSame('string', self::tenderQuestion()['properties']['noi']['type']);

		foreach (self::libFiles() as $path) {
			$this->assertDoesNotMatchRegularExpression('/NotaVanInlichtingen|NoiGenerator|NoiPdf/i', $path, $path . ' authors the document');
		}
	}//end testTheNotaVanInlichtingenIsAReferenceNotAGeneratorInDossiq()

	/**
	 * Scenario: Standstill end is computed from preliminary award (no service of dossiq computes a tender term).
	 *
	 * @return void
	 */
	public function testNoServiceComputesTenderTermsOrStandstill(): void {
		foreach (self::libFiles() as $path) {
			$this->assertDoesNotMatchRegularExpression('/TenderTermijn|StandstillCalculator|StandstillService/i', $path, $path . ' computes a tender term');
		}
	}//end testNoServiceComputesTenderTermsOrStandstill()
}//end class
