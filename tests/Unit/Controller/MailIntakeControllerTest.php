<?php

/**
 * Unit tests for the intake log endpoints.
 *
 * 🔴 THE REFUSAL IS THE FIRST TEST, BECAUSE THE LOG HOLDS THE ORIGINALS. Every
 * entry carries the raw source of a message somebody sent a gemeente, which is
 * personal data about a person who never agreed to the whole instance reading
 * it. So each endpoint asks `IntakePolicy::mayRunIntake()` BEFORE it reads
 * anything, and {@see self::testEveryEndpointRefusesAReaderWithoutTheIntakeRole}
 * sweeps them rather than asserting one: an endpoint added without the guard is
 * exactly the shape this catches.
 *
 * THE CORRECTION PATH IS ASSERTED ON BOTH HALVES. Marking a message as not junk
 * has to send it back through the pipeline AND record the correction; a version
 * that only amends the entry leaves a message classified wrongly and looks like
 * it worked, because the row changes either way.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use DateTime;
use OCA\Dossiq\Controller\MailIntakeController;
use OCA\Dossiq\Controller\Support\IntakeRoleGate;
use OCA\Dossiq\Controller\Support\IntakeLogView;
use OCA\Dossiq\Controller\Support\IntakeEntries;
use OCA\Dossiq\Controller\Support\IntakeFilingActs;
use OCA\Dossiq\Controller\Support\ForwardActs;
use OCA\Dossiq\Controller\Support\FilingChoices;
use OCA\Dossiq\Kernel\Contracts\FilingFollowUpsInterface;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\Email\BounceAction;
use OCA\Dossiq\Service\Email\Filters\FilterPipeline;
use OCA\Dossiq\Service\Email\InboundMailIntake;
use OCA\Dossiq\Service\Email\IntakeLog;
use OCA\Dossiq\Service\Email\IntakePolicy;
use OCA\Dossiq\Service\Email\JunkRules;
use OCA\Dossiq\Service\Email\MoveAction;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Covers the role guard, the log read, the release and the junk correction.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
#[CoversClass(\OCA\Dossiq\Controller\MailIntakeController::class)]
#[CoversClass(\OCA\Dossiq\Controller\ManualFiling::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\FilingChoices::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ForwardActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeEntries::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeFilingActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeLogView::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\Filters\FilterVerdict::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessage::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeRoleGate::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessageRow::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailAddress::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\MessagePreview::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SessionUid::class)]
final class MailIntakeControllerTest extends TestCase {

	/**
	 * The log.
	 *
	 * @var IntakeLog&MockObject
	 */
	private IntakeLog $log;

	/**
	 * Who may run intake.
	 *
	 * @var IntakePolicy&MockObject
	 */
	private IntakePolicy $policy;

	/**
	 * The intake path, for a released or corrected message.
	 *
	 * @var InboundMailIntake&MockObject
	 */
	private InboundMailIntake $intake;

	/**
	 * Whatever the last amend wrote.
	 *
	 * @var array<string, mixed>
	 */
	private array $amended = [];

	/**
	 * Whether this caller may read the case they picked.
	 *
	 * @var CaseAccessQuestion&MockObject
	 */
	private CaseAccessQuestion $caseAccessGuard;

	/**
	 * The Link to case dialog's choices.
	 *
	 * @var FilingFollowUpsInterface&MockObject
	 */
	private FilingFollowUpsInterface $followUps;

	/**
	 * Build collaborators for a caller who holds the intake role.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->followUps = $this->createMock(FilingFollowUpsInterface::class);
		$this->amended = [];

		// The per-case guard the `file-on-case` act needs
		// (inbound-messages-consume-integriq). Permissive by default so the
		// four older acts, which never ask it anything, keep passing unchanged.
		$this->caseAccessGuard = $this->getMockBuilder(CaseAccessQuestion::class)
			->disableOriginalConstructor()
			->onlyMethods(['allowsRead'])
			->getMock();
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);

		$this->log = $this->createMock(IntakeLog::class);
		$this->log->method('search')->willReturn([['sender' => 'aanvrager@voorbeeld.nl']]);
		$this->log->method('amend')->willReturnCallback(
			function (string $entryId, array $changes): bool {
				$this->amended = $changes;

				return true;
			}
		);

		$this->policy = $this->createMock(IntakePolicy::class);
		$this->policy->method('mayRunIntake')->willReturn(true);

		$this->intake = $this->createMock(InboundMailIntake::class);
		$this->intake->method('process')->willReturn(IntakeLog::OUTCOME_CASE);
		$this->intake->method('fileOnCase')->willReturn(IntakeLog::OUTCOME_CASE);
	}//end setUp()

	/**
	 * The controller, built from whatever the test configured.
	 *
	 * @return MailIntakeController The surface under test.
	 */
	private function controller(): MailIntakeController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('intaker');

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$pipeline = $this->createMock(FilterPipeline::class);
		$pipeline->method('declaredOrder')->willReturn(['blocked-sender', 'auto-reply']);

		$junkRules = $this->createMock(JunkRules::class);
		$junkRules->method('rules')->willReturn(
			[['name' => 'spam-header', 'description' => 'The mail server marked it as spam.']]
		);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-09-14T12:00:00+00:00'));

		return $this->wire(
			c: [
				'request' => $this->createMock(IRequest::class),
				'log' => $this->log,
				'policy' => $this->policy,
				'pipeline' => $pipeline,
				'junkRules' => $junkRules,
				'bounce' => $this->createMock(BounceAction::class),
				'move' => $this->createMock(MoveAction::class),
				'intake' => $this->intake,
				'userSession' => $session,
				'time' => $time,
				'caseAccessGuard' => $this->caseAccessGuard,
				'followUps' => $this->followUps,
			]
		);
	}//end controller()

	/**
	 * One stored entry, as the log answers it.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function entry(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'entry-1',
				'accountId' => 7,
				'mailbox' => 'INBOX',
				'uid' => 12,
				'mailMessageId' => '<1@voorbeeld.nl>',
				'sender' => 'aanvrager@voorbeeld.nl',
				'subject' => 'Bezwaar',
				'outcome' => IntakeLog::OUTCOME_QUARANTINED,
				'original' => "From: aanvrager@voorbeeld.nl\r\n\r\ntekst",
			],
			$overrides
		);
	}//end entry()

	/**
	 * 🔴 No endpoint answers a reader without the intake role.
	 *
	 * @return void
	 */
	public function testEveryEndpointRefusesAReaderWithoutTheIntakeRole(): void {
		$this->policy = $this->createMock(IntakePolicy::class);
		$this->policy->method('mayRunIntake')->willReturn(false);

		$this->log->expects(self::never())->method('search');
		$this->log->expects(self::never())->method('find');

		$controller = $this->controller();
		$responses = [
			'index' => $controller->index(),
			'show' => $controller->show(entryId: 'entry-1'),
			'release' => $controller->release(entryId: 'entry-1'),
			'junk' => $controller->junk(entryId: 'entry-1', junk: false),
			'bounce' => $controller->bounce(entryId: 'entry-1', address: 'info@elders.nl'),
			'move' => $controller->move(entryId: 'entry-1', target: 'Archief'),
			'fileOnCase' => $controller->fileOnCase(
				entryId: 'entry-1',
				caseId: 'case-114',
				reason: 'Hoort hier.'
			),
		];

		foreach ($responses as $name => $response) {
			self::assertSame(
				Http::STATUS_FORBIDDEN,
				$response->getStatus(),
				$name . ' must refuse a reader without the intake role.'
			);
		}
	}//end testEveryEndpointRefusesAReaderWithoutTheIntakeRole()

	/**
	 * The log answers its entries, the filter order and the readable rules.
	 *
	 * @return void
	 */
	public function testTheLogAnswersTheFilterOrderAndTheRules(): void {
		$body = $this->controller()->index()->getData();

		self::assertArrayHasKey('results', $body);
		self::assertSame(['blocked-sender', 'auto-reply'], $body['filterOrder']);
		self::assertSame('spam-header', $body['junkRules'][0]['name'], 'A junk rule is readable.');
	}//end testTheLogAnswersTheFilterOrderAndTheRules()

	/**
	 * Searching by sender narrows the read to that address.
	 *
	 * @return void
	 */
	public function testAReadIsNarrowedBySender(): void {
		$seen = [];
		$this->log = $this->createMock(IntakeLog::class);
		$this->log->method('search')->willReturnCallback(
			function (array $filters) use (&$seen): array {
				$seen = $filters;

				return [];
			}
		);

		$this->controller()->index(sender: 'Aanvrager <aanvrager@voorbeeld.nl>');

		self::assertSame('aanvrager@voorbeeld.nl', $seen['sender'], 'A display name is not part of the address.');
	}//end testAReadIsNarrowedBySender()

	/**
	 * An entry nothing holds is a 404, not an empty success.
	 *
	 * @return void
	 */
	public function testAMissingEntryIsNotFound(): void {
		$this->log->method('find')->willReturn(null);

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->show(entryId: 'gone')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->release(entryId: 'gone')->getStatus());
		self::assertSame(
			Http::STATUS_NOT_FOUND,
			$this->controller()->junk(entryId: 'gone', junk: false)->getStatus()
		);
	}//end testAMissingEntryIsNotFound()

	/**
	 * Releasing records who did it and when, and files the message.
	 *
	 * @return void
	 */
	public function testAReleasedMessageBecomesACaseAndTheReleaseIsRecorded(): void {
		$this->log->method('find')->willReturn($this->entry());
		$this->intake->expects(self::once())->method('fileOnCase');

		$response = $this->controller()->release(entryId: 'entry-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(IntakeLog::OUTCOME_RELEASED, $this->amended['outcome']);
		self::assertSame('intaker', $this->amended['releasedBy'], 'A release names the person who made it.');
		self::assertNotSame('', (string)$this->amended['releasedAt']);
	}//end testAReleasedMessageBecomesACaseAndTheReleaseIsRecorded()

	/**
	 * Only a held message can be released, so a filed one is refused.
	 *
	 * @return void
	 */
	public function testReleasingSomethingThatWasNeverHeldIsRefused(): void {
		$this->log->method('find')->willReturn($this->entry(['outcome' => IntakeLog::OUTCOME_CASE]));
		$this->intake->expects(self::never())->method('fileOnCase');

		self::assertSame(
			Http::STATUS_BAD_REQUEST,
			$this->controller()->release(entryId: 'entry-1')->getStatus()
		);
	}//end testReleasingSomethingThatWasNeverHeldIsRefused()

	/**
	 * 🔴 A correction re-runs the pipeline AND is written down.
	 *
	 * @return void
	 */
	public function testMarkingAMessageNotJunkSendsItBackThroughThePipeline(): void {
		$this->log->method('find')->willReturn($this->entry(['junkRule' => 'spam-header']));
		$this->intake->expects(self::once())->method('process');

		$response = $this->controller()->junk(entryId: 'entry-1', junk: false);

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('', $this->amended['junkRule'], 'The wrong verdict is cleared.');
		self::assertStringContainsString('intaker', (string)$this->amended['reason'], 'And who corrected it.');
	}//end testMarkingAMessageNotJunkSendsItBackThroughThePipeline()

	/**
	 * Marking a message junk by hand holds it and records the correction.
	 *
	 * @return void
	 */
	public function testMarkingAMessageJunkHoldsItAndNamesTheHand(): void {
		$this->log->method('find')->willReturn($this->entry(['outcome' => IntakeLog::OUTCOME_CASE]));
		$this->intake->expects(self::never())->method('process');

		$this->controller()->junk(entryId: 'entry-1', junk: true);

		self::assertSame(IntakeLog::OUTCOME_QUARANTINED, $this->amended['outcome']);
		self::assertStringContainsString('intaker', (string)$this->amended['junkRule'], 'The rule names the hand.');
	}//end testMarkingAMessageJunkHoldsItAndNamesTheHand()
	/**
	 * A caller without the intake role cannot file a message on a case.
	 *
	 * @return void
	 */
	public function testFileOnCaseRefusesACallerWithoutTheIntakeRole(): void {
		// A FRESH mock, not a second stub on the permissive one from setUp:
		// PHPUnit keeps the first `willReturn` for a method, so re-stubbing it
		// here would have left the caller allowed and the assertion would have
		// been about a 404 from a log that answers nothing.
		$this->policy = $this->createMock(IntakePolicy::class);
		$this->policy->method('mayRunIntake')->willReturn(false);
		$this->intake->expects($this->never())->method('fileOnCase');

		$response = $this->controller()->fileOnCase('entry-1', 'case-114', 'Verkeerd gematcht.');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testFileOnCaseRefusesACallerWithoutTheIntakeRole()

	/**
	 * A case this caller may not read is refused, and named.
	 *
	 * THE SECOND GUARD, and the one the intake role does not give. Without it
	 * anyone holding the intake role could file a message onto any case id
	 * they cared to guess, and the case would then show a citizen's message to
	 * a handler who may not read it.
	 *
	 * @return void
	 */
	public function testFileOnCaseRefusesACaseTheCallerMayNotRead(): void {
		$guard = $this->getMockBuilder(CaseAccessQuestion::class)
			->disableOriginalConstructor()
			->onlyMethods(['allowsRead'])
			->getMock();
		$guard->method('allowsRead')->willReturn(false);
		$this->caseAccessGuard = $guard;

		$this->intake->expects($this->never())->method('fileOnCase');

		$response = $this->controller()->fileOnCase('entry-1', 'case-200', 'Hoort hier.');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('case-200', $response->getData()['case']);
	}//end testFileOnCaseRefusesACaseTheCallerMayNotRead()

	/**
	 * A reason is required, because this act overrides the matcher.
	 *
	 * @return void
	 */
	public function testFileOnCaseRequiresAReason(): void {
		$this->intake->expects($this->never())->method('fileOnCase');

		$response = $this->controller()->fileOnCase('entry-1', 'case-114', '   ');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('reason_required', $response->getData()['message']);
	}//end testFileOnCaseRequiresAReason()

	/**
	 * A handler with both guards satisfied moves the message, and the entry
	 * names who did it, why, and where it was before.
	 *
	 * Without this arm a controller that refused everything would satisfy the
	 * three above.
	 *
	 * @return void
	 */
	public function testFileOnCaseMovesTheMessageAndRecordsTheOverride(): void {
		$this->log->method('find')->willReturn(
			$this->entry(['case' => 'case-090', 'outcome' => IntakeLog::OUTCOME_CASE])
		);
		$this->intake->expects($this->once())
			->method('fileOnCase')
			->willReturn('case-114');

		$response = $this->controller()->fileOnCase('entry-1', 'case-114', 'Hoort bij de dakkapel.');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('case-114', $response->getData()['case']);
		// WHERE IT WAS BEFORE is recorded too: a correction nobody can trace
		// back is a correction nobody can review.
		$this->assertSame('case-090', $response->getData()['previousCase']);
		$this->assertSame('case-114', $this->amended['case']);
		$this->assertSame('case-090', $this->amended['previousCase']);
		$this->assertSame('Hoort bij de dakkapel.', $this->amended['reason']);
		$this->assertSame('intaker', $this->amended['filedBy']);
	}//end testFileOnCaseMovesTheMessageAndRecordsTheOverride()

	/**
	 * The dialog's two choices run after the filing, each when chosen, and say what they did.
	 *
	 * @return void
	 */
	public function testFileOnCaseRunsTheChosenFollowUps(): void {
		$this->log->method('find')->willReturn(
			$this->entry(['sender' => 'henk@example.org', 'subject' => 'Vraag 2026-0206', 'original' => "From: Henk Bakker <henk@example.org>\r\n\r\nHallo"])
		);
		$this->intake->method('fileOnCase')->willReturn('case-114');
		$this->followUps->expects($this->once())
			->method('addSenderAsParty')
			->with('case-114', 'henk@example.org', 'Henk Bakker')
			->willReturn('added');
		$this->followUps->expects($this->once())
			->method('notifyHandler')
			->with('case-114', 'intaker', 'Henk Bakker', 'Vraag 2026-0206')
			->willReturn('notified');

		$data = $this->controller()->fileOnCase('entry-1', 'case-114', 'Het zaaknummer staat in het onderwerp', true, true)->getData();

		$this->assertSame('added', $data['party']);
		$this->assertSame('notified', $data['handler']);
	}//end testFileOnCaseRunsTheChosenFollowUps()

	/**
	 * A sender without a display name is named by address in the handler's notice, and only that choice runs.
	 *
	 * @return void
	 */
	public function testFileOnCaseNamesASenderWithoutANameByAddress(): void {
		$this->log->method('find')->willReturn(
			$this->entry(overrides: ['sender' => 'henk@example.org', 'subject' => 'Vraag', 'original' => "From: henk@example.org\r\n\r\nHallo"])
		);
		$this->intake->method('fileOnCase')->willReturn('case-114');
		$this->followUps->expects($this->never())->method('addSenderAsParty');
		$this->followUps->expects($this->once())
			->method('notifyHandler')
			->with('case-114', 'intaker', 'henk@example.org', 'Vraag')
			->willReturn('notified');

		$data = $this->controller()->fileOnCase('entry-1', 'case-114', 'Hoort hier.', false, true)->getData();

		$this->assertArrayNotHasKey(key: 'party', array: $data);
		$this->assertSame(expected: 'notified', actual: $data['handler']);
	}//end testFileOnCaseNamesASenderWithoutANameByAddress()

	/**
	 * Without the choices nothing else happens.
	 *
	 * @return void
	 */
	public function testFileOnCaseWithoutChoicesRunsNoFollowUp(): void {
		$this->log->method('find')->willReturn($this->entry([]));
		$this->intake->method('fileOnCase')->willReturn('case-114');
		$this->followUps->expects($this->never())->method('addSenderAsParty');
		$this->followUps->expects($this->never())->method('notifyHandler');

		$data = $this->controller()->fileOnCase('entry-1', 'case-114', 'Hoort hier.')->getData();

		$this->assertArrayNotHasKey('party', $data);
	}//end testFileOnCaseWithoutChoicesRunsNoFollowUp()

	/**
	 * Bounce and move answer 404 for a missing entry, and nothing is sent or moved.
	 *
	 * @return void
	 */
	public function testBounceAndMoveOfAMissingEntryAreNotFound(): void {
		$this->log->method('find')->willReturn(null);
		$this->log->expects(self::never())->method('amend');

		self::assertSame(
			['message' => 'not_found'],
			$this->controller()->bounce(entryId: 'gone', address: 'info@elders.nl')->getData()
		);
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->move(entryId: 'gone', target: 'Archief')->getStatus());
	}//end testBounceAndMoveOfAMissingEntryAreNotFound()

	/**
	 * Filing by hand needs a case, then a reason, then a session, then the entry.
	 *
	 * @return void
	 */
	public function testFileOnCaseChecksInOrder(): void {
		$this->intake->expects(self::never())->method('fileOnCase');
		$this->log->method('find')->willReturn(null);

		$noCase = $this->controller()->fileOnCase('entry-1', '  ', '');
		self::assertSame(Http::STATUS_BAD_REQUEST, $noCase->getStatus());
		self::assertSame(['message' => 'case_required'], $noCase->getData());

		$missing = $this->controller()->fileOnCase('gone', ' case-114 ', 'Hoort hier.');
		self::assertSame(Http::STATUS_NOT_FOUND, $missing->getStatus());
		self::assertSame(['message' => 'not_found'], $missing->getData());
	}//end testFileOnCaseChecksInOrder()

	/**
	 * Without a session, filing by hand answers 401 before the case guard is asked.
	 *
	 * @return void
	 */
	public function testFileOnCaseWithoutASessionIsUnauthenticated(): void {
		$guard = $this->getMockBuilder(CaseAccessQuestion::class)
			->disableOriginalConstructor()
			->onlyMethods(['allowsRead'])
			->getMock();
		$guard->expects(self::never())->method('allowsRead');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$time = $this->createMock(ITimeFactory::class);
		$controller = $this->wire(
			c: [
				'request' => $this->createMock(IRequest::class),
				'log' => $this->log,
				'policy' => $this->policy,
				'pipeline' => $this->createMock(FilterPipeline::class),
				'junkRules' => $this->createMock(JunkRules::class),
				'bounce' => $this->createMock(BounceAction::class),
				'move' => $this->createMock(MoveAction::class),
				'intake' => $this->intake,
				'userSession' => $session,
				'time' => $time,
				'caseAccessGuard' => $guard,
				'followUps' => $this->createMock(FilingFollowUpsInterface::class),
			]
		);

		$response = $controller->fileOnCase('entry-1', 'case-114', 'Hoort hier.');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		self::assertSame(['message' => 'unauthenticated'], $response->getData());
	}//end testFileOnCaseWithoutASessionIsUnauthenticated()

	/**
	 * The filed message's full log amendment and answer.
	 *
	 * @return void
	 */
	public function testFileOnCaseAmendsTheEntryExactly(): void {
		$this->log->method('find')->willReturn($this->entry(['outcome' => IntakeLog::OUTCOME_CASE]));
		$this->intake->expects(self::once())->method('fileOnCase')
			->with(self::anything(), self::anything(), self::anything(), 'case-114')
			->willReturn('case');

		$response = $this->controller()->fileOnCase('entry-1', ' case-114 ', 'Hoort hier.');

		self::assertSame(['filed' => true, 'case' => 'case-114', 'previousCase' => '', 'outcome' => 'case'], $response->getData());
		self::assertSame(
			[
				'outcome' => IntakeLog::OUTCOME_CASE,
				'case' => 'case-114',
				'reason' => 'Hoort hier.',
				'filedBy' => 'intaker',
				'filedAt' => '2026-09-14T12:00:00+00:00',
				'previousCase' => '',
			],
			$this->amended
		);
	}//end testFileOnCaseAmendsTheEntryExactly()

	/**
	 * A message waiting in the mailbox, filed on a case, stops being a mailbox message.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 *
	 * @return void
	 */
	public function testAMailboxMessageFiledOnACaseLeavesTheMailbox(): void {
		$this->log->method('find')->willReturn($this->entry(['outcome' => IntakeLog::OUTCOME_INBOX, 'case' => '']));
		$this->intake->expects(self::once())->method('fileOnCase')
			->with(self::anything(), self::anything(), self::anything(), 'ZAAK-2026-000142')
			->willReturn(IntakeLog::OUTCOME_CASE);

		$response = $this->controller()->fileOnCase('entry-1', 'ZAAK-2026-000142', 'Quotes no case, belongs here.');

		self::assertSame(IntakeLog::OUTCOME_CASE, $response->getData()['outcome']);
		self::assertSame('ZAAK-2026-000142', $response->getData()['case']);
		self::assertSame(IntakeLog::OUTCOME_CASE, $this->amended['outcome']);
		self::assertSame('ZAAK-2026-000142', $this->amended['case']);
	}//end testAMailboxMessageFiledOnACaseLeavesTheMailbox()

	/**
	 * The controller over the old collaborators, its helpers built from them.
	 *
	 * @param array<string, mixed> $c The request, log, policy, pipeline, junkRules, bounce, move, intake,
	 *                                userSession, time, caseAccessGuard and followUps.
	 *
	 * @return MailIntakeController
	 */
	private function wire(array $c): MailIntakeController {
		$entries = new IntakeEntries(
			log: $c['log'],
			roleGate: new IntakeRoleGate(userSession: $c['userSession'], policy: $c['policy']),
			userSession: $c['userSession'],
			caseAccessGuard: $c['caseAccessGuard'],
		);

		return new MailIntakeController(
			request: $c['request'],
			entries: $entries,
			logView: new IntakeLogView(log: $c['log'], pipeline: $c['pipeline'], junkRules: $c['junkRules']),
			filing: new IntakeFilingActs(entries: $entries, intake: $c['intake'], time: $c['time']),
			forward: new ForwardActs(entries: $entries, bounce: $c['bounce'], move: $c['move']),
			choices: new FilingChoices(followUps: $c['followUps']),
		);
	}//end wire()
}//end class
