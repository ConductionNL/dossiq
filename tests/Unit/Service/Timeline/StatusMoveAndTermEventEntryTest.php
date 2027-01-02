<?php

/**
 * The status-move and term-event writers, on their own.
 *
 * The suite next door drives both writers through the stores that call them.
 * These tests hand each writer its input directly, so the branches a store
 * never reaches are held too: a move without a case, a first status, a status
 * whose name cannot be read, and a term event without a rationale.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-history-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Timeline;

use DateTimeImmutable;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Timeline\StatusMoveEntry;
use OCA\Dossiq\Service\Timeline\TermEventEntry;
use OCA\Dossiq\Service\Transitions\StatusTypeLookup;
use OCA\Dossiq\Service\Transitions\TransitionAsk;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for StatusMoveEntry and TermEventEntry, called directly.
 *
 * @covers \OCA\Dossiq\Service\Timeline\StatusMoveEntry
 * @covers \OCA\Dossiq\Service\Timeline\TermEventEntry
 * @uses \OCA\Dossiq\Service\Timeline\StatusDisplayName
 * @uses \OCA\Dossiq\Service\Timeline\TermEventLine
 */
class StatusMoveAndTermEventEntryTest extends TestCase {

	/**
	 * The mocked timeline seam.
	 *
	 * @var CaseTimeline|MockObject
	 */
	private CaseTimeline $timeline;

	/**
	 * The mocked status lookup.
	 *
	 * @var StatusTypeLookup|MockObject
	 */
	private StatusTypeLookup $statuses;

	/**
	 * Every call the seam received, as named keys.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $calls = [];

	/**
	 * Arm the seam so every call is captured.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->calls = [];
		$this->timeline = $this->createMock(CaseTimeline::class);
		$this->timeline->method('record')->willReturnCallback(
			function (
				string $caseId,
				string $kind,
				string $message,
					array $options = [],
			): string {
					$fields         = $options['fields'] ?? [];
					$visibility     = $options['visibility'] ?? 'internal';
					$relatedCaseIds = $options['relatedCaseIds'] ?? [];
				$this->calls[] = compact('caseId', 'kind', 'message', 'fields', 'visibility', 'relatedCaseIds');

				return 'entry-1';
			}
		);
		$this->statuses = $this->createMock(StatusTypeLookup::class);
		$this->statuses->method('announcedLabelOf')->willReturn('');
	}//end setUp()

	/**
	 * Build the status writer.
	 *
	 * @param string|null $sessionUid The signed-in user, null for nobody.
	 *
	 * @return StatusMoveEntry The writer under test.
	 */
	private function statusEntry(?string $sessionUid = null): StatusMoveEntry {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($sessionUid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($sessionUid);
		}

		$session->method('getUser')->willReturn($user);

		return new StatusMoveEntry(timeline: $this->timeline, statuses: $this->statuses, userSession: $session);
	}//end statusEntry()

	/**
	 * A move without a case or without a target status writes nothing, and
	 * asks the lookup nothing either.
	 *
	 * @return void
	 */
	public function testAMoveWithoutACaseOrTargetWritesNothing(): void {
		$this->statuses->expects($this->never())->method('nameFor');
		$entry = $this->statusEntry();

		$entry->record(move: ['caseId' => '', 'toStatus' => 'st-b', 'fromStatus' => 'st-a', 'label' => 'Door', 'comment' => null], record: []);
		$entry->record(move: ['caseId' => 'case-1', 'toStatus' => '', 'fromStatus' => 'st-a', 'label' => 'Door', 'comment' => null], record: []);

		self::assertSame([], $this->calls);
	}//end testAMoveWithoutACaseOrTargetWritesNothing()

