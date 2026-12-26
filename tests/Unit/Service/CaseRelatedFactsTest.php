<?php

/**
 * CaseRelatedFactsTest
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseRelatedFacts;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\TranslatedText;
use PHPUnit\Framework\TestCase;

/**
 * The Related card's fact lines (board DqComplaints Gerelateerd).
 *
 * @spec openspec/specs/complaint-management/spec.md
 */
class CaseRelatedFactsTest extends TestCase {

	private const NOTE = ['nl' => 'waar de klacht over gaat', 'en' => 'what the complaint is about'];

	private const COUNT = [
		'countSameField' => 'afdeling',
		'text' => [
			'one' => ['nl' => '1 eerdere klacht dit jaar over dezelfde afdeling'],
			'other' => ['nl' => '{count} eerdere klachten dit jaar over dezelfde afdeling'],
		],
	];

	/**
	 * A complaint as the Zuiddrecht set writes it.
	 *
	 * @param string $id        Its id.
	 * @param string $afdeling  Its department.
	 * @param string $startDate Its start date.
	 *
	 * @return array<string, mixed> The case.
	 */
	private static function complaint(string $id, string $afdeling, string $startDate): array {
		return [
			'id' => $id,
			'startDate' => $startDate,
			'properties' => [
				['name' => 'gaatOver', 'value' => 'Melding 2026-1187'],
				['name' => 'afdeling', 'value' => $afdeling],
			],
		];
	}//end complaint()

	/**
	 * The service, reading every language map in Dutch.
	 *
	 * @return CaseRelatedFacts The service.
	 */
	private function facts(): CaseRelatedFacts {
		$text = $this->createMock(originalClassName: TranslatedText::class);
		$text->method('forReader')->willReturnCallback(
			static function (mixed $value): string {
				if (is_array($value) === true) {
					return (string)($value['nl'] ?? '');
				}

				return (string)$value;
			}
		);

		return new CaseRelatedFacts(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			text: $text,
		);
	}//end facts()

	/**
	 * The field the complaint is about is the first line, its note under it.
	 *
	 * @return void
	 */
	public function testTheSubjectIsTheFieldWithItsNote(): void {
		$case = self::complaint(id: 'kl-41', afdeling: 'Beheer openbare ruimte', startDate: date('Y') . '-10-13');

		$row = $this->facts()->factRow(fact: ['field' => 'gaatOver', 'note' => self::NOTE], case: $case, peers: static fn (): array => []);

		self::assertSame(expected: ['title' => 'Melding 2026-1187', 'meta' => 'waar de klacht over gaat'], actual: $row);
	}//end testTheSubjectIsTheFieldWithItsNote()

	/**
	 * Other complaints of this year about the same department are counted; this one,
	 * other departments and last year's are not.
	 *
	 * @return void
	 */
	public function testCountsThisYearsOtherCasesWithTheSameValue(): void {
		$year = date('Y');
		$case = self::complaint(id: 'kl-41', afdeling: 'Beheer openbare ruimte', startDate: $year . '-10-13');
		$peers = [
			$case,
			self::complaint(id: 'kl-29', afdeling: 'Beheer openbare ruimte', startDate: $year . '-02-01'),
			self::complaint(id: 'kl-33', afdeling: 'Beheer openbare ruimte', startDate: $year . '-05-20'),
			self::complaint(id: 'kl-38', afdeling: 'Beheer openbare ruimte', startDate: $year . '-09-02'),
			self::complaint(id: 'kl-35', afdeling: 'Vergunningen', startDate: $year . '-06-11'),
			self::complaint(id: 'kl-12', afdeling: 'Beheer openbare ruimte', startDate: ((int)$year - 1) . '-11-30'),
		];

		$row = $this->facts()->factRow(fact: self::COUNT, case: $case, peers: static fn (): array => $peers);

		self::assertSame(expected: ['title' => '3 eerdere klachten dit jaar over dezelfde afdeling', 'meta' => ''], actual: $row);
	}//end testCountsThisYearsOtherCasesWithTheSameValue()

	/**
	 * One other complaint reads in the singular; none writes no line.
	 *
	 * @return void
	 */
	public function testOneIsSingularAndNoneWritesNothing(): void {
		$year = date('Y');
		$case = self::complaint(id: 'kl-41', afdeling: 'Beheer openbare ruimte', startDate: $year . '-10-13');
		$one = [self::complaint(id: 'kl-29', afdeling: 'Beheer openbare ruimte', startDate: $year . '-02-01')];

		self::assertSame(
			expected: '1 eerdere klacht dit jaar over dezelfde afdeling',
			actual: $this->facts()->factRow(fact: self::COUNT, case: $case, peers: static fn (): array => $one)['title'] ?? null
		);
		self::assertNull(actual: $this->facts()->factRow(fact: self::COUNT, case: $case, peers: static fn (): array => [$case]));
	}//end testOneIsSingularAndNoneWritesNothing()

	/**
	 * A case without the field writes no line, and a map of properties reads as a list does.
	 *
	 * @return void
	 */
	public function testAMissingFieldWritesNothing(): void {
		$bare = ['id' => 'x', 'properties' => ['afdeling' => 'Vergunningen']];

		self::assertNull(actual: $this->facts()->factRow(fact: ['field' => 'gaatOver'], case: $bare, peers: static fn (): array => []));
		self::assertSame(expected: 'Vergunningen', actual: CaseRelatedFacts::valueOf(case: $bare, name: 'afdeling'));
		self::assertSame(expected: 'Fallback', actual: CaseRelatedFacts::valueOf(case: ['properties' => 'x', 'afdeling' => 'Fallback'], name: 'afdeling'));
	}//end testAMissingFieldWritesNothing()

	/**
	 * The complaint case type declares both lines, so the board's Gerelateerd card has them.
	 *
	 * @return void
	 */
	public function testTheComplaintTypeDeclaresBothLines(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'), true);
		$complaint = null;
		foreach (($register['components']['objects'] ?? []) as $object) {
			if (($object['@self']['slug'] ?? '') === 'klacht-behandeling') {
				$complaint = $object;
			}
		}

		self::assertIsArray(actual: $complaint);
		self::assertSame(expected: 'gaatOver', actual: $complaint['relatedFacts'][0]['field']);
		self::assertSame(expected: 'afdeling', actual: $complaint['relatedFacts'][1]['countSameField']);
	}//end testTheComplaintTypeDeclaresBothLines()
}//end class
