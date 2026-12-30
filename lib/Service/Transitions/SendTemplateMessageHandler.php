<?php

/**
 * Sends one of the case type's message templates to a role on the case.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Kernel\Contracts\SendTemplateMessageHandlerInterface;
use OCA\Dossiq\Service\CaseEmailService;
use OCA\Dossiq\Service\Email\CaseContactDirectory;
use OCA\Dossiq\Service\RoleResolverService;
use OCA\Dossiq\Service\Term\TermNoticeLedger;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Action `sendMessage`: `{emailTemplate, recipientRole?}`.
 *
 * The template is rendered and sent through CaseEmailService, which keeps its
 * own allowlist, opt-out and timeline entry. The recipients are the people
 * holding `recipientRole` (a roleType uuid) on the case, read from the case's
 * role objects through RoleResolverService, delegation included; a
 * participant is an e-mail address or a Nextcloud user with one. Without a
 * role, the applicant.
 *
 * With `onceKey` the message is sent once per case, or once per value of the
 * case field `oncePer` (a status rule passes `currentStatusEnteredAt`, so each
 * entry into the status sends once). The claim goes through the send-once
 * ledger term notices use, whose unique key refuses a second claim.
 *
 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
 */
class SendTemplateMessageHandler implements ActionHandlerInterface, SendTemplateMessageHandlerInterface {

	/**
	 * Constructor.
	 *
	 * @param RecipientResolvers $recipients The assignee and role resolvers and the user manager.
	 * @param CaseContactDirectory $contacts  The addresses of a role on the case.
	 * @param CaseEmailService     $mail      Renders and sends a template.
	 * @param LoggerInterface      $logger    The logger.
	 * @param TermNoticeLedger     $ledger    Claims a send-once key.
	 */
	public function __construct(
		private readonly RecipientResolvers $recipients,
		private readonly CaseContactDirectory $contacts,
		private readonly CaseEmailService $mail,
		private readonly LoggerInterface $logger,
		private readonly TermNoticeLedger $ledger,
	) {
	}//end __construct()

	/**
	 * Send the template to every address of the role.
	 *
	 * @param array<string, mixed> $actionConfig      `{emailTemplate, recipientRole?}`.
	 * @param array<string, mixed> $case              The case.
	 * @param array<string, mixed> $transitionContext The run or transition context.
	 *
	 * @return ActionResult The result: the addresses written to, or why none.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
	 */
	#[Override]
	public function handle(array $actionConfig, array $case, array $transitionContext): ActionResult {
		$template = trim((string)($actionConfig['emailTemplate'] ?? ''));
		$caseId = $this->recipients->assignees->caseId(case: $case);
		if ($template === '' || $caseId === '') {
			return new ActionResult(succeeded: false, error: 'send_message_incomplete');
		}

		$recipients = $this->recipients(case: $case, role: trim((string)($actionConfig['recipientRole'] ?? '')));
		if ($recipients === []) {
			return new ActionResult(succeeded: false, error: 'no_recipient');
		}

		return $this->sendOnce(
			recipients: $recipients,
			message: ['actionConfig' => $actionConfig, 'case' => $case, 'caseId' => $caseId, 'template' => $template]
		);
	}//end handle()

	/**
	 * Send the message, unless its once-claim says it already went out.
	 *
	 * @param array<int, string>   $recipients The addresses.
	 * @param array<string, mixed> $message    The `actionConfig`, the `case`, its `caseId` and the `template`.
	 *
	 * @return ActionResult The send, or the skip.
	 */
	private function sendOnce(array $recipients, array $message): ActionResult {
		$caseId = $message['caseId'];
		$template = $message['template'];
		$claim = $this->claimOf(actionConfig: $message['actionConfig'], subject: ['case' => $message['case'], 'caseId' => $caseId]);
		if ($claim !== '' && $this->ledger->claim(key: $claim, template: $template, instance: $caseId, now: time()) === false) {
			return new ActionResult(succeeded: true, data: ['skipped' => 'already sent']);
		}

		return $this->send(recipients: $recipients, message: ['caseId' => $caseId, 'template' => $template, 'claim' => $claim]);
	}//end sendOnce()

