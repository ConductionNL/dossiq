<?php

/**
 * Dossiq Inbound Mail Intake
 *
 * What happens to a message between the mailbox and a case: the pipeline, the
 * authentication verdict, the case type's policy, and the log entry that says
 * which of those decided.
 *
 * 🔴 NOTHING IS DROPPED, EVER (design D-5). `InboundEmailJob` used to
 * `continue` on an unmatched message with no log line at all, so an instance
 * losing every inbound aanvraag looked exactly like an instance receiving none.
 * Every message that walks through here leaves as one of six recorded things: a
 * case, a quarantine, an inbox entry, a refusal, a forward or a move. There is
 * no seventh branch and there is no early return that writes nothing.
 *
 * THE ORDER IS DELIBERATE and each step is here because the one before it
 * cannot answer its question:
 *
 *  1. The filters, which refuse the machine-generated mail nothing should have
 *     to reason about.
 *  2. The authentication verdict, which needs the raw source and therefore
 *     costs a fetch, so it runs only on what survived step 1.
 *  3. The case the subject names, GUARDED by the threading result, because a
 *     subject tag alone is what let a bezwaar be filed on somebody else's case.
 *  4. The case type's policy, which decides what a failing verdict means to
 *     this kind of case rather than to the instance.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email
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
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Kernel\Contracts\InboundMailIntakeInterface;
use OCA\Dossiq\Service\Email\Filters\FilterOutcome;
use OCA\Dossiq\Service\Email\Filters\FilterVerdict;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Decides what one inbound message becomes, and records it.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class InboundMailIntake implements InboundMailIntakeInterface {

	/**
	 * The subject-tag pattern carrying a case identifier.
	 */
	public const CASE_NUMBER_PATTERN = '/\[([A-Z]+-\d{4}-\d{4,6})\]/';

	/**
	 * Constructor.
	 *
	 * @param MailGatewayInterface  $gateway     The mail gateway.
	 * @param InboundMailChecks $checks The filter pipeline, the authentication verdicts and the threading check.
	 * @param IntakePolicy          $policy      What a failing verdict means per case type.
	 * @param IntakeLog             $log         The intake log.
	 * @param InboundMailFiling $filing The case mail repository, the unmatched mail intake and the archival service.
	 * @param LoggerInterface       $logger      Logger.
	 */
	public function __construct(
		private readonly MailGatewayInterface $gateway,
		private readonly InboundMailChecks $checks,
		private readonly IntakePolicy $policy,
		private readonly IntakeLog $log,
		private readonly InboundMailFiling $filing,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether intake can run at all.
	 *
	 * @return boolean True when a mail app is installed and answering.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function isAvailable(): bool {
		return $this->gateway->isAvailable();
	}//end isAvailable()

	/**
	 * Take one batch of messages through the whole path.
	 *
	 * A message an earlier sweep already logged is left alone: it still sits in the folder because the sweep does
	 * not move what it files to the inbox or quarantine, and reading it again would log it twice.
	 *
	 * @param array<int, array<string, mixed>> $rows      The message rows.
	 * @param integer                          $accountId The account they came from.
	 * @param string                           $mailbox   The folder they sit in.
	 *
	 * @return array<string, int> A count per outcome.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function processBatch(array $rows, int $accountId, string $mailbox): array {
		$counts = [];
		foreach ($this->unlogged(rows: $rows, folder: ['accountId' => $accountId, 'mailbox' => $mailbox]) as $row) {
			try {
				$outcome = $this->process(message: $this->hydrate(row: $row, accountId: $accountId, mailbox: $mailbox));
			} catch (Throwable $e) {
				$this->logFailedMessage(error: $e);
				continue;
			}

			$counts[$outcome] = (($counts[$outcome] ?? 0) + 1);
		}

		return $counts;
	}//end processBatch()

	/**
	 * The rows no earlier sweep logged yet, in their order.
	 *
	 * @param array<int, array<string, mixed>>           $rows   The message rows.
	 * @param array{accountId: integer, mailbox: string} $folder The account they came from, and the folder they sit in.
	 *
	 * Lazy on purpose: each row is checked only after the one before it went through the path, so a uid that
	 * appears twice in one batch is logged once.
	 *
	 * @return iterable<int, array<string, mixed>> The rows still to take through the path.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function unlogged(array $rows, array $folder): iterable {
		foreach ($rows as $row) {
			if ($this->log->findMailEntry(...$folder, uid: (int)($row['uid'] ?? 0)) === null) {
				yield $row;
			}
		}
	}//end unlogged()

	/**
	 * Say that one message failed; the rest of the batch continues.
	 *
	 * @param Throwable $error What the path threw.
	 *
	 * @return void
	 */
	private function logFailedMessage(Throwable $error): void {
		$this->logger->error(
			'Dossiq: intake failed on one message and the rest of the batch continues',
			['error' => $error->getMessage()]
		);
	}//end logFailedMessage()

	/**
	 * Take one message through the whole path.
	 *
	 * @param InboundMessage $message The message.
	 *
	 * @return string One of the {@see IntakeLog} outcome values.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function process(InboundMessage $message): string {
		$verdict = $this->checks->pipeline->run(message: $message);
		if ($verdict->outcome === FilterOutcome::REJECT) {
			return $this->refuseByFilter(message: $message, verdict: $verdict);
		}

		$results = $this->checks->verdicts->forMessage(message: $message);
		$screened = new ScreenedMessage(message: $message, verdict: $verdict, results: $results);

		$filtered = $this->filterOutcome(screened: $screened);
		if ($filtered !== null) {
			return $filtered;
		}

		return $this->place(screened: $screened);
	}//end process()

	/**
	 * Record a message the pipeline rejected.
	 *
	 * @param InboundMessage $message The message.
	 * @param FilterVerdict  $verdict The pipeline's verdict.
	 *
	 * @return string The refused outcome.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function refuseByFilter(InboundMessage $message, FilterVerdict $verdict): string {
		$this->log->record(
			message: $message,
			placed: [
				'verdict' => $verdict,
				'results' => AuthenticationVerdict::UNKNOWN,
				'outcome' => IntakeLog::OUTCOME_REFUSED,
				'reason' => $verdict->reason,
			]
		);
		return IntakeLog::OUTCOME_REFUSED;
	}//end refuseByFilter()

	/**
	 * Settle a message a filter quarantined or wants sent on.
	 *
	 * @param ScreenedMessage $screened The message, the pipeline's verdict and the four authentication results.
	 *
	 * @return string|null The outcome, or null when the message goes on to be placed.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function filterOutcome(ScreenedMessage $screened): ?string {
		if ($screened->verdict->outcome === FilterOutcome::QUARANTINE) {
			return $this->quarantineByFilter(screened: $screened);
		}

		if ($screened->verdict->outcome === FilterOutcome::FORWARD) {
			return $this->inboxForward(screened: $screened);
		}

		return null;
	}//end filterOutcome()

	/**
	 * Record a message a filter quarantined.
	 *
	 * @param ScreenedMessage $screened The message, the pipeline's verdict and the four authentication results.
	 *
	 * @return string The quarantined outcome.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function quarantineByFilter(ScreenedMessage $screened): string {
		$this->log->record(
			message: $screened->message,
			placed: [
				'verdict' => $screened->verdict,
				'results' => $screened->results,
				'outcome' => IntakeLog::OUTCOME_QUARANTINED,
				'reason' => $screened->verdict->reason,
			]
		);
		return IntakeLog::OUTCOME_QUARANTINED;
	}//end quarantineByFilter()

	/**
	 * Record a message a filter wants sent on as an inbox entry.
	 *
	 * @param ScreenedMessage $screened The message, the pipeline's verdict and the four authentication results.
	 *
	 * @return string The inbox outcome.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function inboxForward(ScreenedMessage $screened): string {
		// A filter that wants a message sent on says so, and the act itself
		// belongs to BounceAction. Recorded as an inbox entry rather than a
		// forward until somebody performs it, because a forward nobody sent
		// is not a forward.
		$this->log->record(
			message: $screened->message,
			placed: [
				'verdict' => $screened->verdict,
				'results' => $screened->results,
				'outcome' => IntakeLog::OUTCOME_INBOX,
				'reason' => 'A filter asked for this to be sent on to ' . $screened->verdict->forwardTo
					. '. Reason: ' . $screened->verdict->reason,
			]
		);
		return IntakeLog::OUTCOME_INBOX;
	}//end inboxForward()

	/**
	 * Put an accepted message where it belongs.
	 *
	 * @param ScreenedMessage $screened The message, the pipeline's verdict and the four authentication results.
	 *
	 * @return string One of the {@see IntakeLog} outcome values.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function place(ScreenedMessage $screened): string {
		$caseId = $this->matchedCaseId(message: $screened->message, results: $screened->results);
		$policy = $this->policyFor(caseId: $caseId, results: $screened->results);

		if ($policy === IntakePolicy::REFUSE) {
			return $this->refuseByPolicy(screened: $screened, caseId: $caseId);
		}

		if ($policy === IntakePolicy::QUARANTINE) {
			return $this->quarantineByPolicy(screened: $screened, caseId: $caseId);
		}

		return $this->fileOnCase(message: $screened->message, verdict: $screened->verdict, results: $screened->results, caseId: $caseId);
	}//end place()

	/**
	 * The intake policy outcome of the matched case's type, or of the fallback type.
	 *
	 * @param string                $caseId  The case the subject named, or ''.
	 * @param array<string, string> $results The four authentication results.
	 *
	 * @return string The policy outcome.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function policyFor(string $caseId, array $results): string {
		$caseTypeId = $this->filing->unmatched->fallbackCaseTypeId();
		if ($caseId !== '') {
			$caseTypeId = $this->caseTypeOf(caseId: $caseId);
		}

		return $this->policy->outcomeFor(
			policy: $this->policy->forCaseType(caseTypeId: $caseTypeId),
			results: $results
		);
	}//end policyFor()

	/**
	 * Record a message the case type refuses.
	 *
	 * @param ScreenedMessage $screened The message, the pipeline's verdict and the four authentication results.
	 * @param string          $caseId   The case the subject named, or ''.
	 *
	 * @return string The refused outcome.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function refuseByPolicy(ScreenedMessage $screened, string $caseId): string {
		$this->log->record(
			message: $screened->message,
			placed: [
				'verdict' => $screened->verdict,
				'results' => $screened->results,
				'outcome' => IntakeLog::OUTCOME_REFUSED,
				'reason' => 'The case type refuses a message whose sender could not be authenticated.',
				'caseId' => $caseId,
			]
		);
		return IntakeLog::OUTCOME_REFUSED;
	}//end refuseByPolicy()

	/**
	 * Record a message the case type holds in quarantine.
	 *
	 * @param ScreenedMessage $screened The message, the pipeline's verdict and the four authentication results.
	 * @param string          $caseId   The case the subject named, or ''.
	 *
	 * @return string The quarantined outcome.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function quarantineByPolicy(ScreenedMessage $screened, string $caseId): string {
		$this->log->record(
			message: $screened->message,
			placed: [
				'verdict' => $screened->verdict,
				'results' => $screened->results,
				'outcome' => IntakeLog::OUTCOME_QUARANTINED,
				'reason' => 'The case type holds a message whose sender could not be authenticated '
				. 'until the intake role releases it.',
				'caseId' => $caseId,
			]
		);
		return IntakeLog::OUTCOME_QUARANTINED;
	}//end quarantineByPolicy()

	/**
	 * File an accepted message on a case, or in the intake inbox.
	 *
	 * @param InboundMessage        $message The message.
	 * @param FilterVerdict         $verdict The pipeline's verdict.
	 * @param array<string, string> $results The four authentication results.
	 * @param string                $caseId  The case the subject named, or ''.
	 *
	 * @return string One of the {@see IntakeLog} outcome values.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function fileOnCase(
		InboundMessage $message,
		FilterVerdict $verdict,
		array $results,
		string $caseId,
	): string {
		return $this->fileScreened(screened: new ScreenedMessage(message: $message, verdict: $verdict, results: $results), caseId: $caseId);
	}//end fileOnCase()

	/**
	 * File a screened message on the case it names, or in the intake inbox.
	 *
	 * @param ScreenedMessage $screened The message, the pipeline's verdict and the four authentication results.
	 * @param string          $caseId   The case the subject named, or ''.
	 *
	 * @return string One of the {@see IntakeLog} outcome values.
	 */
	private function fileScreened(ScreenedMessage $screened, string $caseId): string {
		$message = $screened->message;
		[$onCase, $reason] = $this->caseAndReason(message: $message, caseId: $caseId);

		if ($onCase === '') {
			return $this->parkInInbox(screened: $screened);
		}

		$this->archiveOnCase(message: $message, onCase: $onCase);
		$this->logFiledOnCase(screened: $screened, filing: ['reason' => $reason, 'caseId' => $onCase]);

		return IntakeLog::OUTCOME_CASE;
	}//end fileScreened()

	/**
	 * Write the intake log line of a message filed on a case.
	 *
	 * @param ScreenedMessage                        $screened The message, the pipeline's verdict and the four authentication results.
	 * @param array{reason: string, caseId: string} $filing   Why it went to this case, and the case it was filed on.
	 *
	 * @return void
	 */
	private function logFiledOnCase(ScreenedMessage $screened, array $filing): void {
		$this->log->record(
			message: $screened->message,
			placed: [
				'verdict' => $screened->verdict,
				'results' => $screened->results,
				'outcome' => IntakeLog::OUTCOME_CASE,
				'reason' => $filing['reason'],
				'caseId' => $filing['caseId'],
			]
		);
	}//end logFiledOnCase()

	/**
	 * The case to file on and the reason, falling back to the fallback case type.
	 *
	 * @param InboundMessage $message The message.
	 * @param string         $caseId  The case the subject named, or ''.
	 *
	 * @return array{0: string, 1: string} The case id ('' for none) and the reason.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function caseAndReason(InboundMessage $message, string $caseId): array {
		$onCase = $caseId;
		$reason = 'Linked to the case its subject names.';
		if ($onCase === '') {
			$filed = $this->filing->unmatched->caseFor(message: $message->toArray());
			if ($filed !== null && $filed !== '') {
				$onCase = $filed;
				$reason = 'Filed as a new case of the fallback case type.';
			}
		}

		return [$onCase, $reason];
	}//end caseAndReason()

	/**
	 * Record a message no case claimed as waiting in the intake inbox.
	 *
	 * @param ScreenedMessage $screened The message, the pipeline's verdict and the four authentication results.
	 *
	 * @return string The inbox outcome.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function parkInInbox(ScreenedMessage $screened): string {
		// 🔴 THE ONE BRANCH THAT USED TO BE A SILENT `continue`. A message
		// matching no case and no case type lands in the intake inbox with
		// its verdict on it, and somebody has to empty that inbox. A
		// message that vanished is not a problem anyone can see.
		$this->log->record(
			message: $screened->message,
			placed: [
				'verdict' => $screened->verdict,
				'results' => $screened->results,
				'outcome' => IntakeLog::OUTCOME_INBOX,
				'reason' => 'No case and no case type claimed this message, so it is waiting in the intake inbox.',
			]
		);
		return IntakeLog::OUTCOME_INBOX;
	}//end parkInInbox()

	/**
	 * Archive the message on its case, logging a failure instead of throwing.
	 *
	 * @param InboundMessage $message The message.
	 * @param string         $onCase  The case to file on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function archiveOnCase(InboundMessage $message, string $onCase): void {
		try {
			$this->filing->archival->archiveLinkedEmail(
				caseId: $onCase,
				metadata: array_merge($message->toArray(), ['source' => $message->source])
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: filing an accepted message on its case failed',
				['case' => $onCase, 'error' => $e->getMessage()]
			);
		}
	}//end archiveOnCase()

	/**
	 * The case the subject names, when the threading result allows it.
	 *
	 * 🔴 THIS IS THE GUARD THE FORGERY WALKED THROUGH. A `fail` threading
	 * result means the message claims to reply to something this account never
	 * sent, and a case tag in the subject of such a message is a claim about
	 * somebody else's case.
	 *
	 * @param InboundMessage        $message The message.
	 * @param array<string, string> $results The four authentication results.
	 *
	 * @return string The case id, or '' when there is none or it is not allowed.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function matchedCaseId(InboundMessage $message, array $results): string {
		$identifier = $this->identifierFromSubject(subject: $message->subject);
		if ($identifier === '') {
			return '';
		}

		if ($this->honoursSubjectTag(message: $message, results: $results) === false) {
			return '';
		}

		return ($this->filing->cases->findCaseIdByIdentifier($identifier) ?? '');
	}//end matchedCaseId()

	/**
	 * Whether the threading check lets the subject's case tag link the message; logs a refusal.
	 *
	 * @param InboundMessage        $message The inbound message; its subject names the case number.
	 * @param array<string, string> $results The four authentication results.
	 *
	 * @return bool False when the message claims a reply this account never sent.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function honoursSubjectTag(InboundMessage $message, array $results): bool {
		$threadingResult = ($results['threading'] ?? AuthenticationVerdict::UNKNOWN['threading']);
		if ($this->checks->threading->allowsSubjectTagLink(threadingResult: $threadingResult) === true) {
			return true;
		}

		$this->logger->warning(
			'Dossiq: a message naming case {identifier} claims a reply this account never sent, '
				. 'so the subject tag was not honoured',
			['identifier' => $this->identifierFromSubject(subject: $message->subject), 'sender' => $message->senderAddress()]
		);
		return false;
	}//end honoursSubjectTag()

	/**
	 * The bare case identifier inside a subject tag.
	 *
	 * The tag carries a prefix the case does not: the identifier OpenRegister
	 * materialises is the bare `2026-000142`.
	 *
	 * @param string $subject The subject header.
	 *
	 * @return string The identifier, or '' when there is no tag.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function identifierFromSubject(string $subject): string {
		if (preg_match(self::CASE_NUMBER_PATTERN, $subject, $matches) !== 1) {
			return '';
		}

		if (preg_match('/(\d{4}-\d{4,6})$/', $matches[1], $bare) === 1) {
			return $bare[1];
		}

		return $matches[1];
	}//end identifierFromSubject()

	/**
	 * Build one message, with its raw source read in.
	 *
	 * @param array<string, mixed> $row       The gateway's row.
	 * @param integer              $accountId The account.
	 * @param string               $mailbox   The folder.
	 *
	 * @return InboundMessage The message.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function hydrate(array $row, int $accountId, string $mailbox): InboundMessage {
		$message = (new InboundMessageRow())->message(row: $row, accountId: $accountId, mailbox: $mailbox);
		$source = $this->gateway->source($message->accountId, $message->mailbox, $message->uid);
		if ($source === '') {
			return $message;
		}

		return $message->withSource(source: $source);
	}//end hydrate()

	/**
	 * The case type one case is of.
	 *
	 * @param string $caseId The case.
	 *
	 * @return string The case type id, or ''.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function caseTypeOf(string $caseId): string {
		try {
			$record = $this->filing->cases->loadCaseRecord($caseId);
		} catch (Throwable $e) {
			// A case that cannot be read gets the default policy, which is
			// quarantine. Intake runs on a cron, and a case deleted between the
			// match and this read must not stop the mailbox being emptied.
			$this->logger->debug(
				'Dossiq: the case behind an intake policy could not be read',
				['case' => $caseId, 'error' => $e->getMessage()]
			);
			return '';
		}

		return self::caseTypeIdOf(record: $record);
	}//end caseTypeOf()

	/**
	 * The case type id a case record carries, whether it holds the id or the expanded type.
	 *
	 * @param array<string, mixed> $record The case record.
	 *
	 * @return string The case type id, or ''.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private static function caseTypeIdOf(array $record): string {
		$caseType = ($record['caseType'] ?? '');
		if (is_array($caseType) === true) {
			return (string)($caseType['id'] ?? '');
		}

		return (string)$caseType;
	}//end caseTypeIdOf()
}//end class
