<?php

/**
 * Dossiq RequesterNoticeSender.
 *
 * The one sender for a notice to the requester of a case: the acknowledgement
 * of receipt, the request for more information, a stage notice, the extension
 * of the term, the decision and the transfer. It picks a channel for the
 * requester, calls that channel's real transport and answers what the
 * transport said: `sent` with the transport's own message id, or `not-sent`
 * with a reason code and a sentence.
 *
 * 🔴 WHY THIS EXISTS. Before it, a notice went to
 * BerichtenboxRoutingService::routeToBerichtenbox(), which picked a channel
 * name, hashed a message id out of the case reference and called nothing.
 * The acknowledgement duty read met, and the citizen's own portal timeline
 * said the acknowledgement was sent, when nothing was sent (Awb 4:3a). A
 * not-sent result here never carries a message id, so nothing downstream can
 * mistake it for a send.
 *
 * THE ORDER (REQ-WRN-002). Paper first, when the requester asked for letters
 * by post (`communicationChannel: post`): the notice becomes a letter PDF on
 * the case and a print-and-post task for the handler (PaperPostChannel,
 * REQ-PORTAL-025). Then the portal inbox, when the case has a portal
 * subject and portaliq is installed: portaliq shows the message to the
 * signed-in requester and forwards it to the message box itself
 * (PortalMessageBoxRecipient), so dossiq never also sends it as digital post.
 * Digital post next, when the requester's BSN is known; integriq decides
 * whether the requester's box takes it and refuses when it does not. E-mail
 * last, through TermNoticeSender, which asks integriq's opt-out first and
 * needs no signed-in user. A channel that refuses hands over to the next one,
 * and the result names every channel tried with its refusal.
 *
 * THE RECORD (REQ-WRN-006). The same code that called the transport appends
 * the record to the case's `outboundCommunications`, from the transport's
 * answer, so the case says what went out and what did not.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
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
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use DateTimeImmutable;
use OCA\Dossiq\Exception\NoticeNotSentException;
use OCA\Dossiq\Service\BerichtenboxService;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\Email\CaseContactDirectory;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Termijn\TermNoticeSender;
use OCP\App\IAppManager;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Hands a requester notice to a real transport and answers what it said.
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) One over the threshold, and
 * by design: this is the one place every requester channel meets (paper,
 * portal inbox, digital post, e-mail), so each transport is one dependency.
 * Splitting the order from the transports would put REQ-WRN-002's order in
 * two files.
 */
class RequesterNoticeSender {

	public const STATUS_SENT = 'sent';
	public const STATUS_NOT_SENT = 'not-sent';

	public const CHANNEL_PORTAL = 'portal-inbox';
	public const CHANNEL_DIGITAL_POST = 'digital-post';
	public const CHANNEL_EMAIL = 'email';
	public const CHANNEL_POST = 'post';

	/**
	 * The app that shows the portal inbox. Not renamed in the fleet.
	 */
	public const PORTAL_APP = 'portaliq';

	/**
	 * The moment each term template is sent at (REQ-WRN-006).
	 */
	public const MOMENTS = [
		'ontvangstbevestiging' => 'acknowledgement',
		'ingebrekestelling-receipt' => 'acknowledgement',
		'hersteltermijn-request' => 'information-request',
		'hersteltermijn-reminder' => 'information-request',
		'extension' => 'extension',
		'niet-ontvankelijk' => 'decision',
		'dwangsom-payment' => 'decision',
		'doorzending' => 'transfer',
	];

	/**
	 * Puts a notice in the requester's portal inbox.
	 *
	 * @var PortalInboxChannel
	 */
	private readonly PortalInboxChannel $portalInbox;

	/**
	 * Keeps each notice and its result on the case's outbound communications.
	 *
	 * @var CaseNoticeLog
	 */
	private readonly CaseNoticeLog $noticeLog;

	/**
	 * The addresses registered on a case.
	 *
	 * @var CaseContactDirectory
	 */
	private readonly CaseContactDirectory $contacts;

