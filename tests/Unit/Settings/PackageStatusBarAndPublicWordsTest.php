<?php

/**
 * Two shipped packages read their statuses as their specs say: the policy
 * dossier draws six phases on its step bar with the two closings off it, and
 * the first registration gives the applicant words of its own on every status.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-type-packages/spec.md#requirement-a-policy-dossier-package
 * @spec openspec/specs/case-type-packages/spec.md#requirement-a-first-registrations-statuses-carry-words-for-the-applicant
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The beleidsdossier and handelsregister-inschrijving packages, read from their case-type files.
 */
class PackageStatusBarAndPublicWordsTest extends TestCase {

	private const PACKAGES = __DIR__ . '/../../../lib/Settings/packages/';

	/**
	 * A package's status types.
	 *
	 * @param string $package The package id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function statusTypes(string $package): array {
		$file = self::PACKAGES . $package . '/case-type.json';
		self::assertFileExists(filename: $file);
		return (array)(json_decode((string)file_get_contents($file), true)['statusTypes'] ?? []);
	}//end statusTypes()

	/**
	 * The Dutch text of a label that is a language map or a plain string.
	 *
	 * @param mixed $label The label.
	 *
	 * @return string
	 */
	private function dutch(mixed $label): string {
		if (is_array($label) === true) {
			return (string)($label['nl'] ?? '');
		}

		return (string)$label;
	}//end dutch()

	/**
	 * The step bar of a Beleidsdossier shows the six phases in order; the
	 * closings In werking getreden and Ingetrokken are off the path, so the
	 * bar only shows one when the case is in it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-type-packages/spec.md#requirement-a-policy-dossier-package
	 */
	public function testSixPhasesOnTheBarAndTheClosingsOffIt(): void {
		$statuses = $this->statusTypes(package: 'beleidsdossier');
		usort($statuses, static fn (array $a, array $b): int => (int)$a['order'] <=> (int)$b['order']);

		$onPath  = [];
		$offPath = [];
		foreach ($statuses as $status) {
			if (($status['offPath'] ?? false) === true) {
				$offPath[] = $this->dutch(label: $status['name']);
				continue;
			}

			$onPath[] = $this->dutch(label: $status['name']);
		}

		self::assertSame(
			expected: ['Verkenning', 'Hoofdlijnen', 'Internetconsultatie', 'Advies Raad van State', 'Tweede Kamer', 'Eerste Kamer'],
			actual: $onPath
		);
		self::assertSame(expected: ['In werking getreden', 'Ingetrokken'], actual: $offPath);
	}//end testSixPhasesOnTheBarAndTheClosingsOffIt()

	/**
	 * A registration in Beoordeling tells the applicant it was checked and a
	 * decision follows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-type-packages/spec.md#requirement-a-first-registrations-statuses-carry-words-for-the-applicant
	 */
	public function testAssessmentTellsTheApplicantADecisionFollows(): void {
		$found = 0;
		foreach ($this->statusTypes(package: 'handelsregister-inschrijving') as $status) {
			if ($this->dutch(label: $status['name']) !== 'Beoordeling') {
				continue;
			}

			$found++;
			self::assertSame(
				expected: 'Je opgave is gecontroleerd. We nemen nu een besluit.',
				actual: $this->dutch(label: $status['publicDescription'] ?? '')
			);
		}

		self::assertGreaterThan(expected: 0, actual: $found, message: 'the package ships a Beoordeling status');
	}//end testAssessmentTellsTheApplicantADecisionFollows()

	/**
	 * Every status of the registration package carries public words of its
	 * own, never the handler's internal description.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-type-packages/spec.md#requirement-a-first-registrations-statuses-carry-words-for-the-applicant
	 */
	public function testEveryStatusHasPublicWordsApartFromTheHandlers(): void {
		$statuses = $this->statusTypes(package: 'handelsregister-inschrijving');
		self::assertNotSame(expected: [], actual: $statuses);
		foreach ($statuses as $status) {
			$name   = $this->dutch(label: $status['name']);
			$public = $this->dutch(label: $status['publicDescription'] ?? '');
			self::assertNotSame(expected: '', actual: $public, message: $name);
			self::assertNotSame(expected: $this->dutch(label: $status['description'] ?? ''), actual: $public, message: $name);
		}
	}//end testEveryStatusHasPublicWordsApartFromTheHandlers()
}//end class
