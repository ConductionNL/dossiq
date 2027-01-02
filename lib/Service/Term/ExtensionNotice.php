<?php

/**
 * Dossiq ExtensionNotice.
 *
 * Tells the requester that their term was extended, with the reason and the
 * new end date (Woo art. 4.4 lid 2: the body extends once by two weeks and
 * tells the requester so, with reasons, before the first term ends).
 *
 * Called right after the extension, by AssessedCaseController::extendDeadline()
 * once CaseTypeTerm::extendTermOfCase() answered, never from a listener
 * nobody dispatches. The extension stands when the notice cannot go out: the
 * answer says so, and the case carries the not-sent record, so the handler can
 * tell the requester another way before the original term ends (REQ-WRN-005).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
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
 * @spec openspec/specs/burger-notifications/spec.md#requirement-an-extension-reaches-the-requester-with-its-reason-req-wrn-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Exception\NoticeNotSentException;
use OCA\Dossiq\Kernel\Contracts\ExtensionNoticeInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\TermNotificationService;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Sends the extension notice and answers whether it went out.
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-an-extension-reaches-the-requester-with-its-reason-req-wrn-005
 */
class ExtensionNotice implements ExtensionNoticeInterface {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService            $settings      The register, the case schema and the object service.
	 * @param TermNotificationService $notifications Renders the extension letter and hands it to the sender.
	 * @param LoggerInterface            $logger        Logger.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly TermNotificationService $notifications,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Tell the requester of a case that its term was extended.
	 *
	 * @param string $caseId     The case UUID.
	 * @param string $instanceId The extended term instance.
	 * @param string $reason     Why the term was extended.
	 * @param string $newEnd     The new end date (Y-m-d).
	 *
	 * @return array{noticeStatus: string, noticeChannel: string, noticeReasonCode: string, noticeReason: string}
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-an-extension-reaches-the-requester-with-its-reason-req-wrn-005
	 */
	#[Override]
	public function tell(string $caseId, string $instanceId, string $reason, string $newEnd): array {
		return $this->tellOn(
			case: $this->caseRow(caseId: $caseId),
			extension: ['caseId' => $caseId, 'instanceId' => $instanceId, 'reason' => $reason, 'newEnd' => $newEnd]
		);
	}//end tell()

	/**
	 * Send the extension notice on the case row and answer what became of it.
	 *
	 * @param array<string, mixed>  $case      The case row.
	 * @param array<string, string> $extension The `caseId`, the extended `instanceId`, the `reason` and the `newEnd` date.
	 *
	 * @return array{noticeStatus: string, noticeChannel: string, noticeReasonCode: string, noticeReason: string}
	 */
	private function tellOn(array $case, array $extension): array {
		try {
			$payload = $this->send(case: $case, extension: $extension);
		} catch (NoticeNotSentException $e) {
			return $this->notSent(code: $e->getReasonCode(), reason: $e->getMessage());
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: the extension notice could not be sent', ['case' => $extension['caseId'], 'exception' => $e]);
			return $this->notSent(code: 'send-failed', reason: 'The extension notice could not be sent.');
		}

		return $this->sent(channel: (string)($payload['dispatch']['channel'] ?? ''));
	}//end tellOn()

	/**
	 * Send the extension notice through the notification service.
	 *
	 * @param array<string, mixed>  $case      The case row.
	 * @param array<string, string> $extension The extension.
	 *
	 * @return array<string, mixed> What the notification service answered.
	 *
	 * @throws NoticeNotSentException When the notice is not sent for a known reason.
	 * @throws Throwable              When sending fails otherwise.
	 */
	private function send(array $case, array $extension): array {
		return $this->notifications->sendTermijnNotification(
			[
				'type' => 'extension',
				'termijnInstanceId' => $extension['instanceId'],
				'recipientUserId' => '',
				'context' => self::noticeData(case: $case, extension: $extension),
			],
			$case,
		);
	}//end send()

	/**
	 * The fields the extension notice fills in: the case number, the reason, the new end date and its dedupe key.
	 *
	 * @param array<string, mixed> $case      The case.
	 * @param array<string, string> $extension The extension.
	 *
	 * @return array<string, string> The notice data.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-an-extension-reaches-the-requester-with-its-reason-req-wrn-005
	 */
	private static function noticeData(array $case, array $extension): array {
		return [
			'case' => (string)($case['identifier'] ?? $extension['caseId']),
			'reason' => $extension['reason'],
			'newEinddatum' => $extension['newEnd'],
			'dedupeKey' => 'extension|' . $extension['instanceId'] . '|' . $extension['newEnd'],
		];
	}//end noticeData()

	/**
	 * The case row, read as the system; just its id when it cannot be read.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed> The case row.
	 */
	private function caseRow(string $caseId): array {
		$objectService = $this->settings->getObjectService();
		$register = $this->settings->getConfigValue('register');
		$schema = $this->settings->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return ['id' => $caseId];
		}

		try {
			$row = $this->readAsSystem(objectService: $objectService, where: ['register' => $register, 'schema' => $schema, 'caseId' => $caseId]);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the case behind an extension notice could not be read', ['case' => $caseId]);
			$row = null;
		}

		return self::withId(row: $row, caseId: $caseId);
	}//end caseRow()

	/**
	 * Read the case row as the system when that is available.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param array{register: string, schema: string, caseId: string} $where The register, the case schema and the case UUID.
	 *
	 * @return mixed The case row, or null when not found.
	 *
	 * @throws Throwable When the read fails.
	 */
	private function readAsSystem(object $objectService, array $where): mixed {
		['register' => $register, 'schema' => $schema, 'caseId' => $caseId] = $where;
		return $this->runAsSystemIfAvailable(
			objectService: $objectService,
			operation: fn (): ?array => $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $caseId)
		);
	}//end readAsSystem()

	/**
	 * The case row with its id set, or just the id when there is no row.
	 *
	 * @param mixed  $row    The row read, or null.
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed>
	 */
	private static function withId(mixed $row, string $caseId): array {
		if (is_array($row) === false) {
			return ['id' => $caseId];
		}

		$row['id'] = (string)($row['id'] ?? $caseId);
		return $row;
	}//end withId()

	/**
	 * The notice part of the extension answer for a notice that went out.
	 *
	 * @param string $channel The channel it went through, or ''.
	 *
	 * @return array{noticeStatus: string, noticeChannel: string, noticeReasonCode: string, noticeReason: string}
	 */
	private function sent(string $channel): array {
		return [
			'noticeStatus' => 'sent',
			'noticeChannel' => $channel,
			'noticeReasonCode' => '',
			'noticeReason' => '',
		];
	}//end sent()

	/**
	 * The notice part of the extension answer for a notice that did not go out.
	 *
	 * @param string $code   Why not.
	 * @param string $reason The sentence.
	 *
	 * @return array{noticeStatus: string, noticeChannel: string, noticeReasonCode: string, noticeReason: string}
	 */
	private function notSent(string $code, string $reason): array {
		return [
			'noticeStatus' => 'not-sent',
			'noticeChannel' => '',
			'noticeReasonCode' => $code,
			'noticeReason' => $reason,
		];
	}//end notSent()
}//end class
