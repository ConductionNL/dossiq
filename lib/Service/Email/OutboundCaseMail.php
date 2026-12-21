<?php

/**
 * Dossiq Outbound Case Mail
 *
 * Sends one outbound message about a case through the transport its kind is configured for.
 *
 * THE TRANSPORT IS CONFIGURATION (decisions 165 and 182). {@see MailTransportPolicy}
 * says per kind of mail whether it leaves through the Nextcloud Mail account
 * (filed in its sent folder, no custom headers, unsubscribe link in the body)
 * or through Nextcloud's IMailer (RFC 8058 `List-Unsubscribe` headers, not
 * filed). The default sends a handler's case mail through the Mail account and
 * notices and service mail through IMailer. When Nextcloud Mail accepts custom
 * headers, every kind moves to the Mail account by configuration (decision
 * 147, change case-mail-through-the-mail-account-with-rfc-8058).
 *
 * dossiq stores no SMTP password, runs no OAuth flow and opens no SMTP
 * connection: Nextcloud Mail sends on the account's own authentication.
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
 * @spec openspec/specs/inbound-mail-filters/spec.md#requirement-outbound-mail-leaves-through-the-same-account-with-no-dossiq-credential-req-imf-11
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One send of a case message, through the transport its kind is configured for.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md#requirement-outbound-mail-leaves-through-the-same-account-with-no-dossiq-credential-req-imf-11
 */
class OutboundCaseMail {

