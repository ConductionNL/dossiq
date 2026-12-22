<?php

/**
 * Dossiq Intake Log
 *
 * Every message the mailbox processed, its original source, the filter that
 * decided, the verdict, and the case it became or the reason it did not
 * (design D-8).
 *
 * 🔴 THIS IS A SURFACE, NOT A LOG FILE. "Ik heb wel gemaild" is a weekly
 * dispute and today the answer is in `nextcloud.log`, where the person who has
 * to answer it cannot reach. An entry here is an OpenRegister object, so it is
 * queryable by sender, it obeys the case type's retention like every other
 * object, and it is subject to the same authorization as everything else.
 *
 * IT HOLDS PERSONAL DATA, WHICH IS THE WHOLE POINT AND ALSO THE WHOLE RISK. The
 * original source of a message includes its body, so the reading side is gated
 * on the intake role ({@see IntakePolicy::mayRunIntake()}) rather than on being
 * logged in. Writing is done by the pipeline, which runs as the system.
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

use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Service\Email\Filters\FilterVerdict;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Timeline\TimelineKinds;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Records what happened to every inbound message.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
class IntakeLog implements IntakeLogInterface {

	/**
	 * The config key naming the schema an entry is stored in.
	 */
	public const SCHEMA_KEY = 'mail_intake_entry_schema';

	/**
	 * The outcome of an entry that was refused.
	 */
	public const OUTCOME_REFUSED = 'refused';

	/**
	 * How much of an original is kept, in bytes.
	 *
	 * A raw message can carry tens of megabytes of attachment, and the dispute
	 * this log settles is about headers and text. The cap is stated here so
	 * that a truncated original reads as a decision rather than as corruption:
	 * every truncated entry says so in `originalTruncated`.
	 */
	public const ORIGINAL_LIMIT_BYTES = 262144;

	/**
	 * Where the entries are stored, and how they are read and written there.
	 *
	 * @var IntakeLogStore
	 */
	private readonly IntakeLogStore $store;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register and schema resolution.
	 * @param ITimeFactory    $time            Clock.
	 * @param LoggerInterface $logger          Logger.
	 * @param CaseTimeline    $timeline        The one seam that writes a timeline entry.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
		private readonly CaseTimeline $timeline,
	) {
		$this->store = new IntakeLogStore(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Whether the log has somewhere to write.
	 *
	 * @return boolean True when the register and schema resolve.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function isConfigured(): bool {
		return ($this->settingsService->getObjectService() !== null
			&& $this->settingsService->getConfigValue('register') !== ''
			&& $this->settingsService->getConfigValue(self::SCHEMA_KEY) !== '');
	}//end isConfigured()

	/**
	 * Record one message and what happened to it.
	 *
	 * Answers the stored entry's id so a caller can point a case at it, and ''
	 * when nothing could be stored. A failure to record is logged and never
	 * thrown: a message that was handled correctly but not written down is
	 * better than a message that was not handled because the log was full.
	 *
	 * @param InboundMessage        $message The message.
	 * @param FilterVerdict         $verdict The filter's decision.
	 * @param array<string, string> $results The four authentication results.
	 * @param string                $outcome What became of it, one of the OUTCOME_ values.
	 * @param string                $reason  Why, in a sentence a handler can read.
	 * @param string                $caseId  The case it became, or ''.
	 *
	 * @return string The entry id, or '' when nothing was stored.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function record(
		InboundMessage $message,
		FilterVerdict $verdict,
		array $results,
		string $outcome,
		string $reason,
		string $caseId = '',
	): string {
		return $this->recordMessage(
			message: $message,
			placed: ['verdict' => $verdict, 'results' => $results, 'outcome' => $outcome, 'reason' => $reason, 'caseId' => $caseId]
		);
	}//end record()

	/**
	 * Record one message and what happened to it, as {@see self::record()} describes.
	 *
	 * @param InboundMessage       $message The message.
	 * @param array<string, mixed> $placed  The filter's `verdict`, the four authentication `results`, the `outcome`, the `reason`
	 *                                      and the `caseId` it became (or '').
	 *
	 * @return string The entry id, or '' when nothing was stored.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function recordMessage(InboundMessage $message, array $placed): string {
		$target = $this->store->target();
		if ($target === null) {
			$this->logger->warning(
				'Dossiq: the intake log is not provisioned, so a processed message was not recorded',
				['messageId' => $message->messageId, 'outcome' => $placed['outcome']]
			);
			return '';
		}

		return $this->storeMessage(message: $message, where: ['placed' => $placed, 'target' => $target]);
	}//end recordMessage()

	/**
	 * Store the entry of a processed message and note it on the case's timeline.
	 *
	 * @param InboundMessage       $message The message.
	 * @param array{placed: array<string, mixed>, target: array<string, mixed>} $where What became of it and where the log is stored.
	 *
	 * @return string The entry id, or '' when nothing was stored.
	 */
	private function storeMessage(InboundMessage $message, array $where): string {
		['placed' => $placed, 'target' => $target] = $where;
		$entryId = $this->saveEntry(
			write: $target + ['object' => $this->entryPayload(message: $message, placed: $placed)],
			failure: ['Dossiq: writing an intake log entry failed', ['messageId' => $message->messageId]]
		);
		if ($entryId === null) {
			return '';
		}

		$this->recordOnTimeline(message: $message, placed: ['outcome' => $placed['outcome'], 'caseId' => $placed['caseId'], 'entryId' => $entryId]);

		return $entryId;
	}//end storeMessage()

	/**
	 * The intake log entry of a processed message: the message, the verdict, where it went and the original.
	 *
	 * @param InboundMessage       $message The message.
	 * @param array<string, mixed> $placed  What became of it.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function entryPayload(InboundMessage $message, array $placed): array {
		return $this->messageFields(message: $message)
			+ $this->verdictFields(verdict: $placed['verdict'], results: $placed['results'])
			+ ['outcome' => $placed['outcome'], 'reason' => $placed['reason'], 'case' => $placed['caseId']]
			+ $this->originalFields(message: $message);
	}//end entryPayload()

	/**
	 * Record a message that arrived on a channel rather than in the mailbox.
	 *
	 * 🔴 THIS IS THE SURFACE, AND IT IS ALSO THE DUPLICATE CHECK. integriq's
	 * channel adapters hand a message over as `IntakeMessageRoutedEvent`, and
	 * whatever dossiq decides has to be readable by the intake worker who
	 * already reads this page. Writing only to `nextcloud.log` would put the
	 * answer where the person who has to give it cannot reach, which is the
	 * failure this log was built to end. {@see ChannelIntake} then reads its
	 * own entries back to recognise a second delivery.
	 *
	 * 🔴 NO TIMELINE ENTRY, DELIBERATELY. {@see self::recordOnTimeline()}
	 * writes `TimelineKinds::MAIL_IN`, and a Teams message is not an incoming
	 * e-mail. The kinds are DECLARED with their required properties and
	 * provisioned once, so a channel kind is a declaration and a migration
	 * rather than a constant, and it is a change of its own. Until it lands
	 * the case carries `intakeChannel` and the message lives here.
	 *
	 * The mail-shaped columns stay empty on purpose: an entry with no
	 * `mailMessageId` and a `channel` is how a reader tells the two kinds of
	 * entry apart without a second schema.
	 *
	 * @param string $channel          The channel id, as integriq's adapter names it.
	 * @param string $channelMessageId The channel's own id for the message.
	 * @param string $sender           The correspondent, as the channel gave it.
	 * @param string $subject          A one-line description of the message.
	 * @param string $outcome          What became of it, one of the OUTCOME_ values.
	 * @param string $reason           Why, in a sentence a handler can read.
	 * @param string $caseId           The case it became, or ''.
	 *
	 * @return string The entry id, or '' when nothing was stored.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	#[Override]
	public function recordChannelMessage(
		string $channel,
		string $channelMessageId,
		string $sender,
		string $subject,
		string $outcome,
		string $reason,
		string $caseId = '',
	): string {
		return $this->recordChannelEntry(
			message: ['channel' => $channel, 'channelMessageId' => $channelMessageId, 'sender' => $sender, 'subject' => $subject],
			placed: ['outcome' => $outcome, 'reason' => $reason, 'case' => $caseId]
		);
	}//end recordChannelMessage()

	/**
	 * Record a channel message, as {@see self::recordChannelMessage()} describes.
	 *
	 * @param array<string, string> $message The `channel`, the channel's own `channelMessageId`, the `sender` and the `subject`.
	 * @param array<string, string> $placed  The `outcome`, the `reason` and the `case` it became (or '').
	 *
	 * @return string The entry id, or '' when nothing was stored.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function recordChannelEntry(array $message, array $placed): string {
		$target = $this->store->target();
		if ($target === null) {
			$this->logger->warning(
				'Dossiq: the intake log is not provisioned, so a channel message was not recorded',
				['channel' => $message['channel'], 'message' => $message['channelMessageId'], 'outcome' => $placed['outcome']]
			);
			return '';
		}

		return ($this->saveEntry(
			write: $target + ['object' => $this->channelPayload(message: $message, placed: $placed)],
			failure: ['Dossiq: writing a channel intake log entry failed', ['channel' => $message['channel'], 'message' => $message['channelMessageId']]]
		) ?? '');
	}//end recordChannelEntry()

	/**
	 * The intake log entry of a channel message: its fields cut to the stored length, when it arrived, what became of it.
	 *
	 * @param array<string, string> $message The channel message's fields.
	 * @param array<string, mixed>  $placed  What became of it.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function channelPayload(array $message, array $placed): array {
		return array_map(static fn (string $value): string => mb_substr($value, 0, 255), $message) + [
			'receivedAt' => $this->time->getDateTime()->format(DATE_ATOM),
		] + $placed;
	}//end channelPayload()

	/**
	 * The entry this channel already holds for this message, when there is one.
	 *
	 * 🔴 BARE KEYS, NOT `filter[channel]`. OpenRegister's objects endpoint
	 * reads a bare property name and answers the EMPTY SET for a `filter[...]`
	 * one, with no error either way (openregister#3611). An empty set here
	 * reads as "this message is new", so the wrong spelling would open a
	 * second case on every duplicate and report success both times.
	 *
	 * @param string $channel          The channel id.
	 * @param string $channelMessageId The channel's own id for the message.
	 *
	 * @return array<string, mixed>|null The entry, or null when this message is new.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	#[Override]
	public function findChannelEntry(string $channel, string $channelMessageId): ?array {
		if (trim($channel) === '' || trim($channelMessageId) === '') {
			return null;
		}

		return $this->firstEntry(filters: ['channel' => $channel, 'channelMessageId' => $channelMessageId]);
	}//end findChannelEntry()

	/**
	 * The entry an earlier sweep already wrote for this mail message, if any.
	 *
	 * The sweep reads the whole intake folder each run and a message that stays in it (inbox, quarantined) is
	 * read again, so a message is known by its account, folder and uid.
	 *
	 * @param integer $accountId The Mail account.
	 * @param string  $mailbox   The folder.
	 * @param integer $uid       The message uid.
	 *
	 * @return array<string, mixed>|null The entry, or null when this message is new.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function findMailEntry(int $accountId, string $mailbox, int $uid): ?array {
		if ($accountId <= 0 || $uid <= 0 || trim($mailbox) === '') {
			return null;
		}

		return $this->firstEntry(filters: ['accountId' => $accountId, 'mailbox' => $mailbox, 'uid' => $uid]);
	}//end findMailEntry()

	/**
	 * The first entry under these filters, or null.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<string, mixed>|null The entry.
	 */
	private function firstEntry(array $filters): ?array {
		foreach ($this->search(filters: $filters + ['_limit' => 1]) as $row) {
			if (is_array($row) === true) {
				return $row;
			}
		}

		return null;
	}//end firstEntry()

	/**
	 * Put a message that reached a case on that case's timeline.
	 *
	 * Only a message that BECAME a case gets a line. A message the filters
	 * refused, junked or bounced has no case to hang on, and the intake log
	 * page is where those are read; putting them somewhere else would make
	 * the case timeline a spam folder.
	 *
	 * The entry is INTERNAL even though a citizen wrote the message. It
	 * carries the intake outcome and points at the log entry, which hold the
	 * filter verdict and the four authentication results: facts about this
	 * instance rather than about the sender, and not the applicant's to read.
	 *
	 * @param InboundMessage                                         $message The message.
	 * @param array{outcome: string, caseId: string, entryId: string} $placed  What became of it, the case it reached
	 *                                                                        (or '') and the log entry just written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	private function recordOnTimeline(InboundMessage $message, array $placed): void {
		$caseId = $placed['caseId'];
		if (trim($caseId) === '') {
			return;
		}

		$subject = mb_substr($message->subject, 0, 255);
		$this->timeline->record(
			caseId: $caseId,
			kind: TimelineKinds::MAIL_IN,
			message: $this->timelineText(subject: $subject),
			options: [
				'fields' => self::timelineFields(message: $message, facts: ['subject' => $subject, 'placed' => $placed]),
				'visibility' => CaseTimeline::INTERNAL,
			],
		);
	}//end recordOnTimeline()

	/**
	 * The timeline line of a received message: its subject, or a fixed line when it has none.
	 *
	 * @param string $subject The subject, cut to 255 characters.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	private function timelineText(string $subject): string {
		$text = trim($subject);
		if ($text === '') {
			return 'Bericht ontvangen zonder onderwerp';
		}

		return $text;
	}//end timelineText()

	/**
	 * The fields of a received message's timeline entry.
	 *
	 * @param InboundMessage $message The inbound message.
	 * @param array{subject: string, placed: array{outcome: string, caseId: string, entryId: string}} $facts Subject and where it went.
	 *
	 * @return array<string, string> The fields.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	private static function timelineFields(InboundMessage $message, array $facts): array {
		['subject' => $subject, 'placed' => $placed] = $facts;
		return [
			'sender' => $message->senderAddress(),
			'subject' => $subject,
			'outcome' => $placed['outcome'],
			'intakeEntryId' => $placed['entryId'],
		];
	}//end timelineFields()

	/**
	 * Write a few fields onto an entry that already exists.
	 *
	 * @param string               $entryId The entry.
	 * @param array<string, mixed> $changes The fields to write.
	 *
	 * @return boolean True when the write landed.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function amend(string $entryId, array $changes): bool {
		$target = $this->store->target();
		if ($entryId === '' || $target === null) {
			return false;
		}

		try {
			$patched = $this->store->patchIn(target: $target, patch: ['entryId' => $entryId, 'changes' => $changes]);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: amending an intake log entry failed', ['entry' => $entryId, 'error' => $e->getMessage()]);
			return false;
		}

		return ($patched !== null);
	}//end amend()

	/**
	 * One entry.
	 *
	 * @param string $entryId The entry.
	 *
	 * @return array<string, mixed>|null The entry, or null.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function find(string $entryId): ?array {
		$target = $this->store->target();
		if ($entryId === '' || $target === null) {
			return null;
		}

		try {
			return $this->store->findIn(target: $target, entryId: $entryId);
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: reading an intake log entry failed', ['entry' => $entryId, 'error' => $e->getMessage()]);
			return null;
		}
	}//end find()

	/**
	 * The entries matching a search.
	 *
	 * @param array<string, mixed> $filters Object-field filters, plus `_limit`.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	#[Override]
	public function search(array $filters = []): array {
		$target = $this->store->target();
		if ($target === null) {
			return [];
		}

		try {
			return $this->store->searchIn(target: $target, filters: $filters);
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: searching the intake log failed', ['error' => $e->getMessage()]);
			return [];
		}
	}//end search()

	/**
	 * Store one entry and answer its id; a failure is logged, never thrown.
	 *
	 * @param array<string, mixed>                       $write   The target plus the `object` to store.
	 * @param array{0: string, 1: array<string, string>} $failure The log line and its context for a failed write.
	 *
	 * @return string|null The stored entry's id ('' when it has none), or null when nothing was stored.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function saveEntry(array $write, array $failure): ?string {
		$stored = null;
		try {
			$stored = $this->store->saveIn(write: $write);
		} catch (Throwable $e) {
			$this->logger->error($failure[0], $failure[1] + ['error' => $e->getMessage()]);
		}

		if ($stored === null) {
			return null;
		}

		return (string)($stored['@self']['id'] ?? ($stored['id'] ?? ''));
	}//end saveEntry()

	/**
	 * The entry fields that describe the message itself.
	 *
	 * @param InboundMessage $message The message.
	 *
	 * @return array<string, mixed> Identity, correspondents, subject and dates.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function messageFields(InboundMessage $message): array {
		return [
			'mailMessageId' => $message->messageId,
			'accountId' => $message->accountId,
			'mailbox' => $message->mailbox,
			'uid' => $message->uid,
			'sender' => $message->senderAddress(),
			'recipient' => (new MailAddress())->bare(value: $message->to),
			'subject' => mb_substr($message->subject, 0, 255),
			'receivedAt' => $this->time->getDateTime()->format(DATE_ATOM),
			'sentAt' => $message->sentAt,
		];
	}//end messageFields()

	/**
	 * The entry fields that hold the filter's decision and the authentication results.
	 *
	 * @param FilterVerdict         $verdict The filter's decision.
	 * @param array<string, string> $results The four authentication results.
	 *
	 * @return array<string, string> The verdict, then spf, dkim, dmarc and threading.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function verdictFields(FilterVerdict $verdict, array $results): array {
		return [
			'decidingFilter' => $verdict->filterName,
			'filterOutcome' => $verdict->outcome,
			'filterReason' => $verdict->reason,
			'spfResult' => ($results['spf'] ?? AuthenticationResult::UNAVAILABLE),
			'dkimResult' => ($results['dkim'] ?? AuthenticationResult::UNAVAILABLE),
			'dmarcResult' => ($results['dmarc'] ?? AuthenticationResult::UNAVAILABLE),
			'threadingResult' => ($results['threading'] ?? AuthenticationResult::UNAVAILABLE),
		];
	}//end verdictFields()

	/**
	 * The kept original, cut at ORIGINAL_LIMIT_BYTES, and whether it was cut.
	 *
	 * @param InboundMessage $message The message.
	 *
	 * @return array{original: string, originalTruncated: bool} The original fields.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function originalFields(InboundMessage $message): array {
		if (strlen($message->source) > self::ORIGINAL_LIMIT_BYTES) {
			return ['original' => substr($message->source, 0, self::ORIGINAL_LIMIT_BYTES), 'originalTruncated' => true];
		}

		return ['original' => $message->source, 'originalTruncated' => false];
	}//end originalFields()
}//end class
