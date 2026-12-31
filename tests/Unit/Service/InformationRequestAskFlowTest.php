<?php

/**
 * What one request for information hands each collaborator, in order.
 *
 * Pins the letter's arguments, the suspension's arguments, the recorded event
 * and the log lines of InformationRequestService::ask, on both the sent and the
 * failed path, so a restructuring of the method cannot change any of them.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Tests\Support\TermEventArgs;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DeadlinePauseService;
use OCA\Dossiq\Service\InformationRequestService;
use OCA\Dossiq\Service\TermNotificationService;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermKind;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The calls one request for information makes.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\InformationRequestService::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\InformationRequestRun::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class InformationRequestAskFlowTest extends TestCase {
	use BindsTermFixtures;

	/**
	 * Every call the collaborators saw, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * Whether the letter fails.
	 *
	 * @var boolean
	 */
	private bool $sendFails = false;

	/**
	 * Whether the pause check refuses.
	 *
	 * @var boolean
	 */
	private bool $pauseRefused = false;

	/**
	 * Every pause check, as [instance, days, reason].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $checks = [];

	/**
	 * The case row each send was handed, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $requesters = [];

	/**
	 * A sent request: the letter, then the pause, then the event, then the log.
	 *
	 * @return void
	 */
	public function testASentRequestHandsEachCollaboratorItsPart(): void {
		$result = $this->service()->ask(
			request: [
				'caseId' => 'c1',
				'items' => [' Bankafschrift ', ''],
				'recipient' => 'burger1',
				'durationDays' => 0,
				'rationale' => 'Stukken ontbreken',
				'pauseReason' => 'missing-documents',
			],
		);

		self::assertSame(['send', 'pause', 'event', 'log'], array_map(static fn (array $call): string => $call[0], $this->calls));
		self::assertSame(['send', InformationRequestService::TEMPLATE, 't1', 'burger1', ['items' => ['Bankafschrift'], 'pauseDeadline' => '2026-09-29', 'case' => 'c1']], $this->calls[0]);
		self::assertSame(['pause', 't1', 1, 'Stukken ontbreken (Awb 4:5)', 'missing-documents'], $this->calls[1]);
		self::assertSame(['event', 't1', InformationRequestService::EVENT_REQUESTED, 'Awb 4:5', 'Stukken ontbreken', 1, ['Bankafschrift']], array_slice($this->calls[2], 0, 7));
		self::assertSame(['log', 'info', 'Dossiq term: the applicant was asked and the term was suspended in one act', ['case' => 'c1', 'instance' => 't1', 'items' => 1]], $this->calls[3]);
		self::assertSame(
			['sent' => true, 'suspended' => true, 'instance' => ['id' => 't1', 'status' => 'paused'], 'record' => ['recorded' => InformationRequestService::EVENT_REQUESTED], 'error' => ''],
			$result
		);
	}//end testASentRequestHandsEachCollaboratorItsPart()

	/**
	 * The case row the caller read goes to the sender, so the letter is offered
	 * to the requester's portal inbox, digital post and paper too; a caller
	 * that has none sends on the case id alone, as before.
	 *
	 * @return void
	 */
	public function testTheCaseRowReachesTheSender(): void {
		$row = ['id' => 'c1', 'portalSubject' => 'person:bsn-hash-1'];
		$this->service()->ask(request: ['caseId' => 'c1', 'items' => ['Bankafschrift'], 'recipient' => '', 'durationDays' => 14, 'case' => $row]);
		$this->service()->ask(request: ['caseId' => 'c1', 'items' => ['Bankafschrift'], 'recipient' => 'burger1', 'durationDays' => 14]);

		self::assertSame([$row, []], $this->requesters);
	}//end testTheCaseRowReachesTheSender()

	/**
	 * A request without a rationale is suspended for the standard reason.
	 *
	 * @return void
	 */
	public function testARequestWithoutRationaleUsesTheStandardReason(): void {
		$this->service()->ask(request: ['caseId' => 'c1', 'items' => ['Bankafschrift'], 'recipient' => 'burger1', 'durationDays' => 21]);

		self::assertSame(['pause', 't1', 21, 'Aanvulling gevraagd (Awb 4:5)', ''], $this->calls[1]);
		self::assertSame('Aanvulling gevraagd', $this->calls[2][4]);
		self::assertSame(21, $this->calls[2][5]);
	}//end testARequestWithoutRationaleUsesTheStandardReason()

	/**
	 * A failed letter records the failure, logs a warning and reports why.
	 *
	 * @return void
	 */
	public function testAFailedLetterIsRecordedLoggedAndReported(): void {
		$this->sendFails = true;

		$result = $this->service()->ask(request: ['caseId' => 'c1', 'items' => ['Bankafschrift'], 'recipient' => 'burger1', 'durationDays' => 14]);

		self::assertSame(['send', 'event', 'log'], array_map(static fn (array $call): string => $call[0], $this->calls));
		self::assertSame(['event', 't1', InformationRequestService::EVENT_FAILED, 'Awb 4:5', 'De aanvraag om aanvulling kon niet worden verzonden, dus de termijn loopt door.', 0, ['Bankafschrift']], array_slice($this->calls[1], 0, 7));
		self::assertSame(['log', 'warning', 'Dossiq term: a request for information could not be sent, so the term was NOT suspended', ['instance' => 't1', 'error' => 'transport down']], $this->calls[2]);
		self::assertSame('send-failed', $result['reasonCode']);
		self::assertSame([], $result['notice']);
		self::assertSame('transport down', $result['error']);
		self::assertSame(['recorded' => InformationRequestService::EVENT_FAILED], $result['record']);
		self::assertSame('t1', $result['instance']['id']);
	}//end testAFailedLetterIsRecordedLoggedAndReported()

	/**
	 * A case type that forbids the suspension is refused before the letter goes out.
	 *
	 * 🔴 LIVE DEFECT (28 Nov): the letter was mailed and only then refused, so
	 * the applicant was asked while nothing was recorded and the term ran on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	public function testAForbiddenSuspensionSendsNothing(): void {
		$this->pauseRefused = true;

		try {
			$this->service()->ask(request: ['caseId' => 'c1', 'items' => ['Bankafschrift'], 'recipient' => 'burger1', 'durationDays' => 14, 'pauseReason' => 'missing-documents']);
			self::fail(message: 'the ask must be refused');
		} catch (RefusedException $e) {
			self::assertSame(expected: 'suspension-not-allowed', actual: $e->getRule());
		}

		self::assertSame(expected: [['t1', 14, 'missing-documents']], actual: $this->checks);
		self::assertSame(expected: [], actual: $this->calls, message: 'no letter, no pause, no event');
	}//end testAForbiddenSuspensionSendsNothing()

	/**
	 * The service, wired to collaborators that write down every call.
	 *
	 * @return InformationRequestService
	 */
	private function service(): InformationRequestService {
		$termService = $this->createMock(TermService::class);
		$termService->method('instancesForCase')->willReturn(
			[array_merge($this->instanceOf(kind: TermKind::STATUTORY, end: '2026-11-01'), ['id' => 't1'])]
		);
		$termService->method('recordEvent')->willReturnCallback(
			function (array $event): array {
				[$instanceId, $type, $basis, $rationale, $daysImpact, $moment, , , $items] = TermEventArgs::list(event: $event);
				$this->calls[] = ['event', $instanceId, $type, $basis, $rationale, $daysImpact, $items, $moment];
				return ['recorded' => $type];
			}
		);

		$pause = $this->createMock(DeadlinePauseService::class);
		$pause->method('assertMayPause')->willReturnCallback(
			function (string $termInstanceId, int $durationDays, string $pauseReason = ''): void {
				$this->checks[] = [$termInstanceId, $durationDays, $pauseReason];
				if ($this->pauseRefused === true) {
					throw new RefusedException(
						rule: 'suspension-not-allowed',
						sentence: 'This case type does not allow the term to be suspended.',
						status: RefusedException::STATUS_UNPROCESSABLE,
					);
				}
			}
		);
		$pause->method('registerPauze')->willReturnCallback(
			function (string $termInstanceId, int $durationDays, string $rationale, string $documentLink = '', string $pauseReason = ''): array {
				$this->calls[] = ['pause', $termInstanceId, $durationDays, $rationale, $pauseReason];
				return ['id' => 't1', 'status' => 'paused'];
			}
		);

		$notifications = $this->createMock(TermNotificationService::class);
		$notifications->method('sendTermijnNotification')->willReturnCallback(
			function (string $template, string $instanceId, string $recipient, array $variables, array $requester = []): array {
				$this->calls[] = ['send', $template, $instanceId, $recipient, $variables];
				$this->requesters[] = $requester;
				if ($this->sendFails === true) {
					throw new RuntimeException('transport down');
				}

				return ['subject' => 's'];
			}
		);

		$terms = $this->createMock(CaseTermsService::class);
		$terms->method('endAfter')->willReturn('2026-09-29');

		return new InformationRequestService(
			termService: $termService,
			pause: $pause,
			notifications: $notifications,
			terms: $terms,
			logger: $this->recordingLogger(),
		);
	}//end service()

	/**
	 * A logger that writes each line into the call list.
	 *
	 * @return AbstractLogger
	 */
	private function recordingLogger(): AbstractLogger {
		$test = $this;
		return new class($test) extends AbstractLogger {
			/**
			 * @param InformationRequestAskFlowTest $test The test that keeps the calls.
			 */
			public function __construct(private readonly InformationRequestAskFlowTest $test) {
			}

			/**
			 * @param mixed                $level   The level.
			 * @param string|Stringable    $message The line.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->test->record(['log', $level, (string)$message, $context]);
			}
		};
	}//end recordingLogger()

	/**
	 * Write one call down.
	 *
	 * @param array<int, mixed> $call The call.
	 *
	 * @return void
	 */
	public function record(array $call): void {
		$this->calls[] = $call;
	}//end record()
}//end class
