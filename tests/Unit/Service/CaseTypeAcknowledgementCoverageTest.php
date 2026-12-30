<?php

/**
 * CaseTypeAcknowledgement normalisation and moment edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/burger-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use ArrayObject;
use OCA\Dossiq\Service\CaseTypeAcknowledgement;
use OCA\Dossiq\Tests\Unit\Service\Transitions\SourceL10n;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Covers the declarations CaseTypeAcknowledgementTest does not write.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTypeAcknowledgement::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
class CaseTypeAcknowledgementCoverageTest extends TestCase {

	/**
	 * The declaration under test.
	 *
	 * @var CaseTypeAcknowledgement
	 */
	private CaseTypeAcknowledgement $declaration;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->declaration = new CaseTypeAcknowledgement(l10n: new SourceL10n());
	}//end setUp()

	/**
	 * A blank channel, language and channel list fall back to the defaults.
	 *
	 * @return void
	 */
	public function testBlankScalarsFallBackToDefaults(): void {
		$declaration = $this->declaration->declarationFor(
			[
				'acknowledgement' => [
					'defaultChannel' => '  ',
					'language' => '',
					'intakeChannels' => 'email',
				],
			]
		);

		self::assertSame(expected: 'email', actual: $declaration['defaultChannel']);
		self::assertSame(expected: 'nl', actual: $declaration['language']);
		self::assertSame(expected: CaseTypeAcknowledgement::ELECTRONIC_CHANNELS, actual: $declaration['intakeChannels']);
	}//end testBlankScalarsFallBackToDefaults()

	/**
	 * A case type whose handling switches the acknowledgement off owes none.
	 *
	 * @return void
	 */
	public function testHandlingSwitchSilencesTheAcknowledgement(): void {
		$case = ['intakeChannel' => 'email'];

		self::assertFalse(condition: $this->declaration->owesAcknowledgement($case, ['handling' => ['automaticMessages' => []]]));
		self::assertTrue(condition: $this->declaration->owesAcknowledgement($case, []));
	}//end testHandlingSwitchSilencesTheAcknowledgement()

	/**
	 * Declared moments skip non-arrays and unnamed entries, and a named statutory moment is not added twice.
	 *
	 * @return void
	 */
	public function testDeclaredMomentsKeepTheirOwnStatutoryMoment(): void {
		$moments = $this->declaration->momentsFor(
			[
				'notificationMoments' => [
					'garbage',
					new ArrayObject(['moment' => 'not-an-array']),
					['moment' => '  '],
					['moment' => 'decision-taken', 'template' => ' besluit '],
					['moment' => 'case-received', 'template' => 'ontvangst', 'statutory' => true, 'enabled' => false],
				],
			]
		);

		self::assertSame(
			expected: [
				['moment' => 'decision-taken', 'template' => 'besluit', 'statutory' => false, 'enabled' => true],
				['moment' => 'case-received', 'template' => 'ontvangst', 'statutory' => true, 'enabled' => false],
			],
			actual: $moments
		);
	}//end testDeclaredMomentsKeepTheirOwnStatutoryMoment()

	/**
	 * A moment list that keeps the statutory moment raises no removal warning.
	 *
	 * @return void
	 */
	public function testKeptStatutoryMomentRaisesNoWarning(): void {
		self::assertSame(
			expected: [],
			actual: $this->declaration->publicationWarnings(['notificationMoments' => [['moment' => 'case-received']]])
		);
		self::assertCount(
			expectedCount: 1,
			haystack: $this->declaration->publicationWarnings(['notificationMoments' => [['moment' => 'decision-taken']]])
		);
	}//end testKeptStatutoryMomentRaisesNoWarning()
}//end class
