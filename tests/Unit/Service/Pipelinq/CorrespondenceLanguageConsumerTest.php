<?php

/**
 * The correspondence language consumer reads a party's language through pipelinq and explains where it came from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Pipelinq;

use OCA\Dossiq\Service\Pipelinq\CorrespondenceLanguageConsumer;
use OCA\Dossiq\Service\Pipelinq\PipelinqGateway;
use PHPUnit\Framework\TestCase;

class CorrespondenceLanguageConsumerTest extends TestCase {

	private function consumer(array $answer, ?string $expectParty = null): CorrespondenceLanguageConsumer {
		$gateway = $this->createMock(PipelinqGateway::class);
		$expectation = $gateway->expects($this->once())->method('ask');
		if ($expectParty !== null) {
			$expectation->with(
				PipelinqGateway::CORRESPONDENCE_LANGUAGE,
				'resolve',
				['partyId' => $expectParty],
				null
			);
		}
		$expectation->willReturn($answer);

		return new CorrespondenceLanguageConsumer($gateway);
	}

	public function testAStatedPreferenceIsReportedAsStated(): void {
		$answer = ['answered' => true, 'value' => ['status' => 200, 'language' => 'en', 'rule' => 'party', 'partyPreference' => 'en']];

		$result = $this->consumer($answer, 'party-1')->forParty('  party-1 ');

		$this->assertSame(
			['available' => true, 'language' => 'en', 'rule' => 'party', 'stated' => true, 'sentence' => 'This party asked to be written to in en.'],
			$result
		);
	}

	public function testAnInstanceDefaultIsExplained(): void {
		$answer = ['answered' => true, 'value' => ['language' => 'nl', 'rule' => 'instanceDefault']];

		$result = $this->consumer($answer)->forParty('p');

		$this->assertTrue($result['available']);
		$this->assertFalse($result['stated']);
		$this->assertSame("No preference is recorded, so nl is used: it is this instance's default.", $result['sentence']);
	}

	public function testAnUnansweredQuestionFallsBackToDutchAndSaysSo(): void {
		$result = $this->consumer(['answered' => false, 'value' => null])->forParty('p');

		$this->assertFalse($result['available']);
		$this->assertSame('nl', $result['language']);
		$this->assertSame('unavailable', $result['rule']);
		$this->assertStringContainsString('nl is used', $result['sentence']);
	}

	public function testAnErrorStatusFallsBackToDutch(): void {
		$result = $this->consumer(['answered' => true, 'value' => ['status' => 404]])->forParty('p');

		$this->assertFalse($result['available']);
		$this->assertSame('nl', $result['language']);
	}

	public function testTheSentenceNamesTheRuleThatChoseTheLanguage(): void {
		$consumer = new CorrespondenceLanguageConsumer($this->createMock(PipelinqGateway::class));

		$this->assertSame('No preference is recorded and this instance sets no default, so de is used.', $consumer->sentenceFor('de', 'fallback', false));
		$this->assertSame('No preference is recorded, so de is used.', $consumer->sentenceFor('de', 'other', false));
	}
}
