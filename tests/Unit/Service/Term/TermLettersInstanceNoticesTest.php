<?php

/**
 * TermLetters: the status-change and decision instance texts.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\TermLetters;
use OCA\Dossiq\Service\TermNotificationService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The two instance texts render from their shipped rows.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Term\TermLetters::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermLetter::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\NoticeTemplates::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LetterDays::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReadableDay::class)]
final class TermLettersInstanceNoticesTest extends TestCase {

	/**
	 * The status-change text names the case number, the subject and the new status.
	 *
	 * @return void
	 */
	public function testTheStatusChangeText(): void {
		$letter = (new TermLetters())->render(
			type: 'status-changed',
			instance: [],
			context: ['case' => '2026-0110', 'subject' => 'een dakkapel', 'status' => 'In behandeling']
		);

		$this->assertSame(expected: 'Uw zaak 2026-0110 heeft een nieuwe status', actual: $letter['subject']);
		$this->assertStringContainsString(
			needle: 'Uw zaak 2026-0110 over een dakkapel heeft een nieuwe status: In behandeling.',
			haystack: $letter['body']
		);
	}//end testTheStatusChangeText()

	/**
	 * Without a subject or status the text still reads, in English when asked.
	 *
	 * @return void
	 */
	public function testTheStatusChangeTextWithoutOptionalValues(): void {
		$letter = (new TermLetters())->render(type: 'status-changed', instance: [], context: ['case' => '2026-0110', 'locale' => 'en']);

		$this->assertSame(expected: 'Your case 2026-0110 has a new status', actual: $letter['subject']);
		$this->assertStringContainsString(needle: 'Your case 2026-0110 has a new status: –.', haystack: $letter['body']);
	}//end testTheStatusChangeTextWithoutOptionalValues()

	/**
	 * The decision text names the case number and points at the portal.
	 *
	 * @return void
	 */
	public function testTheDecisionText(): void {
		$letter = (new TermLetters())->render(type: 'decision-made', instance: [], context: ['case' => '2026-0110']);

		$this->assertSame(expected: 'Er is een besluit genomen over zaak 2026-0110', actual: $letter['subject']);
		$this->assertStringContainsString(needle: 'Er is een besluit genomen over uw zaak 2026-0110.', haystack: $letter['body']);
	}//end testTheDecisionText()

	/**
	 * The notification service accepts both as templates.
	 *
	 * @return void
	 */
	public function testBothAreKnownTemplates(): void {
		$this->assertContains(needle: 'status-changed', haystack: TermNotificationService::TEMPLATES);
		$this->assertContains(needle: 'decision-made', haystack: TermNotificationService::TEMPLATES);
	}//end testBothAreKnownTemplates()
}//end class