	/**
	 * Constructor.
	 *
	 * Every collaborator but the e-mail transport is optional: a channel whose
	 * transport is absent is not offered, which is the same answer an instance
	 * without that transport gives.
	 *
	 * @param TermNoticeSender         $email       The e-mail transport (opt-out first, once per notice).
	 * @param BerichtenboxService|null $digitalPost Digital post over integriq.
	 * @param SettingsService|null     $settings    The register, the schemas and the object service.
	 * @param IAppManager|null         $appManager  Whether portaliq is installed.
	 * @param CaseFieldWriter|null     $writer      Partial writes to the stored case.
	 * @param LoggerInterface          $logger      Logger.
	 * @param PaperPostChannel|null    $paperPost   Letters on paper, for a requester who asked for post.
	 */
	public function __construct(
		private readonly TermNoticeSender $email,
		private readonly ?BerichtenboxService $digitalPost = null,
		private readonly ?SettingsService $settings = null,
		private readonly ?IAppManager $appManager = null,
		private readonly ?CaseFieldWriter $writer = null,
		private readonly LoggerInterface $logger = new NullLogger(),
		private readonly ?PaperPostChannel $paperPost = null,
	) {
		$this->portalInbox = new PortalInboxChannel(appManager: $appManager, logger: $logger);
		$this->noticeLog = new CaseNoticeLog(writer: $writer, logger: $logger);
		$this->contacts = new CaseContactDirectory();
	}//end __construct()

	/**
	 * The moment a template is sent at.
	 *
	 * @param string $template The template.
	 *
	 * @return string The moment; `stage` for a template not named in MOMENTS.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-every-requester-notice-is-stored-on-the-case-with-its-result-req-wrn-006
	 */
	public function momentFor(string $template): string {
		return (self::MOMENTS[$template] ?? 'stage');
	}//end momentFor()

	/**
	 * Send one notice to the requester of a case, and record it on the case.
	 *
	 * @param array<string, mixed> $case     The case row; `id` is enough for a caller that knows
	 *                                       only the address (`options.recipient`).
	 * @param string               $template The template the notice was rendered from.
	 * @param array<string, mixed> $rendered `subject` and `body`.
	 * @param string               $moment   The moment (REQ-WRN-006).
	 * @param array<string, mixed> $options  `recipient` (an address the caller holds), `instanceId`,
	 *                                       `dedupeKey`, `recordExtras` (more keys for the record),
	 *                                       `channels` (the channels to try, in the declared order;
	 *                                       all of them when absent).
	 *
	 * @return array<string, mixed> The delivery result, with the `record` it appended.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-the-channel-follows-the-requester-in-a-declared-order-req-wrn-002
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-type-may-send-its-acknowledgement-by-e-mail-as-well-req-ack-copy-001
	 */
	public function send(array $case, string $template, array $rendered, string $moment, array $options = []): array {
		$delivery = new NoticeDelivery();
		$delivery->case = $case;
		$delivery->template = $template;
		$delivery->moment = $moment;
		$delivery->options = $options;
		$delivery->attemptedAt = (new DateTimeImmutable())->format('c');
		$delivery->notice = $this->noticeOf(delivery: $delivery, rendered: $rendered);

		return $this->deliver(delivery: $delivery);
	}//end send()

	/**
	 * Try the channels, record the outcome on the case and log it.
	 *
	 * @param NoticeDelivery $delivery The delivery, its notice built.
	 *
	 * @return array<string, mixed> The delivery result, with the `record` it appended.
	 */
	private function deliver(NoticeDelivery $delivery): array {
		$this->tryChannels(delivery: $delivery);

		$result = $this->result(delivery: $delivery);
		$result['record'] = $this->recordOn(
			case: $delivery->case,
			record: $this->noticeLog->record(result: $result, extras: (array)($delivery->options['recordExtras'] ?? []))
		);
		$this->logOutcome(result: $result);

		return $result;
	}//end deliver()

	/**
	 * The notice as the channels send it.
	 *
	 * @param NoticeDelivery       $delivery The delivery.
	 * @param array<string, mixed> $rendered The rendered notice: subject and body.
	 *
	 * @return array<string, string>
	 */
	private function noticeOf(NoticeDelivery $delivery, array $rendered): array {
		return [
			'template' => $delivery->template,
			'subject' => (string)($rendered['subject'] ?? ''),
			'body' => (string)($rendered['body'] ?? ''),
			'instanceId' => (string)($delivery->options['instanceId'] ?? ''),
			'dedupeKey' => (string)($delivery->options['dedupeKey'] ?? ''),
			'recipient' => (string)($delivery->options['recipient'] ?? ''),
			'moment' => $delivery->moment,
		];
	}//end noticeOf()