	/**
	 * Constructor.
	 *
	 * @param MailGatewayInterface $gateway   The mail app.
	 * @param OutboundMailPolicy $transport The sender identity, the transport policy and the opt-out.
	 * @param IMailer              $mailer    Nextcloud's mailer, for kinds configured to it.
	 * @param IAppConfig           $appConfig The sender address IMailer sends from.
	 * @param LoggerInterface      $logger    Logger.
	 */
	public function __construct(
		private readonly MailGatewayInterface $gateway,
		private readonly OutboundMailPolicy $transport,
		private readonly IMailer $mailer,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Who a message of this kind about this case would leave from.
	 *
	 * Asked before sending, so the recipient policy reads the real sender.
	 *
	 * @param array<string, mixed> $caseData The raw case record.
	 * @param string               $kind     The kind of mail, a MailTransportPolicy KIND_ value.
	 *
	 * @return array{transport: string, from: string, account: array{id: int, name: string, email: string}|null}
	 *         The sender.
	 *
	 * @throws RefusedException sender-not-held, mail-account-unavailable or mail-sender-not-configured.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md#requirement-a-teams-mail-carries-that-teams-sender-identity-req-imf-12
	 */
	public function senderFor(array $caseData, string $kind = MailTransportPolicy::KIND_CASE_MAIL): array {
		$transport = $this->transport->policy->transportFor(kind: $kind);
		if ($transport === MailTransportPolicy::TRANSPORT_MAIL_ACCOUNT) {
			$account = $this->transport->identity->accountForCase(caseData: $caseData);

			return ['transport' => $transport, 'from' => (string)$account['email'], 'account' => $account];
		}

		return ['transport' => $transport, 'from' => $this->mailerSender(), 'account' => null];
	}//end senderFor()

	/**
	 * The sender address Nextcloud's mailer sends case mail from.
	 *
	 * @return string The configured address.
	 *
	 * @throws RefusedException mail-sender-not-configured when none is set, or only the example placeholder.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md#requirement-a-teams-mail-carries-that-teams-sender-identity-req-imf-12
	 */
	private function mailerSender(): string {
		$from = trim($this->appConfig->getValueString(AppIdentity::APP_ID, 'email_from_address', ''));
		if ($from === '' || str_ends_with($from, '@example.nl') === true) {
			throw new RefusedException(
				rule: 'mail-sender-not-configured',
				sentence: 'No sender address is set for mail that leaves through Nextcloud\'s mailer. Set it in the dossiq mail settings.',
				status: RefusedException::STATUS_INDETERMINATE
			);
		}

		return $from;
	}//end mailerSender()

	/**
	 * Send one message from a sender senderFor() answered.
	 *
	 * @param array<string, mixed>     $sender      From senderFor().
	 * @param string                   $to          The recipient.
	 * @param string                   $subject     The subject.
	 * @param string                   $body        The HTML body as written.
	 * @param array<string,mixed>|null $unsubscribe integriq's link material, or null for an exempt mail.
	 * @param array<int, string>       $attachments Paths in the sending user's own files.
	 * @param string|null              $plain       The plain body as written, when the mail has one; else the HTML without tags.
	 *
	 * @return array{state: string, outboxId: int|null} SENT, SENT_NOT_FILED or QUEUED.
	 *
	 * @throws RefusedException mail-account-unavailable, mail-transport-unavailable or attachments-need-mail-account.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md#requirement-outbound-mail-leaves-through-the-same-account-with-no-dossiq-credential-req-imf-11
	 */
	public function send(
		array $sender,
		string $to,
		string $subject,
		string $body,
		?array $unsubscribe,
		array $attachments = [],
		?string $plain = null,
	): array {
		$mail = ['to' => $to, 'subject' => $subject, 'body' => $body, 'unsubscribe' => $unsubscribe, 'attachments' => $attachments, 'plain' => $plain];
		if ($sender['transport'] === MailTransportPolicy::TRANSPORT_MAIL_ACCOUNT) {
			return $this->viaAccount(sender: $sender, mail: $mail);
		}

		return $this->viaMailer(sender: $sender, mail: $mail);
	}//end send()

	/**
	 * Send the mail through the sender's own mail account.
	 *
	 * @param array<string, mixed> $sender From senderFor(), carrying the `account`.
	 * @param array<string, mixed> $mail   The recipient, subject, bodies, link material and attachments.
	 *
	 * @return array{state: string, outboxId: int|null}
	 */
	private function viaAccount(array $sender, array $mail): array {
		$bodies = $this->transport->optOut->bodies(body: $mail['body'], unsubscribe: $mail['unsubscribe'], plain: $mail['plain']);
		return $this->throughAccount(
			account: (array)$sender['account'],
			message: [
				'to' => [$mail['to']],
				'subject' => $mail['subject'],
				'html' => $bodies['html'],
				'plain' => $bodies['plain'],
				'attachments' => array_values(array_map('strval', $mail['attachments'])),
			]
		);
	}//end viaAccount()

	/**
	 * Send the mail through the Nextcloud mailer, which carries no attachments.
	 *
	 * @param array<string, mixed> $sender From senderFor().
	 * @param array<string, mixed> $mail   The recipient, subject, bodies, link material and attachments.
	 *
	 * @return array{state: string, outboxId: int|null}
	 */
	private function viaMailer(array $sender, array $mail): array {
		$this->refuseAttachments(attachments: $mail['attachments']);

		$message = $this->mailerMessage(sender: $sender, to: $mail['to']);
		$message->setSubject($mail['subject']);
		$this->transport->optOut->dress(message: $message, body: $mail['body'], unsubscribe: $mail['unsubscribe'], plain: $mail['plain']);

		$this->sendThroughMailer(message: $message);

		return ['state' => OutboundState::SENT, 'outboxId' => null];
	}//end viaMailer()

	/**
	 * Refuse attachments on the mailer path: only a Mail account reads them from the sender's files.
	 *
	 * @param array<int, string> $attachments Paths in the sending user's own files.
	 *
	 * @return void
	 *
	 * @throws RefusedException attachments-need-mail-account.
	 */
	private function refuseAttachments(array $attachments): void {
		if ($attachments !== []) {
			throw new RefusedException(
				rule: 'attachments-need-mail-account',
				sentence: 'Attachments can only be sent through a Nextcloud Mail account, and this kind of mail is set to leave through Nextcloud\'s mailer.',
				status: RefusedException::STATUS_UNPROCESSABLE
			);
		}
	}//end refuseAttachments()

	/**
	 * A mailer message from the configured sender to one recipient.
	 *
	 * @param array<string, mixed> $sender From senderFor().
	 * @param string               $to     The recipient.
	 *
	 * @return IMessage The message, without subject or body.
	 */
	private function mailerMessage(array $sender, string $to): IMessage {
		$message = $this->mailer->createMessage();
		$message->setFrom(
			[(string)$sender['from'] => $this->appConfig->getValueString(AppIdentity::APP_ID, 'email_from_name', 'Dossiq')]
		);
		$message->setTo([$to]);

		return $message;
	}//end mailerMessage()

	/**
	 * Hand the message to Nextcloud's mailer; a refusing server is a refusal here, its text kept in the log.
	 *
	 * @param IMessage $message The message.
	 *
	 * @return void
	 *
	 * @throws RefusedException mail-transport-unavailable.
	 */
	private function sendThroughMailer(IMessage $message): void {
		try {
			$this->mailer->send($message);
		} catch (Throwable $e) {
			// M4: the transport's text can carry the SMTP host; it stays in the log.
			$this->logger->error(
				'Dossiq: Nextcloud\'s mailer refused a case message',
				['app' => AppIdentity::APP_ID, 'exception' => $e]
			);
			throw self::transportRefused(previous: $e);
		}
	}//end sendThroughMailer()

	/**
	 * The refusal a mailer that did not take the message answers; the server's text stays out of it.
	 *
	 * @param Throwable $previous What the mailer threw.
	 *
	 * @return RefusedException mail-transport-unavailable.
	 */
	private static function transportRefused(Throwable $previous): RefusedException {
		return new RefusedException(
			rule: 'mail-transport-unavailable',
			sentence: 'The mail server did not take the message, so it was not sent. Try again later.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $previous
		);
	}//end transportRefused()

	/**
	 * Hand one message to the Mail account.
	 *
	 * @param array<string, mixed> $account The account.
	 * @param array{to: list<string>, subject: string, html: string, plain: string, attachments: list<string>} $message The recipient,
	 *        the subject, the bodies with the link included, and paths in the sending user's own files.
	 *
	 * @return array{state: string, outboxId: int|null} SENT, SENT_NOT_FILED or QUEUED.
	 *
	 * @throws RefusedException mail-account-unavailable when the mail app took nothing.
	 */
	private function throughAccount(array $account, array $message): array {
		$result = $this->gateway->sendMessage(accountId: (int)($account['id'] ?? 0), message: $message);

		if ($result['state'] === OutboundState::UNAVAILABLE) {
			throw new RefusedException(
				rule: 'mail-account-unavailable',
				sentence: 'The mail account ' . (string)($account['email'] ?? '')
					. ' cannot be reached, so the message was not sent. Nothing was lost: try again later.',
				status: RefusedException::STATUS_INDETERMINATE
			);
		}

		return $result;
	}//end throughAccount()
}//end class
