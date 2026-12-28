<?php

/**
 * SentimentService Unit Tests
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
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T09
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SentimentService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for SentimentService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SentimentService::class)]
class SentimentServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var SentimentService
	 */
	private SentimentService $service;

	/**
	 * Default trigger words used across tests.
	 *
	 * @var array<int, string>
	 */
	private array $triggers = ['ongelooflijk', 'klacht', 'wethouder', 'advocaat', 'media', 'rechtszaak'];

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = new SentimentService();
	}//end setUp()

	/**
	 * Serious trigger words drive escalation, a boos label and the rood level.
	 *
	 * @return void
	 */
	public function testSeriousTriggersEscalateToRood(): void {
		$result = $this->service->analyzeSentiment(
			'Ik dien een klacht in en schakel mijn advocaat in.',
			$this->triggers,
		);

		$this->assertContains(needle: 'klacht', haystack: $result['triggers']);
		$this->assertContains(needle: 'advocaat', haystack: $result['triggers']);
		$this->assertTrue(condition: $result['escalationRecommended']);
		$this->assertSame(expected: 'rood', actual: $result['escalationLevel']);
		$this->assertSame(expected: 'boos', actual: $result['label']);
		$this->assertLessThanOrEqual(expected: -0.5, actual: $result['score']);
	}//end testSeriousTriggersEscalateToRood()

	/**
	 * Positive text yields a positive label, no escalation and the geen level.
	 *
	 * @return void
	 */
	public function testPositiveTextDoesNotEscalate(): void {
		$result = $this->service->analyzeSentiment(
			'Heel erg bedankt, prima geregeld, ik ben zeer tevreden!',
			$this->triggers,
		);

		$this->assertFalse(condition: $result['escalationRecommended']);
		$this->assertSame(expected: 'geen', actual: $result['escalationLevel']);
		$this->assertSame(expected: 'positief', actual: $result['label']);
		$this->assertGreaterThan(expected: 0.0, actual: $result['score']);
	}//end testPositiveTextDoesNotEscalate()

	/**
	 * Neutral text yields a neutral label and no trigger words.
	 *
	 * @return void
	 */
	public function testNeutralText(): void {
		$result = $this->service->analyzeSentiment(
			'Kunt u mij de openingstijden van het gemeentehuis doorgeven?',
			$this->triggers,
		);

		$this->assertSame(expected: [], actual: $result['triggers']);
		$this->assertFalse(condition: $result['escalationRecommended']);
		$this->assertSame(expected: 'neutraal', actual: $result['label']);
	}//end testNeutralText()

	/**
	 * Word-boundary matching prevents false positives on substrings.
	 *
	 * @return void
	 */
	public function testWordBoundaryAvoidsSubstringFalsePositive(): void {
		// "klachtenfunctionaris" must NOT match the trigger "klacht".
		$result = $this->service->analyzeSentiment(
			'U kunt terecht bij de klachtenfunctionaris voor meer informatie.',
			['klacht'],
		);

		$this->assertNotContains(needle: 'klacht', haystack: $result['triggers']);
	}//end testWordBoundaryAvoidsSubstringFalsePositive()

	/**
	 * ShouldEscalate returns true on a very low score even without triggers.
	 *
	 * @return void
	 */
	public function testShouldEscalateOnLowScore(): void {
		$this->assertTrue(condition: $this->service->shouldEscalate(-0.6, []));
		$this->assertFalse(condition: $this->service->shouldEscalate(-0.2, []));
	}//end testShouldEscalateOnLowScore()

	/**
	 * GetEscalationLevel maps score bands without triggers.
	 *
	 * @return void
	 */
	public function testEscalationLevelBands(): void {
		$this->assertSame(expected: 'geen', actual: $this->service->getEscalationLevel(0.5, []));
		$this->assertSame(expected: 'geel', actual: $this->service->getEscalationLevel(-0.2, []));
		$this->assertSame(expected: 'oranje', actual: $this->service->getEscalationLevel(-0.4, []));
		$this->assertSame(expected: 'rood', actual: $this->service->getEscalationLevel(-0.8, []));
	}//end testEscalationLevelBands()

	/**
	 * The snippet is centred on the first detected trigger word.
	 *
	 * @return void
	 */
	public function testSnippetCentredOnTrigger(): void {
		$result = $this->service->analyzeSentiment(
			'Lange inleiding zonder lading hier, en dan volgt het woord rechtszaak verderop.',
			['rechtszaak'],
		);

		$this->assertStringContainsString(needle: 'rechtszaak', haystack: $result['snippet']);
	}//end testSnippetCentredOnTrigger()
	/**
	 * Strong negative words without a serious trigger still read as angry.
	 *
	 * @return void
	 */
	public function testStrongNegativeWordsWithoutATriggerAreAngry(): void {
		$result = $this->service->analyzeSentiment(text: 'Ik ben woedend', triggerWords: []);

		$this->assertSame(expected: -0.7, actual: $result['score']);
		$this->assertSame(expected: 'boos', actual: $result['label']);
		$this->assertSame(expected: [], actual: $result['triggers']);
	}//end testStrongNegativeWordsWithoutATriggerAreAngry()

	/**
	 * A mildly negative text reads as negative, not angry.
	 *
	 * @return void
	 */
	public function testMildlyNegativeTextIsNegative(): void {
		$result = $this->service->analyzeSentiment(text: 'Ik ben teleurgesteld', triggerWords: []);

		$this->assertSame(expected: -0.3, actual: $result['score']);
		$this->assertSame(expected: 'negatief', actual: $result['label']);
		$this->assertSame(expected: 'oranje', actual: $result['escalationLevel']);
	}//end testMildlyNegativeTextIsNegative()

	/**
	 * Blank configured trigger words are ignored, and blank text gives no snippet.
	 *
	 * @return void
	 */
	public function testBlankTriggerWordsAndBlankTextAreIgnored(): void {
		$result = $this->service->analyzeSentiment(text: '   ', triggerWords: ['', '  ', 'klacht']);

		$this->assertSame(expected: [], actual: $result['triggers']);
		$this->assertSame(expected: '', actual: $result['snippet']);
		$this->assertSame(expected: 'neutraal', actual: $result['label']);
	}//end testBlankTriggerWordsAndBlankTextAreIgnored()
}//end class