	/**
	 * Offer the notice to each allowed channel in order, until one sends it.
	 *
	 * @param NoticeDelivery $delivery The delivery; its sent and tried channels are filled in.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
	 */
	private function tryChannels(NoticeDelivery $delivery): void {
		$order = [self::CHANNEL_POST, self::CHANNEL_PORTAL, self::CHANNEL_DIGITAL_POST, self::CHANNEL_EMAIL];
		foreach (array_intersect($order, (array)($delivery->options['channels'] ?? $order)) as $channel) {
			if ($this->tryChannel(delivery: $delivery, channel: $channel) === true) {
				break;
			}
		}
	}//end tryChannels()

	/**
	 * Offer the notice to one channel; a channel that does not apply is skipped.
	 *
	 * @param NoticeDelivery $delivery The delivery.
	 * @param string         $channel  The channel.
	 *
	 * @return bool Whether the channel sent it.
	 */
	private function tryChannel(NoticeDelivery $delivery, string $channel): bool {
		$answer = $this->through(channel: $channel, delivery: $delivery);
		if ($answer === null) {
			return false;
		}

		if ($answer['sent'] === true) {
			$delivery->sent = $answer + ['channel' => $channel];
			return true;
		}

		$delivery->tried[] = ['channel' => $channel, 'reasonCode' => $answer['reasonCode'], 'reason' => $answer['reason']];
		return false;
	}//end tryChannel()

	/**
	 * Log what became of the notice.
	 *
	 * @param array<string, mixed> $result The delivery result.
	 *
	 * @return void
	 */
	private function logOutcome(array $result): void {
		$this->logger->info(
			'Dossiq requester notice: {template} is {status}',
			[
				'template' => $result['template'],
				'status' => $result['status'],
				'channel' => $result['channel'],
				'reasonCode' => (string)($result['reasonCode'] ?? ''),
			]
		);
	}//end logOutcome()

	/**
	 * Ask one channel, or null when the channel is not offered for this requester.
	 *
	 * @param string         $channel  The channel.
	 * @param NoticeDelivery $delivery The delivery: the case row and the notice.
	 *
	 * @return array<string, mixed>|null `{sent: true, messageId, sentAt}` or `{sent: false, reasonCode, reason}`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
	 */
	private function through(string $channel, NoticeDelivery $delivery): ?array {
		return match ($channel) {
			self::CHANNEL_PORTAL => $this->portalInbox->deliver(
				case: $delivery->case,
				notice: $delivery->notice,
				store: $this->storeFor(schemaKey: 'portaal_bericht_schema')
			),
			self::CHANNEL_POST => $this->paperTo(delivery: $delivery),
			self::CHANNEL_DIGITAL_POST => $this->digitalPostTo(case: $delivery->case, notice: $delivery->notice),
			default => $this->emailTo(case: $delivery->case, notice: $delivery->notice),
		};
	}//end through()

	/**
	 * Paper, when the requester asked for post and the paper channel is wired.
	 *
	 * @param NoticeDelivery $delivery The delivery: the case row and the notice.
	 *
	 * @return array<string, mixed>|null Null when paper is not offered for this requester.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
	 */
	private function paperTo(NoticeDelivery $delivery): ?array {
		if ($this->paperPost === null) {
			return null;
		}

		return $this->paperPost->deliver(case: $delivery->case, notice: $delivery->notice);
	}//end paperTo()

	/**
	 * Digital post over integriq, when the requester's BSN is known.
	 *
	 * @param array<string, mixed> $case   The case row.
	 * @param array<string, mixed> $notice The notice.
	 *
	 * @return array<string, mixed>|null Null when no BSN is known or digital post is not wired.
	 */
	private function digitalPostTo(array $case, array $notice): ?array {
		$bsn = trim((string)($case['initiatorSourceId'] ?? ''));
		if ($this->takesDigitalPost(case: $case, bsn: $bsn) === false) {
			return null;
		}

		try {
			$answer = $this->postNotice(case: $case, notice: $notice);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq requester notice: digital post threw', ['exception' => $e]);
			return $this->refused(code: 'digital-post-failed', reason: 'Digital post did not accept the notice.');
		}

		return $this->digitalPostAnswer(answer: $answer);
	}//end digitalPostTo()

