<?php

/**
 * The acknowledgement refusals say why receipt cannot be confirmed, each with its own rule and status.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Exception\NoticeNotSentException;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Notification\AcknowledgementRefusals;
use PHPUnit\Framework\TestCase;

class AcknowledgementRefusalsTest extends TestCase {

	public function testAStatedReasonIsReturnedTrimmed(): void {
		$this->assertSame('by phone', (new AcknowledgementRefusals())->howStated('  by phone '));
	}

	public function testABlankReasonIsRefusedAsUnprocessable(): void {
		try {
			(new AcknowledgementRefusals())->howStated("  \n");
			$this->fail('A blank reason must be refused.');
		} catch (RefusedException $refused) {
			$this->assertSame('acknowledgement-needs-a-reason', $refused->getRule());
			$this->assertSame(RefusedException::STATUS_UNPROCESSABLE, $refused->getStatus());
		}
	}

	public function testACaseWhoseDutyIsAlreadyMetRefusesAgain(): void {
		$case = ['acknowledgementDuty' => ['status' => 'met']];

		try {
			(new AcknowledgementRefusals())->notYetMet($case, 'met');
			$this->fail('A met duty must be refused.');
		} catch (RefusedException $refused) {
			$this->assertSame('acknowledgement-already-met', $refused->getRule());
			$this->assertSame(RefusedException::STATUS_REFUSED, $refused->getStatus());
		}
	}

	public function testAnOpenDutyOrNoDutyPasses(): void {
		$refusals = new AcknowledgementRefusals();

		$refusals->notYetMet(['acknowledgementDuty' => ['status' => 'open']], 'met');
		$refusals->notYetMet(['acknowledgementDuty' => 'met'], 'met');
		$refusals->notYetMet([], 'met');

		$this->addToAssertionCount(1);
	}

	public function testANoticeWithoutAChannelIsRefusedAsMissingAddress(): void {
		$refused = (new AcknowledgementRefusals())->notSent(new NoticeNotSentException('no-channel'));

		$this->assertSame('acknowledgement-no-address', $refused->getRule());
		$this->assertSame(RefusedException::STATUS_UNPROCESSABLE, $refused->getStatus());
	}

	public function testAnyOtherFailureKeepsItsMessageAndIsIndeterminate(): void {
		$refused = (new AcknowledgementRefusals())->notSent(new NoticeNotSentException('smtp', 'Mail server unreachable.'));

		$this->assertSame('acknowledgement-not-sent', $refused->getRule());
		$this->assertSame('Mail server unreachable.', $refused->getSentence());
		$this->assertSame(RefusedException::STATUS_INDETERMINATE, $refused->getStatus());
	}
}