	/**
	 * Send to every recipient, settling the claim, or giving it back on a failure.
	 *
	 * @param array<int, string>                                   $recipients The addresses.
	 * @param array{caseId: string, template: string, claim: string} $message    The case id, the template id and the ledger key (or '').
	 *
	 * @return ActionResult The result.
	 */
	private function send(array $recipients, array $message): ActionResult {
		try {
			foreach ($recipients as $recipient) {
				$this->mail->sendFromTemplate(caseId: $message['caseId'], templateId: $message['template'], to: $recipient);
			}
		} catch (Throwable $e) {
			return $this->notSent(message: $message, failure: $e);
		}

		if ($message['claim'] !== '') {
			$this->ledger->settle(key: $message['claim'], outcome: 'sent', now: time());
		}

		return new ActionResult(succeeded: true, data: ['sentTo' => $recipients, 'template' => $message['template']]);
	}//end send()

	/**
	 * Log a failed send and release its claim, so a later run may send it.
	 *
	 * @param array{caseId: string, template: string, claim: string} $message The case id, the template id and the ledger key (or '').
	 * @param Throwable            $failure What the mail service threw.
	 *
	 * @return ActionResult
	 */
	private function notSent(array $message, Throwable $failure): ActionResult {
		$this->logger->error('SendTemplateMessageHandler: the message was not sent', ['case' => $message['caseId'], 'exception' => $failure->getMessage()]);
		if ($message['claim'] !== '') {
			$this->ledger->release(key: $message['claim']);
		}

		return new ActionResult(succeeded: false, error: 'send_message_failed');
	}//end notSent()

	/**
	 * The addresses of the role's holders on the case, or the applicant's without a role.
	 *
	 * @param array<string, mixed> $case The case.
	 * @param string               $role The roleType uuid, or ''.
	 *
	 * @return array<int, string> The addresses.
	 */
	private function recipients(array $case, string $role): array {
		if ($role === '') {
			return $this->contacts->applicantAddresses(caseData: $case);
		}

		$addresses = [];
		$rule = ['strategy' => RoleResolverService::STRATEGY_SINGLE_ROLE, 'roleType' => $role];
		foreach ($this->recipients->roles->resolve(rule: $rule, case: $case) as $participant) {
			$address = $this->addressOf(participant: (string)$participant);
			if ($address !== '') {
				$addresses[] = $address;
			}
		}

		return array_values(array_unique($addresses));
	}//end recipients()

	/**
	 * A participant's address: the participant itself when it is one, else its user's.
	 *
	 * @param string $participant A Nextcloud user id or a contact reference.
	 *
	 * @return string The lowercase address, or ''.
	 */
	private function addressOf(string $participant): string {
		$participant = trim($participant);
		if (filter_var($participant, FILTER_VALIDATE_EMAIL) !== false) {
			return strtolower($participant);
		}

		$address = (string)($this->recipients->users->get($participant)?->getEMailAddress() ?? '');

		return strtolower(trim($address));
	}//end addressOf()

	/**
	 * The ledger key of a send-once message, or '' when it may repeat.
	 *
	 * @param array<string, mixed>                              $actionConfig `onceKey` and optionally `oncePer`.
	 * @param array{case: array<string, mixed>, caseId: string} $subject      The case, and its id.
	 *
	 * @return string The 64-character key.
	 */
	private function claimOf(array $actionConfig, array $subject): string {
		['case' => $case, 'caseId' => $caseId] = $subject;
		$once = trim((string)($actionConfig['onceKey'] ?? ''));
		if ($once === '') {
			return '';
		}

		$per = trim((string)($actionConfig['oncePer'] ?? ''));
		$version = '';
		if ($per !== '' && is_scalar($case[$per] ?? null) === true) {
			$version = (string)$case[$per];
		}

		return hash('sha256', 'dossiq:once:' . $once . ':' . $caseId . ':' . $version);
	}//end claimOf()
}//end class