	/**
	 * Whether digital post is there and the requester is a person with a BSN.
	 *
	 * @param array<string, mixed> $case The case row.
	 * @param string               $bsn  The requester's BSN, trimmed.
	 *
	 * @return bool
	 */
	private function takesDigitalPost(array $case, string $bsn): bool {
		return $this->digitalPost !== null
			&& ($case['initiatorType'] ?? '') === 'person'
			&& preg_match('/^\d{9}$/', $bsn) === 1;
	}//end takesDigitalPost()

	/**
	 * Send the notice as digital post to the requester's BSN.
	 *
	 * @param array<string, mixed>  $case   The case row.
	 * @param array<string, string> $notice The notice.
	 *
	 * @return array<string, mixed> What digital post answered.
	 */
	private function postNotice(array $case, array $notice): array {
		return $this->digitalPost->sendMessage(
			caseId: (string)($case['id'] ?? ''),
			bsn: trim((string)($case['initiatorSourceId'] ?? '')),
			subject: $notice['subject'],
			body: $notice['body'],
			typeCode: $notice['template'],
			attachmentFileId: null,
			category: $this->postCategoryFor(template: $notice['template'], moment: $notice['moment']),
		);
	}//end postNotice()

	/**
	 * Sent with integriq's tracked message id, or refused.
	 *
	 * @param array<string, mixed> $answer What digital post answered.
	 *
	 * @return array<string, mixed>
	 */
	private function digitalPostAnswer(array $answer): array {
		if (($answer['refused'] ?? false) === true) {
			return $this->refused(
				code: (string)($answer['code'] ?? 'refused'),
				reason: (string)($answer['error'] ?? 'Integriq refused the notice.')
			);
		}

		$messageId = trim((string)($answer['externalMessageId'] ?? ''));
		if ($messageId === '') {
			// No tracked message, no send: an id we cannot show integriq gave
			// us is exactly the fabricated id this class replaces.
			return $this->refused(
				code: 'digital-post-failed',
				reason: (string)($answer['error'] ?? 'Digital post gave no tracked message id, so the notice counts as not sent.')
			);
		}

		return ['sent' => true, 'messageId' => $messageId, 'sentAt' => (string)($answer['sentAt'] ?? (new DateTimeImmutable())->format('c'))];
	}//end digitalPostAnswer()

	/**
	 * E-mail through TermNoticeSender, to the address the caller holds or the case carries.
	 *
	 * @param array<string, mixed> $case   The case row.
	 * @param array<string, mixed> $notice The notice.
	 *
	 * @return array<string, mixed>|null Null when no address is known.
	 */
	private function emailTo(array $case, array $notice): ?array {
		$address = $this->addressFor(case: $case, given: $notice['recipient']);
		if ($address === '') {
			return null;
		}

		try {
			$dispatch = $this->email->send(
				template: $notice['template'],
				instanceId: $notice['instanceId'],
				recipient: $address,
				caseRef: (string)($case['id'] ?? ''),
				subject: $notice['subject'],
				body: $notice['body'],
				dedupeKey: $notice['dedupeKey'],
				case: $case,
			);
		} catch (NoticeNotSentException $e) {
			return $this->refused(code: $e->getReasonCode(), reason: $e->getMessage());
		}

		return $this->emailAnswer(dispatch: $dispatch);
	}//end emailTo()

	/**
	 * The sent answer for an e-mail dispatch.
	 *
	 * @param array<string, mixed> $dispatch The dispatch answer.
	 *
	 * @return array<string, mixed>
	 */
	private function emailAnswer(array $dispatch): array {
		return [
			'sent' => true,
			'messageId' => (string)($dispatch['messageId'] ?? ''),
			'sentAt' => (string)($dispatch['sentOn'] ?? (new DateTimeImmutable())->format('c')),
			'duplicate' => (($dispatch['duplicate'] ?? false) === true),
		];
	}//end emailAnswer()

	/**
	 * The e-mail address: the caller's, the Woo requester's, a contact's, the mail intake sender's.
	 *
	 * @param array<string, mixed> $case  The case row.
	 * @param string               $given The address the caller holds, or ''.
	 *
	 * @return string The address, or ''.
	 */
	private function addressFor(array $case, string $given): string {
		$candidates = [
			$given,
			(string)($case['verzoekerEmail'] ?? ''),
			(string)(((array)($case['wooRequest'] ?? []))['verzoekerEmail'] ?? ''),
		];
		$candidates = array_merge($candidates, $this->contacts->collectAddresses(caseData: $case));
		$candidates[] = (string)($case['initiatorSourceId'] ?? '');

		foreach ($candidates as $candidate) {
			$candidate = strtolower(trim((string)$candidate));
			if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false) {
				return $candidate;
			}
		}

