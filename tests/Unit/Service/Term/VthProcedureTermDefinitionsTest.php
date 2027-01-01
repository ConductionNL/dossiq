<?php

/**
 * The shipped omgevingsvergunning term definitions give each procedure its statutory end date.
 *
 * The regular procedure is eight weeks and the extended one is twenty-six
 * weeks. These tests read the definitions the vth package ships and count
 * from a start date with the real calendar-day count, so a changed duration
 * in the seed moves the date and fails the test.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/vth-module/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermDefinitions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The end date of each omgevingsvergunning procedure, from the shipped seed.
 */
#[CoversClass(\OCA\Dossiq\Service\Term\TermDefinitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
class VthProcedureTermDefinitionsTest extends TestCase {

	/**
	 * The statutory omgevingsvergunning definition of one procedure, as shipped.
	 *
	 * @param string $procedureType The procedure the definition applies to.
	 *
	 * @return array<string, mixed> The seed row.
	 */
	private function shipped(string $procedureType): array {
		$seed = json_decode(
			json: (string) file_get_contents(filename: __DIR__ . '/../../../../lib/Settings/packages/vth/seed/term-definitions.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);

		foreach ($seed['rows'] as $row) {
			if (($row['caseType'] ?? '') === 'omgevingsvergunning'
				&& ($row['kind'] ?? '') === 'statutory'
				&& ($row['whenCase']['procedureType'] ?? '') === $procedureType
			) {
				return $row;
			}
		}

		self::fail('No shipped statutory omgevingsvergunning definition for the ' . $procedureType . ' procedure.');
	}//end shipped()

	/**
	 * The end date the shipped definition of a procedure gives a start date.
	 *
	 * @param string $procedureType The procedure.
	 * @param string $start         The start date.
	 *
	 * @return string The end date, as Y-m-d.
	 */
	private function endOf(string $procedureType, string $start): string {
		$definitions = new TermDefinitions(
			settingsService: $this->createMock(SettingsService::class),
			logger: $this->createMock(LoggerInterface::class),
		);
		$definition = $this->shipped(procedureType: $procedureType);

		return $definitions->endDateFor(
			start: new DateTimeImmutable($start),
			days: (int) $definition['standardDurationDays'],
			definitie: $definition
		)->format('Y-m-d');
	}//end endOf()

	/**
	 * A regular procedure started on 2026-03-01 ends eight weeks later.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vth-module/spec.md#scenario-reguliere-procedure-deadline
	 */
	public function testARegularProcedureEndsEightWeeksAfterItsStart(): void {
		self::assertSame('2026-04-26', $this->endOf(procedureType: 'reguliere', start: '2026-03-01'));
	}//end testARegularProcedureEndsEightWeeksAfterItsStart()

	/**
	 * An extended procedure ends twenty-six weeks after its start.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vth-module/spec.md#scenario-uitgebreide-procedure-deadline
	 */
	public function testAnExtendedProcedureEndsTwentySixWeeksAfterItsStart(): void {
		self::assertSame('2026-08-30', $this->endOf(procedureType: 'uitgebreide', start: '2026-03-01'));
	}//end testAnExtendedProcedureEndsTwentySixWeeksAfterItsStart()
}//end class
