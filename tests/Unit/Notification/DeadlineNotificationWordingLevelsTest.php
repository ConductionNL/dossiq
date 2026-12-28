<?php

/**
 * The deadline wording picks the subject and sentence for Woo, term and permit notifications.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Notification;

use OCA\Dossiq\Notification\DeadlineNotificationWording;
use OCA\Dossiq\Notification\NotificationText;
use OCA\Dossiq\Notification\Notifier;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class DeadlineNotificationWordingLevelsTest extends TestCase {

	private function l10n(): IL10N {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(static function (string $text, array $params = []): string {
			return $params === [] ? $text : vsprintf($text, $params);
		});

		return $l;
	}

	private function text(string $subjectKey, array $parameters = []): NotificationText {
		$text = new NotificationText();
		$text->subjectKey = $subjectKey;
		$text->parameters = $parameters;
		$text->l = $this->l10n();

		return $text;
	}

	public function testAnOverdueWooDeadlineSaysTheTermHasRunOut(): void {
		$words = (new DeadlineNotificationWording())->woo($this->text(Notifier::SUBJECT_WOO_DEADLINE_OVERDUE));

		$this->assertSame('A Woo deadline has passed', $words[0]);
		$this->assertSame('The legal term has run out. Decide on this request now.', $words[1]);
	}

	public function testAWooRequestNearingItsDeadlineNamesTheDaysLeft(): void {
		$words = (new DeadlineNotificationWording())->woo($this->text('woo_deadline_warning', ['daysRemaining' => 5]));

		$this->assertSame('A Woo request is nearing its deadline', $words[0]);
		$this->assertSame('Days left to decide: 5. Open the request.', $words[1]);
	}

	public function testAWooWarningWithoutDaysLeftAsksToPlanTheDecision(): void {
		$words = (new DeadlineNotificationWording())->woo($this->text('woo_deadline_warning', ['daysRemaining' => 0]));

		$this->assertSame(['A Woo request is nearing its deadline', 'Open the request and plan the decision.'], $words);
	}

	public function testAnExceededTermAndANearingTermReadDifferently(): void {
		$wording = new DeadlineNotificationWording();

		$this->assertSame('A case deadline has passed', $wording->term($this->text(Notifier::SUBJECT_TERM_EXCEEDED))[0]);
		$this->assertSame(
			['A case is nearing its deadline', 'Days left to decide: 3. Open the case.'],
			$wording->term($this->text('term_warning', ['daysRemaining' => '3']))
		);
	}

	public function testPermitWordingHasThreeLevels(): void {
		$wording = new DeadlineNotificationWording();
		$l = $this->l10n();

		$this->assertSame('A permit deadline has passed', $wording->permit(Notifier::SUBJECT_DSO_DEADLINE_OVERDUE, $l)[0]);
		$this->assertSame('A permit deadline is close', $wording->permit(Notifier::SUBJECT_DSO_DEADLINE_CRITICAL, $l)[0]);
		$this->assertSame(
			['A permit case is nearing its deadline', 'Open the case and plan the decision.'],
			$wording->permit('dso_deadline_warning', $l)
		);
	}
}
