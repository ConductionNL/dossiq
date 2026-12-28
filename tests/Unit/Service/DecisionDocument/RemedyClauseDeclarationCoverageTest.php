<?php

/**
 * RemedyClauseDeclaration expiry-act and warning-title tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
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
 * @spec openspec/specs/beschikking-generatie/spec.md#requirement-the-remedy-clause-is-declared-on-the-case-type-and-printed-req-dec-03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\RemedyClauseDeclaration;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Service\Support\StoredArray::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\RemedyClauseDeclaration::class)]
class RemedyClauseDeclarationCoverageTest extends TestCase {

	/**
	 * The declaration with an echoing, formatting l10n.
	 *
	 * @return RemedyClauseDeclaration The declaration.
	 */
	private function declaration(): RemedyClauseDeclaration {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		return new RemedyClauseDeclaration(l10n: $l10n);
	}//end declaration()

	/**
	 * Only known expiry acts are kept, trimmed and once each; a non-list declares none.
	 *
	 * @return void
	 */
	public function testExpiryActsAreFilteredToTheClosedList(): void {
		$declared = $this->declaration()->declarationFor(
			caseType: ['remedy' => ['onExpiry' => [' archiveDecision ', 'deleteEverything', 7]]]
		);
		$none     = $this->declaration()->declarationFor(caseType: ['remedy' => ['onExpiry' => 'archiveDecision']]);

		$this->assertSame(expected: ['archiveDecision'], actual: $declared['onExpiry']);
		$this->assertSame(expected: [], actual: $none['onExpiry']);
	}//end testExpiryActsAreFilteredToTheClosedList()

	/**
	 * An untitled case type is named generically in the publication warning.
	 *
	 * @return void
	 */
	public function testUntitledCaseTypeWarning(): void {
		$warnings = $this->declaration()->publicationWarnings(caseType: ['remedy' => ['kind' => 'bezwaar']]);

		$this->assertCount(expectedCount: 1, haystack: $warnings);
		$this->assertStringStartsWith(prefix: 'The decisions of this case type declare no remedy', string: $warnings[0]);
	}//end testUntitledCaseTypeWarning()

	/**
	 * A complete declaration has nothing to warn about.
	 *
	 * @return void
	 */
	public function testCompleteDeclarationHasNoWarning(): void {
		$warnings = $this->declaration()->publicationWarnings(
			caseType: ['title' => 'Wmo', 'remedy' => ['kind' => 'bezwaar', 'termDays' => 42, 'body' => 'het college']]
		);

		$this->assertSame(expected: [], actual: $warnings);
	}//end testCompleteDeclarationHasNoWarning()
}//end class
