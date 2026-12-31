<?php

/**
 * Unit tests for IntakeFilingActs: the release, the not-junk correction and a filing by hand.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use DateTime;
use OCA\Dossiq\Controller\ManualFiling;
use OCA\Dossiq\Controller\Support\IntakeEntries;
use OCA\Dossiq\Controller\Support\IntakeFilingActs;
use OCA\Dossiq\Controller\Support\IntakeRoleGate;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\InboundMailIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\IntakePolicyInterface;
use OCA\Dossiq\Service\Email\Filters\FilterVerdict;
use OCA\Dossiq\Service\Email\InboundMessage;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What a release, a not-junk correction and a filing by hand send through the intake and write in the log.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\IntakeFilingActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeEntries::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeRoleGate::class)]
#[UsesClass(\OCA\Dossiq\Controller\ManualFiling::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\Filters\FilterVerdict::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessage::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessageRow::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SessionUid::class)]
final class IntakeFilingActsFilingTest extends TestCase {

	/**
	 * Log amendments: [entryId, changes].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $amended = [];

	/**
	 * Intake calls: [method, message, verdict, results, caseId].
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $intakeCalls = [];

	/**
	 * A quarantined log entry.
	 *
	 * @var array<string, mixed>
	 */
	private const ENTRY = [
		'outcome' => 'quarantined', 'case' => 'case-old', 'accountId' => 2, 'mailbox' => 'INBOX', 'uid' => 77,
		'mailMessageId' => '<m1@example.nl>', 'subject' => 'Bezwaar', 'sender' => 'anna@example.nl', 'recipient' => 'zaken@gemeente.nl',
		'sentAt' => '2026-12-01T10:00:00+00:00', 'original' => 'RAW', 'spfResult' => 'fail', 'dkimResult' => 'pass', 'dmarcResult' => 'fail', 'threadingResult' => 'subject',
	];

	/**
	 * The acts over a log that records amendments, an intake that records calls, and a fixed clock.
	 *
	 * @return IntakeFilingActs
	 */
	private function acts(): IntakeFilingActs {
		$log = $this->createMock(IntakeLogInterface::class);
		$log->method('amend')->willReturnCallback(
			function (string $entryId, array $changes): bool {
				$this->amended[] = [$entryId, $changes];
				return true;
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('intaker');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createMock(IntakePolicyInterface::class);
		$policy->method('mayRunIntake')->willReturn(true);
		$entries = new IntakeEntries(
			log: $log,
			roleGate: new IntakeRoleGate(userSession: $session, policy: $policy),
			userSession: $session,
			caseAccessGuard: $this->createMock(CaseAccessQuestionInterface::class),
		);

		$intake = $this->createMock(InboundMailIntakeInterface::class);
		$intake->method('fileOnCase')->willReturnCallback(
			function (InboundMessage $message, FilterVerdict $verdict, array $results, string $caseId): string {
				$this->intakeCalls[] = ['fileOnCase', $message, $verdict, $results, $caseId];
				return 'case';
			}
		);
		$intake->method('process')->willReturnCallback(
			function (InboundMessage $message): string {
				$this->intakeCalls[] = ['process', $message];
				return 'inbox';
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-07T10:15:00+00:00'));

		return new IntakeFilingActs(entries: $entries, intake: $intake, time: $time);
	}//end acts()

	/**
	 * A quarantined message is filed on its case as accepted by "release", with its results, and marked released by the caller.
	 *
	 * @return void
	 */
	public function testAReleaseFilesTheMessageAndMarksItReleased(): void {
		$response = $this->acts()->release(entryId: 'e-1', entry: self::ENTRY);

		self::assertSame(['released' => true, 'outcome' => 'case'], $response->getData());
		[$method, $message, $verdict, $results, $caseId] = $this->intakeCalls[0];
		self::assertSame(['fileOnCase', 'case-old'], [$method, $caseId]);
		self::assertSame([2, 'INBOX', 77, '<m1@example.nl>', 'anna@example.nl', 'RAW'], [$message->accountId, $message->mailbox, $message->uid, $message->messageId, $message->from, $message->source]);
		self::assertSame(['accept', 'release'], [$verdict->outcome, $verdict->filterName]);
		self::assertStringContainsString('Released by hand', $verdict->reason);
		self::assertSame(['spf' => 'fail', 'dkim' => 'pass', 'dmarc' => 'fail', 'threading' => 'subject'], $results);
		self::assertSame([['e-1', ['outcome' => 'released', 'releasedBy' => 'intaker', 'releasedAt' => '2026-12-07T10:15:00+00:00']]], $this->amended);
	}//end testAReleaseFilesTheMessageAndMarksItReleased()

	/**
	 * A message that is not quarantined is not released, and nothing is filed or written.
	 *
	 * @return void
	 */
	public function testOnlyAQuarantinedMessageIsReleased(): void {
		$response = $this->acts()->release(entryId: 'e-1', entry: ['outcome' => 'released'] + self::ENTRY);

		self::assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'not_quarantined']], [$response->getStatus(), $response->getData()]);
		self::assertSame([[], []], [$this->intakeCalls, $this->amended]);
	}//end testOnlyAQuarantinedMessageIsReleased()

	/**
	 * Not junk: the message goes back through the whole pipeline and the junk rule is cleared, naming the corrector.
	 *
	 * @return void
	 */
	public function testNotJunkSendsTheMessageBackThroughThePipeline(): void {
		$response = $this->acts()->markNotJunk(entryId: 'e-2', entry: self::ENTRY);

		self::assertSame(['junk' => false, 'outcome' => 'inbox'], $response->getData());
		self::assertSame('process', $this->intakeCalls[0][0]);
		self::assertSame('Bezwaar', $this->intakeCalls[0][1]->subject);
		self::assertSame([['e-2', ['junkRule' => '', 'reason' => 'Marked as not junk by intaker and sent back through the pipeline.']]], $this->amended);
	}//end testNotJunkSendsTheMessageBackThroughThePipeline()

	/**
	 * A filing by hand files on the chosen case with its reason, and records the case, the reason, who, when and the previous case.
	 *
	 * @return void
	 */
	public function testAFilingByHandRecordsThePreviousCase(): void {
		$filing = new ManualFiling();
		$filing->entryId = 'e-3';
		$filing->entry = ['case' => ' case-old '] + self::ENTRY;
		$filing->caseId = 'case-new';
		$filing->reason = 'Hoort bij het bezwaar';

		$response = $this->acts()->fileByHand(filing: $filing);

		self::assertSame(['filed' => true, 'case' => 'case-new', 'previousCase' => 'case-old', 'outcome' => 'case'], $response->getData());
		[, , $verdict, , $caseId] = $this->intakeCalls[0];
		self::assertSame(['case-new', 'accept', 'file-on-case', 'Hoort bij het bezwaar'], [$caseId, $verdict->outcome, $verdict->filterName, $verdict->reason]);
		self::assertSame(
			[['e-3', ['outcome' => 'case', 'case' => 'case-new', 'reason' => 'Hoort bij het bezwaar', 'filedBy' => 'intaker', 'filedAt' => '2026-12-07T10:15:00+00:00', 'previousCase' => 'case-old']]],
			$this->amended
		);
	}//end testAFilingByHandRecordsThePreviousCase()
}//end class