	/**
	 * A first status is "set", not "changed", and names only the status entered.
	 *
	 * @return void
	 */
	public function testAFirstStatusIsSetRatherThanChanged(): void {
		$this->statuses->method('nameFor')->willReturnMap([['st-intake', 'Intake']]);

		$this->statusEntry()->record(
			move: [
				'caseId' => 'case-1',
				'toStatus' => 'st-intake',
				'fromStatus' => '',
				'label' => 'Start',
				'comment' => null,
			],
			record: ['@self' => ['id' => 'record-9']],
		);

		self::assertCount(1, $this->calls);
		self::assertSame('Status gezet op Intake', $this->calls[0]['message']);
		self::assertSame('', $this->calls[0]['fields']['from']);
		self::assertSame('', $this->calls[0]['fields']['explanation']);
		self::assertSame('record-9', $this->calls[0]['fields']['statusRecordId']);
		self::assertSame(CaseTimeline::INTERNAL, $this->calls[0]['visibility']);
	}//end testAFirstStatusIsSetRatherThanChanged()

	/**
	 * A move whose record says it went through the assistant names that on the
	 * handler's line and in its fields; a move by hand has no via.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	public function testAMoveThroughTheAssistantIsMarkedOnTheHandlersLine(): void {
		$this->statuses->method('nameFor')->willReturnMap([['st-new', 'Nieuw'], ['st-busy', 'In behandeling']]);

		$this->statusEntry()->record(
			move: [
				'caseId' => 'case-1',
				'toStatus' => 'st-busy',
				'fromStatus' => 'st-new',
				'label' => 'Oppakken',
				'comment' => null,
				'actor' => 'henk',
			],
			record: ['id' => 'record-1', 'via' => TransitionAsk::VIA_ASSISTANT],
		);
		$this->statusEntry()->record(
			move: [
				'caseId' => 'case-1',
				'toStatus' => 'st-busy',
				'fromStatus' => 'st-new',
				'label' => 'Oppakken',
				'comment' => null,
				'actor' => 'henk',
			],
			record: ['id' => 'record-2'],
		);

		self::assertSame(
			expected: 'Status gewijzigd van Nieuw naar In behandeling (via de assistent)',
			actual: $this->calls[0]['message']
		);
		self::assertSame(expected: 'henk', actual: $this->calls[0]['fields']['actor']);
		self::assertSame(expected: 'assistant', actual: $this->calls[0]['fields']['via']);
		self::assertSame(expected: 'Status gewijzigd van Nieuw naar In behandeling', actual: $this->calls[1]['message']);
		self::assertArrayNotHasKey(key: 'via', array: $this->calls[1]['fields']);
	}//end testAMoveThroughTheAssistantIsMarkedOnTheHandlersLine()

	/**
	 * A public status line reads its public words only, also when the move went through the assistant.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	public function testAPublicLineThroughTheAssistantKeepsItsPublicWords(): void {
		$statuses = $this->createMock(StatusTypeLookup::class);
		$statuses->method('announcedLabelOf')->willReturn('In behandeling');
		$this->statuses = $statuses;

		$this->statusEntry()->record(
			move: [
				'caseId' => 'case-1',
				'toStatus' => 'st-busy',
				'fromStatus' => '',
				'label' => 'Oppakken',
				'comment' => null,
				'actor' => 'henk',
			],
			record: ['id' => 'record-1', 'via' => TransitionAsk::VIA_ASSISTANT],
		);

		self::assertSame(expected: 'Status: In behandeling', actual: $this->calls[0]['message']);
		self::assertSame(expected: 'assistant', actual: $this->calls[0]['fields']['via']);
		self::assertSame(expected: CaseTimeline::PUBLIC_ENTRY, actual: $this->calls[0]['visibility']);
	}//end testAPublicLineThroughTheAssistantKeepsItsPublicWords()

	/**
	 * A status whose name cannot be read, or reads blank, is named by its id,
	 * so the sentence never ends in nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrBlankStatusNameFallsBackToItsId(): void {
		$this->statuses->method('nameFor')->willReturnCallback(
			static function (string $statusTypeId): string {
				if ($statusTypeId === 'st-a') {
					throw new RuntimeException('the status type is gone');
				}

				return '   ';
			}
		);

		$this->statusEntry()->record(
			move: [
				'caseId' => 'case-1',
				'toStatus' => 'st-b',
				'fromStatus' => 'st-a',
				'label' => 'Door',
				'comment' => 'Klaar',
			],
			record: ['id' => 'record-1'],
		);

		self::assertSame('Status gewijzigd van st-a naar st-b', $this->calls[0]['message']);
		self::assertSame('record-1', $this->calls[0]['fields']['statusRecordId']);
	}//end testAnUnreadableOrBlankStatusNameFallsBackToItsId()

	/**
	 * The caller's actor wins, trimmed; without one the session user is the
	 * actor, and with nobody signed in the actor is ''.
	 *
	 * @return void
	 */
	public function testTheActorIsTheCallersThenTheSessionsThenNobody(): void {
		$this->statuses->method('nameFor')->willReturn('Naam');

		$this->statusEntry(sessionUid: 'session-user')->record(
			move: [
				'caseId' => 'case-1',
				'toStatus' => 'st-b',
				'fromStatus' => 'st-a',
				'label' => 'Door',
				'comment' => null,
				'actor' => '  named-user  ',
			],
			record: [],
		);
		$this->statusEntry(sessionUid: 'session-user')->record(
			move: [
				'caseId' => 'case-1',
				'toStatus' => 'st-b',
				'fromStatus' => 'st-a',
				'label' => 'Door',
				'comment' => null,
			],
			record: [],
		);
		$this->statusEntry()->record(
			move: [
				'caseId' => 'case-1',
				'toStatus' => 'st-b',
				'fromStatus' => 'st-a',
				'label' => 'Door',
				'comment' => null,
			],
			record: [],
		);

		self::assertSame('named-user', $this->calls[0]['fields']['actor']);
		self::assertSame('session-user', $this->calls[1]['fields']['actor']);
		self::assertSame('', $this->calls[2]['fields']['actor']);
		self::assertSame('', $this->calls[2]['fields']['statusRecordId']);
	}//end testTheActorIsTheCallersThenTheSessionsThenNobody()

