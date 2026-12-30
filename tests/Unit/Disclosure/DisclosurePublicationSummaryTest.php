<?php

/**
 * Woo Publication Summary Test
 *
 * The line under the title of a published decision names the request by the
 * case's title and never prints an id.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\Dossiq\Service\DecisionDocument\AssessedDecision;
use OCA\Dossiq\Disclosure\DisclosurePublicationSummary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DisclosurePublicationSummary.
 */
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosurePublicationSummary::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\AssessedDecision::class)]
class DisclosurePublicationSummaryTest extends TestCase {
	/**
	 * A titled case is named by its title, trimmed.
	 *
	 * @return void
	 */
	public function testNamesTheRequestByTheCaseTitle(): void {
		$this->assertSame(
			expected: 'Besluit op het Woo-verzoek "Raadsstukken"',
			actual: (new DisclosurePublicationSummary())->forTitle(caseTitle: '  Raadsstukken ')
		);
	}//end testNamesTheRequestByTheCaseTitle()

	/**
	 * A case without a title gets the generic line.
	 *
	 * @return void
	 */
	public function testACaseWithoutATitleGetsTheGenericLine(): void {
		$this->assertSame(expected: 'Besluit op een Woo-verzoek', actual: (new DisclosurePublicationSummary())->forTitle(caseTitle: ''));
		$this->assertSame(expected: 'Besluit op een Woo-verzoek', actual: (new DisclosurePublicationSummary())->forTitle(caseTitle: "\t "));
	}//end testACaseWithoutATitleGetsTheGenericLine()

	/**
	 * The decision service answers the same line.
	 *
	 * @return void
	 */
	public function testTheDecisionServiceAnswersTheSameLine(): void {
		$this->assertSame(
			expected: (new DisclosurePublicationSummary())->forTitle(caseTitle: 'Brug'),
			actual: AssessedDecision::publicationSummary(caseTitle: 'Brug')
		);
	}//end testTheDecisionServiceAnswersTheSameLine()
}//end class