		return '';
	}//end addressFor()

	/**
	 * The category digital post travels under.
	 *
	 * @param string $template The template.
	 * @param string $moment   The moment.
	 *
	 * @return string `statutory`, `besluit` or `case-update`.
	 */
	private function postCategoryFor(string $template, string $moment): string {
		// A decision travels as a besluit, though its mail is statutory too
		// (decision 158): digital post has a category of its own for it.
		if ($moment === 'decision') {
			return 'besluit';
		}

		if (in_array($template, TermNoticeSender::STATUTORY, true) === true) {
			return 'statutory';
		}

		return 'case-update';
	}//end postCategoryFor()

	/**
	 * A channel's refusal.
	 *
	 * @param string $code   The reason code.
	 * @param string $reason The sentence.
	 *
	 * @return array{sent: false, reasonCode: string, reason: string}
	 */
	private function refused(string $code, string $reason): array {
		return ['sent' => false, 'reasonCode' => $code, 'reason' => $reason];
	}//end refused()

	/**
	 * The delivery result: what was sent through which channel, or why nothing was.
	 *
	 * @param NoticeDelivery $delivery The delivery after the channels answered.
	 *
	 * @return array<string, mixed>
	 */
	private function result(NoticeDelivery $delivery): array {
		$result = [
			'moment' => $delivery->moment,
			'template' => $delivery->template,
			'channelsTried' => $delivery->tried,
			'attemptedAt' => $delivery->attemptedAt,
		];

		if ($delivery->sent !== null) {
			return $result + $this->sentOutcome(sent: $delivery->sent);
		}

		return $result + $this->notSentOutcome(tried: $delivery->tried);
	}//end result()

	/**
	 * The outcome of a notice a channel sent.
	 *
	 * @param array<string, mixed> $sent The sending channel's answer, with that channel.
	 *
	 * @return array<string, mixed>
	 */
	private function sentOutcome(array $sent): array {
		return [
			'status' => self::STATUS_SENT,
			'channel' => (string)$sent['channel'],
			'messageId' => (string)$sent['messageId'],
			'sentAt' => (string)$sent['sentAt'],
			'duplicate' => (($sent['duplicate'] ?? false) === true),
		];
	}//end sentOutcome()

	/**
	 * The outcome of a notice no channel sent: no channel at all, or the last refusal.
	 *
	 * @param array<int, array{channel: string, reasonCode: string, reason: string}> $tried The channels that refused.
	 *
	 * @return array<string, mixed>
	 */
	private function notSentOutcome(array $tried): array {
		if ($tried === []) {
			return [
				'status' => self::STATUS_NOT_SENT,
				'channel' => '',
				'reasonCode' => 'no-channel',
				'reason' => 'This case has no address for the requester, so the notice was not sent.',
			];
		}

		$last = $tried[array_key_last($tried)];

		return [
			'status' => self::STATUS_NOT_SENT,
			'channel' => '',
			'reasonCode' => $last['reasonCode'],
			'reason' => $last['reason'],
		];
	}//end notSentOutcome()

	/**
	 * Append the record of this notice to the case, from the transport's answer.
	 *
	 * A record that cannot be written is logged and the result stands: the
	 * transport already acted, and undoing what the requester received is not
	 * possible.
	 *
	 * @param array<string, mixed> $case   The case row.
	 * @param array<string, mixed> $record The record of this notice.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-every-requester-notice-is-stored-on-the-case-with-its-result-req-wrn-006
	 */
	private function recordOn(array $case, array $record): array {
		$caseId = (string)($case['id'] ?? '');
		$store = $this->storeFor(schemaKey: 'case_schema');
		if ($caseId === '' || $store === null || $this->writer === null) {
			return $record;
		}

		$this->noticeLog->append(location: [...$store, $caseId], record: $record);

		return $record;
	}//end recordOn()

	/**
	 * The object service, the register and one schema, or null when any is missing.
	 *
	 * @param string $schemaKey The config key of the schema.
	 *
	 * @return array{0: object, 1: string, 2: string}|null
	 */
	private function storeFor(string $schemaKey): ?array {
		$objectService = $this->settings?->getObjectService();
		$register = (string)$this->settings?->getConfigValue('register');
		$schema = (string)$this->settings?->getConfigValue($schemaKey);
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end storeFor()
}//end class
