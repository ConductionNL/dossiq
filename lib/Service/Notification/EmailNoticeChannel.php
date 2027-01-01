<?php

/**
 * Dossiq e-mail notice channel.
 *
 * A requester notice as an e-mail through TermNoticeSender, to the address the
 * caller holds or the case carries. Moved out of RequesterNoticeSender
 * unchanged (method-decomposition 8gh); the sender keeps the order of the
 * channels (REQ-WRN-002).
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
use OCA\Dossiq\Service\Email\CaseContactDirectory;
use OCA\Dossiq\Service\Term\TermNotice as MailedNotice;
use OCA\Dossiq\Service\Term\TermNoticeSender;

/**
 * Delivers one notice by e-mail, or says why it could not.
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class EmailNoticeChannel {

	/**
	 * Constructor.
	 *
	 * @param TermNoticeSender     $email    The e-mail transport (opt-out first, once per notice).
	 * @param CaseContactDirectory $contacts The addresses registered on a case; the directory reads no store.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly TermNoticeSender $email,
		private readonly CaseContactDirectory $contacts = new CaseContactDirectory(),
	) {
	}//end __construct()

	/**
	 * E-mail through TermNoticeSender, to the address the caller holds or the case carries.
	 *
	 * @param array<string, mixed> $case   The case row.
	 * @param array<string, mixed> $notice The notice.
	 *
	 * @return array<string, mixed>|null Null when no address is known.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function deliver(array $case, array $notice): ?array {
		$address = $this->addressFor(case: $case, given: $notice['recipient']);
		if ($address === '') {
			return null;
		}

		try {
			$dispatch = $this->email->send(notice: self::mailed(case: $case, notice: ['recipient' => $address] + $notice));
		} catch (NoticeNotSentException $e) {
			return ['sent' => false, 'reasonCode' => $e->getReasonCode(), 'reason' => $e->getMessage()];
		}

		return $this->emailAnswer(dispatch: $dispatch);
	}//end deliver()

	/**
	 * The notice as mailed to its recipient.
	 *
	 * @param array<string, mixed> $case   The case row.
	 * @param array<string, mixed> $notice The notice, its recipient the address it goes to.
	 *
	 * @return MailedNotice
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 */
	private static function mailed(array $case, array $notice): MailedNotice {
		return new MailedNotice(
			template: $notice['template'],
			instanceId: $notice['instanceId'],
			recipient: $notice['recipient'],
			caseRef: (string)($case['id'] ?? ''),
			subject: $notice['subject'],
			body: $notice['body'],
			dedupeKey: $notice['dedupeKey'],
			case: $case,
		);
	}//end mailed()

	/**
	 * The sent answer for an e-mail dispatch.
	 *
	 * @param array<string, mixed> $dispatch The dispatch answer.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
}//end class
