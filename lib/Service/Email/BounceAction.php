<?php

/**
 * Dossiq Bounce Action
 *
 * Sending a misdirected message on to the administrative body it was meant for,
 * with the original intact, and recording that we did (design D-4).
 *
 * 🔴 THIS IS THE DOORZENDPLICHT, NOT A REJECTION. Awb 2:3 says a document sent
 * to the wrong administrative body is forwarded to the right one. OTOBO calls
 * the act Bounce (`AgentTicketBounce.pm`) and it means send it on. A bounce
 * implemented as a reject loses the statutory duty entirely, and one that
 * creates a case first and closes it records a case that never existed. So this
 * class sends nothing back to the sender and creates nothing.
 *
 * 🔴 IT IS ALSO NOT THE SAME WORD AS
 * {@see \OCA\Dossiq\Service\Email\Filters\BounceNotificationFilter}. That
 * filter is about a bounce MESSAGE arriving, a postmaster's delivery failure
 * report. This is about the ACT of bouncing. One is a thing that happens to us,
 * the other a thing we do.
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

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\BounceActionInterface;
use OCA\Dossiq\Service\Email\Filters\FilterOutcome;
use OCA\Dossiq\Service\Email\Filters\FilterVerdict;
use OCP\IAppConfig;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends a misdirected message on to the right body, and records it.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
class BounceAction implements BounceActionInterface {

	/**
	 * The name the intake log records against a bounce.
	 */
	public const NAME = 'bounce';

	/**
	 * Constructor.
	 *
	 * @param IMailer         $mailer    Nextcloud's mailer.
	 * @param IntakeLog       $log       The intake log.
	 * @param IAppConfig      $appConfig Instance configuration, for the from-address.
	 * @param LoggerInterface $logger    Logger.
	 */
	public function __construct(
		private readonly IMailer $mailer,
		private readonly IntakeLog $log,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Send one message on to another address.
	 *
	 * @param InboundMessage                                                                                      $message The message.
	 * @param array{toAddress: string, reason: string, actorId?: string, results?: array<string, string>} $forward `toAddress` the body it goes to;
	 *                                                                                                            `reason` why, as the handler wrote it;
	 *                                                                                                            `actorId` the user id of whoever bounced it,
	 *                                                                                                            or '' for the pipeline; `results` the four
	 *                                                                                                            authentication results.
	 *
	 * @return array{sent: bool, entryId: string} What happened, and the log entry.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function bounce(InboundMessage $message, array $forward): array {
		$recipient = $this->usableRecipient(message: $message, toAddress: $forward['toAddress']);
		if ($recipient === '') {
			return ['sent' => false, 'entryId' => ''];
		}

		$sent = $this->forward(message: $message, recipient: $recipient);

		$bounce = new Bounce(recipient: $recipient, reason: $forward['reason'], actorId: ($forward['actorId'] ?? ''));
		$entryId = $this->loggedForward(
			message: $message,
			forwarded: ['bounce' => $bounce, 'sent' => $sent, 'results' => ($forward['results'] ?? [])]
		);

		return ['sent' => $sent, 'entryId' => $entryId];
	}//end bounce()

	/**
	 * Log a bounce as a forward in the intake log, and note it on the entry.
	 *
	 * @param InboundMessage       $message   The message.
	 * @param array<string, mixed> $forwarded The {@see Bounce} as `bounce`, whether the mailer accepted it as `sent`,
	 *                                        and the four authentication results as `results`.
	 *
	 * @return string The log entry id.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function loggedForward(InboundMessage $message, array $forwarded): string {
		$bounce = $forwarded['bounce'];
		$verdict = new FilterVerdict(outcome: FilterOutcome::FORWARD, filterName: self::NAME, reason: $bounce->reason, forwardTo: $bounce->recipient);
		$noted = $this->recordedReason(bounce: $bounce, sent: $forwarded['sent']);
		// No results are recorded as `unavailable` by the log itself, never as a pass.
		$entryId = $this->log->record(
			message: $message,
			placed: [
				'verdict' => $verdict,
				'results' => $forwarded['results'],
				'outcome' => IntakeLog::OUTCOME_FORWARDED,
				'reason' => $noted,
			]
		);

		$this->amendForwarded(entryId: $entryId, bounce: $bounce);

		return $entryId;
	}//end loggedForward()

	/**
	 * The address a bounce goes to, or '' (logged) when the asked-for address is not usable.
	 *
	 * @param InboundMessage $message   The message.
	 * @param string         $toAddress The body it goes to.
	 *
	 * @return string The address, or ''.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function usableRecipient(InboundMessage $message, string $toAddress): string {
		$recipient = (new MailAddress())->bare(value: $toAddress);
		if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
			$this->logger->warning(
				'Dossiq: a bounce was asked for without a usable address, so nothing was sent',
				['messageId' => $message->messageId]
			);
			return '';
		}

		return $recipient;
	}//end usableRecipient()

	/**
	 * Write where a bounce went, by whom and why onto its log entry, when there is one.
	 *
	 * @param string $entryId The log entry, or ''.
	 * @param Bounce $bounce  The address it went to, who bounced it and the handler's reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function amendForwarded(string $entryId, Bounce $bounce): void {
		if ($entryId !== '') {
			$this->log->amend(
				entryId: $entryId,
				changes: [
					'forwardedTo' => $bounce->recipient,
					'forwardedBy' => $bounce->actorId,
					'forwardedReason' => $bounce->reason,
				]
			);
		}
	}//end amendForwarded()

	/**
	 * Put the original on the wire, unchanged.
	 *
	 * The original source travels as an attached `message/rfc822` part rather
	 * than as quoted text, because Awb 2:3 forwards the DOCUMENT and a
	 * re-rendered body is a different document. When the source could not be
	 * read the headers we do hold are sent instead, and the log says the
	 * original was not attached rather than pretending it was.
	 *
	 * @param InboundMessage $message   The message.
	 * @param string         $recipient The address it goes to.
	 *
	 * @return boolean True when the mailer accepted it.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function forward(InboundMessage $message, string $recipient): bool {
		$sender = $this->configuredSender();
		if ($sender === null) {
			$this->logger->warning('Dossiq: no from-address is configured, so a bounce could not be sent', ['messageId' => $message->messageId]);
			return false;
		}

		try {
			$this->mailer->send($this->outboundCopy(message: $message, forward: ['recipient' => $recipient, 'sender' => $sender]));
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: sending a bounce failed', ['messageId' => $message->messageId, 'error' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end forward()

	/**
	 * The configured from-address and from-name, or null when no from-address is configured.
	 *
	 * @return BounceSender|null The sender.
	 */
	private function configuredSender(): ?BounceSender {
		$fromAddress = trim($this->appConfig->getValueString(AppIdentity::APP_ID, 'email_from_address', ''));
		if ($fromAddress === '') {
			return null;
		}

		$fromName = trim($this->appConfig->getValueString(AppIdentity::APP_ID, 'email_from_name', ''));
		return new BounceSender(fromAddress: $fromAddress, fromName: $fromName);
	}//end configuredSender()

	/**
	 * The outbound copy: the covering note, with the original attached when its source was read.
	 *
	 * @param InboundMessage                                 $message The message.
	 * @param array{recipient: string, sender: BounceSender} $forward `recipient` the address it goes to; `sender` the configured from-address and
	 *                                                                from-name.
	 *
	 * @return IMessage The message to send.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function outboundCopy(InboundMessage $message, array $forward): IMessage {
		[$recipient, $sender] = [$forward['recipient'], $forward['sender']];
		$outbound = $this->mailer->createMessage();
		$outbound->setFrom([$sender->fromAddress => $sender->fromName]);
		$outbound->setTo([$recipient]);
		$outbound->setSubject('Doorgezonden: ' . mb_substr($message->subject, 0, 200));
		$outbound->setPlainBody($this->coveringNote(message: $message));
		if ($message->source !== '') {
			$attachment = $this->mailer->createAttachment($message->source, 'origineel.eml', 'message/rfc822');
			$outbound->attach($attachment);
		}

		return $outbound;
	}//end outboundCopy()

	/**
	 * The covering note the receiving body reads above the original.
	 *
	 * @param InboundMessage $message The message.
	 *
	 * @return string The note.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function coveringNote(InboundMessage $message): string {
		$lines = [
			'Dit bericht is bij ons binnengekomen en hoort bij uw organisatie.',
			'Wij zenden het door op grond van artikel 2:3 van de Algemene wet bestuursrecht.',
			'',
			'Afzender: ' . $message->from,
			'Onderwerp: ' . $message->subject,
		];

		return implode("\n", [...$lines, ...self::noteTail(message: $message)]);
	}//end coveringNote()

	/**
	 * The lines under the covering note's sender and subject: when it was sent, and whether the original is attached.
	 *
	 * @param InboundMessage $message The message.
	 *
	 * @return array<int, string> The lines.
	 */
	private static function noteTail(InboundMessage $message): array {
		$lines = [];
		if ($message->sentAt !== '') {
			$lines[] = 'Verzonden: ' . $message->sentAt;
		}

		if ($message->source === '') {
			array_push($lines, '', 'Het originele bericht kon niet worden meegestuurd.');
		}

		return $lines;
	}//end noteTail()

	/**
	 * What the log says about this bounce.
	 *
	 * @param Bounce  $bounce The address it went to, the handler's reason and who bounced it.
	 * @param boolean $sent   Whether the mailer accepted it.
	 *
	 * @return string The recorded reason.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function recordedReason(Bounce $bounce, bool $sent): string {
		$recipient = $bounce->recipient;
		$reason = $bounce->reason;
		$actorId = $bounce->actorId;
		$who = 'the intake pipeline';
		if ($actorId !== '') {
			$who = $actorId;
		}

		if ($sent === false) {
			return 'A bounce to ' . $recipient . ' was asked for by ' . $who
				. ' and could not be sent. Reason given: ' . $reason;
		}

		return 'Forwarded to ' . $recipient . ' by ' . $who
			. ' under Awb 2:3, with the original intact. Reason given: ' . $reason;
	}//end recordedReason()
}//end class
