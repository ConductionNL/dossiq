<?php

/**
 * Unit tests for the wording of the deadline notifications.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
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

/**
 * The subject and message of a deadline notification follow its kind and the days left.
 *
 * @covers \OCA\Dossiq\Notification\DeadlineNotificationWording
 *
 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
 */
class DeadlineNotificationWordingTest extends TestCase {

	/**
	 * A translator that returns the English text with its parameters filled in.
	 *
	 * @return IL10N
	 */
	private function translator(): IL10N {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return $l;
	}//end translator()

	/**
	 * The text of a notification.
	 *
	 * @param string               $subjectKey The notification's subject key.
	 * @param array<string, mixed> $parameters The notification's parameters.
	 *
	 * @return NotificationText
	 */
	private function text(string $subjectKey, array $parameters = []): NotificationText {
		$text = new NotificationText();
		$text->subjectKey = $subjectKey;
		$text->parameters = $parameters;
		$text->l = $this->translator();

		return $text;
	}//end text()

	/**
	 * A Woo request past its deadline says so and asks for a decision.
	 *
	 * @return void
	 */
	public function testAnOverdueWooRequest(): void {
		$this->assertSame(
			['A Woo deadline has passed', 'The legal term has run out. Decide on this request now.'],
			(new DeadlineNotificationWording())->woo($this->text(Notifier::SUBJECT_WOO_DEADLINE_OVERDUE, ['daysRemaining' => 3]))
		);
	}//end testAnOverdueWooRequest()

	/**
	 * A Woo request nearing its deadline names the days left, or asks to plan when none are given.
	 *
	 * @return void
	 */
	public function testAWooRequestNearingItsDeadline(): void {
		$wording = new DeadlineNotificationWording();

		$this->assertSame(
			['A Woo request is nearing its deadline', 'Days left to decide: 5. Open the request.'],
			$wording->woo($this->text('anything_else', ['daysRemaining' => '5']))
		);
		$this->assertSame(
			['A Woo request is nearing its deadline', 'Open the request and plan the decision.'],
			$wording->woo($this->text('anything_else'))
		);
	}//end testAWooRequestNearingItsDeadline()

	/**
	 * A case term that has run out says so; otherwise the days left are named, zero when absent.
	 *
	 * @return void
	 */
	public function testACaseTerm(): void {
		$wording = new DeadlineNotificationWording();

		$this->assertSame(
			['A case deadline has passed', 'The legal term has run out. Decide on this case now.'],
			$wording->term($this->text(Notifier::SUBJECT_TERM_EXCEEDED))
		);
		$this->assertSame(
			['A case is nearing its deadline', 'Days left to decide: 2. Open the case.'],
			$wording->term($this->text('term_nearing', ['daysRemaining' => 2]))
		);
		$this->assertSame(
			['A case is nearing its deadline', 'Days left to decide: 0. Open the case.'],
			$wording->term($this->text('term_nearing'))
		);
	}//end testACaseTerm()

	/**
	 * A permit case is worded for overdue, critical and nearing.
	 *
	 * @return void
	 */
	public function testAPermitCase(): void {
		$wording = new DeadlineNotificationWording();
		$l       = $this->translator();

		$this->assertSame(
			['A permit deadline has passed', 'The legal term has run out. Decide on this case now.'],
			$wording->permit(Notifier::SUBJECT_DSO_DEADLINE_OVERDUE, $l)
		);
		$this->assertSame(
			['A permit deadline is close', 'Little time is left. Open the case and decide.'],
			$wording->permit(Notifier::SUBJECT_DSO_DEADLINE_CRITICAL, $l)
		);
		$this->assertSame(
			['A permit case is nearing its deadline', 'Open the case and plan the decision.'],
			$wording->permit('dso_deadline_nearing', $l)
		);
	}//end testAPermitCase()
}//end class