	/**
	 * A term event without a rationale reads the default sentence, and its
	 * fields fall back to the calculated end and the statutory term.
	 *
	 * @return void
	 */
	public function testATermEventWithoutARationaleReadsTheDefaultSentence(): void {
		(new TermEventEntry(timeline: $this->timeline))->recordEvent(
			instance: ['case' => ' case-1 ', 'endDateCalculated' => '2026-12-01', 'id' => 'term-1'],
			event: ['type' => 'pause-expired', 'basis' => 'Awb 4:15', 'rationale' => '   ', 'moment' => new DateTimeImmutable('2026-11-01T10:00:00+00:00')],
		);

		self::assertCount(1, $this->calls);
		self::assertSame('case-1', $this->calls[0]['caseId']);
		self::assertSame('termijngebeurtenis', $this->calls[0]['kind']);
		self::assertSame('Termijngebeurtenis vastgelegd', $this->calls[0]['message']);
		self::assertSame(
			[
				'event' => 'pause-expired',
				'term' => 'statutory',
				'occurredAt' => '2026-11-01T10:00:00+00:00',
				'dueAt' => '2026-12-01',
				'startedAt' => '',
				'basis' => 'Awb 4:15',
				'termijnId' => 'term-1',
				'messageKey' => 'Deadline event recorded',
				'messageVars' => [],
			],
			$this->calls[0]['fields']
		);
		self::assertSame(CaseTimeline::INTERNAL, $this->calls[0]['visibility']);
	}//end testATermEventWithoutARationaleReadsTheDefaultSentence()

	/**
	 * A fixed sentence carries its source text, so the history reads it in the reader's language.
	 *
	 * @return void
	 */
	public function testAFixedSentenceCarriesItsTranslatableSource(): void {
		(new TermEventEntry(timeline: $this->timeline))->recordEvent(
			instance: ['case' => 'case-1'],
			event: ['type' => 'start', 'basis' => 'Awb 4:13', 'rationale' => 'Termijn gestart bij zaak-aanmaak', 'moment' => null],
		);

		self::assertSame('Termijn gestart bij zaak-aanmaak', $this->calls[0]['message']);
		self::assertSame('Deadline started when the case was created', $this->calls[0]['fields']['messageKey']);
	}//end testAFixedSentenceCarriesItsTranslatableSource()

