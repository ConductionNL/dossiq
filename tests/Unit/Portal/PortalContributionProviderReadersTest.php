<?php

/**
 * PortalContributionProvider per-case reader delegation tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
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
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\PortalCaseReaders;
use OCA\Dossiq\Portal\PortalContributionProvider;
use OCA\Dossiq\Portal\PortalReportFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The report facts and appointments go through the readers, or answer nothing without them.
 */
#[CoversClass(\OCA\Dossiq\Portal\PortalContributionProvider::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalCaseReaders::class)]
#[UsesClass(\OCA\Dossiq\Portal\OverviewWords::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalPages::class)]
final class PortalContributionProviderReadersTest extends TestCase {

	/**
	 * Without readers a report has no facts and a case no appointments.
	 *
	 * @return void
	 */
	public function testWithoutReadersThereAreNoFactsOrAppointments(): void {
		$provider = new PortalContributionProvider();

		$this->assertSame([], $provider->reportThreadFacts(reportId: 'report-1'));
		$this->assertSame([], $provider->caseAppointments(caseId: 'case-1'));
	}//end testWithoutReadersThereAreNoFactsOrAppointments()

	/**
	 * A report's facts are what the report facts reader answers for that report.
	 *
	 * @return void
	 */
	public function testTheReportFactsComeFromTheReader(): void {
		$facts = [['key' => 'location', 'label' => 'Location', 'value' => 'Stationsplein', 'kind' => 'text']];
		$reader = $this->createMock(PortalReportFacts::class);
		$reader->expects($this->once())->method('forReport')->with('report-1')->willReturn($facts);

		$provider = new PortalContributionProvider(readers: new PortalCaseReaders(reportFacts: $reader));

		$this->assertSame($facts, $provider->reportThreadFacts(reportId: 'report-1'));
	}//end testTheReportFactsComeFromTheReader()
}//end class
