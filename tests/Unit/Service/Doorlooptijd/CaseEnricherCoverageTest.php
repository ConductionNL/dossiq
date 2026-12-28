<?php

/**
 * CaseEnricher deadline-derivation edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Doorlooptijd
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Doorlooptijd;

use OCA\Dossiq\Service\Doorlooptijd\CaseEnricher;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A case type without a usable processing term derives no deadline.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Doorlooptijd\CaseEnricher::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\Doorlooptijd\CaseEnrichmentBasis::class)]
class CaseEnricherCoverageTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * An empty term derives nothing; an unparseable one derives nothing and is logged.
	 *
	 * @return void
	 */
	public function testAnEmptyOrUnparseableTermDerivesNoDeadline(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('debug')
			->with(
				'Could not derive deadline from processingDeadline',
				$this->callback(
					callback: static fn (array $context): bool => $context['duration'] === 'eight weeks' && $context['error'] !== ''
				)
			);

		$rows = (new CaseEnricher(logger: $logger, dates: $this->caseDates()))->enrichCases(
			cases: [
				['id' => 'empty', 'startDate' => '2026-03-02', 'caseType' => 'ct-empty'],
				['id' => 'bad', 'startDate' => '2026-03-02', 'caseType' => 'ct-bad'],
				['id' => 'good', 'startDate' => '2026-03-02', 'caseType' => 'ct-good'],
			],
			caseTypes: [
				['id' => 'ct-empty', 'processingDeadline' => ''],
				['id' => 'ct-bad', 'processingDeadline' => 'eight weeks'],
				['id' => 'ct-good', 'processingDeadline' => 'P2W'],
			],
		);

		$this->assertSame(expected: [null, null, '2026-03-16'], actual: array_column($rows, '_deadline'));
	}//end testAnEmptyOrUnparseableTermDerivesNoDeadline()
}//end class