	/**
	 * A start with a due date keys the sentence and passes the date; a sentence naming a case gets no key.
	 *
	 * @return void
	 */
	public function testAStartNamesItsDueDateAndAFreeSentenceHasNoKey(): void {
		$entry = new TermEventEntry(timeline: $this->timeline);
		$entry->recordStart(instance: ['case' => 'case-1', 'kind' => 'statutory', 'endDateCurrent' => '2027-01-04']);
		$entry->recordEvent(
			instance: ['case' => 'case-1'],
			event: ['type' => 'closed', 'basis' => '', 'rationale' => 'Termijn voltooid: zaak samengevoegd met c-2', 'moment' => null],
		);

		self::assertSame('Wettelijke termijn gestart, uiterlijk 2027-01-04', $this->calls[0]['message']);
		self::assertSame('Statutory deadline started, due {date}', $this->calls[0]['fields']['messageKey']);
		self::assertSame(['date' => '2027-01-04'], $this->calls[0]['fields']['messageVars']);
		self::assertArrayNotHasKey('messageKey', $this->calls[1]['fields']);
	}//end testAStartNamesItsDueDateAndAFreeSentenceHasNoKey()

	/**
	 * A free sentence that happens to end in the due date gets no key either.
	 *
	 * @return void
	 */
	public function testAFreeSentenceEndingInTheDueDateHasNoKey(): void {
		$entry = new TermEventEntry(timeline: $this->timeline);
		$entry->recordEvent(
			instance: ['case' => 'case-1', 'endDateCurrent' => '2027-01-04'],
			event: ['type' => 'verlengd', 'basis' => '', 'rationale' => 'Verlengd op verzoek van de aanvrager, uiterlijk 2027-01-04', 'moment' => null],
		);

		self::assertSame('Verlengd op verzoek van de aanvrager, uiterlijk 2027-01-04', $this->calls[0]['message']);
		self::assertArrayNotHasKey('messageKey', $this->calls[0]['fields']);
	}//end testAFreeSentenceEndingInTheDueDateHasNoKey()

	/**
	 * A handler's resume keys its days and reason, one day in the singular (CM-17b).
	 *
	 * @return void
	 */
	public function testAResumeKeysItsDaysAndReason(): void {
		$entry = new TermEventEntry(timeline: $this->timeline);
		$entry->recordEvent(
			instance: ['case' => 'case-1'],
			event: ['type' => 'hervat', 'basis' => 'AWB 4:15', 'rationale' => 'Termijn hervat na 10 dagen opschorting: Stukken binnen', 'moment' => null],
		);
		$entry->recordEvent(
			instance: ['case' => 'case-1'],
			event: ['type' => 'hervat', 'basis' => 'AWB 4:15', 'rationale' => 'Termijn hervat na 1 dag opschorting: Stukken binnen', 'moment' => null],
		);

		self::assertSame('The deadline runs again after {days} days suspended: {reason}', $this->calls[0]['fields']['messageKey']);
		self::assertSame(['days' => '10', 'reason' => 'Stukken binnen'], $this->calls[0]['fields']['messageVars']);
		self::assertSame('The deadline runs again after 1 day suspended: {reason}', $this->calls[1]['fields']['messageKey']);
	}//end testAResumeKeysItsDaysAndReason()

	/**
	 * A term event on an instance that names no case writes nothing.
	 *
	 * @return void
	 */
	public function testATermEventWithoutACaseWritesNothing(): void {
		(new TermEventEntry(timeline: $this->timeline))->recordEvent(
			instance: ['case' => '  '],
			event: ['type' => 'pause-expired', 'basis' => '', 'rationale' => 'Gepauzeerd', 'moment' => null],
		);

		self::assertSame([], $this->calls);
	}//end testATermEventWithoutACaseWritesNothing()
}//end class
