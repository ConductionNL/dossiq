<?php

/**
 * The conversation with the resident on a case, as the handler reads it.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-conversation-live-pass/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The thread of the case's Contact tab (board DqZaakContact): the contact
 * moments on the case and the portal messages between the handler and the
 * resident, in one list.
 *
 * WHY A RESIDENT'S PORTAL MESSAGE IS READ HERE, NOT COPIED. A resident's reply
 * from the portal is a `portaalBericht`; it is never a contact moment, which
 * needs an employee who took it. The thread reads both (decision 29 Nov 2026,
 * REQ-PORTAL-RT-01 option b), so nothing synthetic is written.
 *
 * A PORTAL MESSAGE IS PUT IN THE CONTACT MOMENT'S WORDS (`direction`,
 * `notificationChannel` webformulier, `startTime`, `message`, `subject`,
 * `attachmentCount`, `callerIdentification`), so the conversation widget maps
 * both with one set of fields.
 *
 * ONE MESSAGE IS SHOWN ONCE. The portal message dialog can log the message it
 * sends as an outbound webformulier contact moment at the message's own
 * `sentAt`; such a handler message is then shown as that contact moment only.
 *
 * WHO MAY READ. The controller checks the caller may read the case. Contact
 * moments are read as the caller, as the widget read them before. The case's
 * portal messages are read as the system for this one case: a resident's
 * message is written through the portal, where the handler's own RBAC scope
 * does not reach, and every row is checked against the case id.
 *
 * @spec openspec/changes/portal-conversation-live-pass/tasks.md#task-1.1
 */
class CaseResidentThread {
	use SearchesObjects;

	/**
	 * The most rows read per kind.
	 *
	 * @var integer
	 */
	private const LIMIT = 200;

	/**
	 * The channel a portal message travels through, in the contact moment's words.
	 *
	 * @var string
	 */
	public const PORTAL_CHANNEL = 'webformulier';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService OpenRegister access and the configured register and schemas.
	 * @param LoggerInterface          $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The thread of one case, in the order the stores answered (the widget sorts by time).
	 *
	 * @param string $caseId The case, already proven readable by the caller.
	 *
	 * @return array<int, array<string, mixed>> The contact moments as stored, then the portal messages in their words.
	 *
	 * @spec openspec/changes/portal-conversation-live-pass/tasks.md#task-1.1
	 */
	public function forCase(string $caseId): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if (trim($caseId) === '' || $objectService === null || $register === '') {
			return [];
		}

		$moments = $this->contactMoments(objectService: $objectService, register: $register, caseId: $caseId);
		$messages = $this->portalMessages(scope: new PortalCaseScope(objectService: $objectService, register: $register, caseId: $caseId));

		return array_merge($moments, self::messagesNotLogged(messages: $messages, moments: $moments));
	}//end forCase()

	/**
	 * The portal messages not already shown as a logged contact moment, in the contact moment's words.
	 *
	 * @param array<int, array<string, mixed>> $messages The case's portaalBerichten.
	 * @param array<int, array<string, mixed>> $moments  The case's contact moments.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/portal-conversation-live-pass/tasks.md#task-1.1
	 */
	public static function messagesNotLogged(array $messages, array $moments): array {
		$logged = [];
		foreach ($moments as $moment) {
			if (($moment['direction'] ?? '') === 'outbound' && ($moment['notificationChannel'] ?? '') === self::PORTAL_CHANNEL) {
				$logged[] = self::instant(value: $moment['startTime'] ?? null);
			}
		}

		$entries = [];
		foreach ($messages as $message) {
			$outbound = (($message['direction'] ?? '') === 'handler_to_citizen');
			if ($outbound === true && in_array(self::instant(value: $message['sentAt'] ?? null), array_filter($logged), true) === true) {
				continue;
			}

			$entries[] = self::asMoment(message: $message);
		}

		return $entries;
	}//end messagesNotLogged()

	/**
	 * One portal message in the contact moment's words.
	 *
	 * @param array<string, mixed> $message The portaalBericht.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portal-conversation-live-pass/tasks.md#task-1.1
	 */
	public static function asMoment(array $message): array {
		$outbound = (($message['direction'] ?? '') === 'handler_to_citizen');
		$attachments = array_filter((array)($message['attachments'] ?? []), 'is_string');
		$direction = 'inbound';
		$employee = '';
		if ($outbound === true) {
			$direction = 'outbound';
			$employee = (string)($message['senderRef'] ?? '');
		}

		return [
			'id' => (string)($message['id'] ?? ($message['@self']['id'] ?? '')),
			'kind' => 'portaalBericht',
			'direction' => $direction,
			'notificationChannel' => self::PORTAL_CHANNEL,
			'startTime' => (string)($message['sentAt'] ?? ($message['@self']['created'] ?? '')),
			'message' => (string)($message['content'] ?? ''),
			'subject' => (string)($message['subject'] ?? ''),
			'attachmentCount' => count($attachments),
			'callerIdentification' => (string)($message['senderName'] ?? ''),
			'kccEmployeeId' => $employee,
			'readByRecipientAt' => ($message['readByRecipientAt'] ?? null),
		];
	}//end asMoment()

	/**
	 * A moment as a unix time, so the same instant written two ways compares equal.
	 *
	 * @param mixed $value A date-time string.
	 *
	 * @return int|null The unix time, or null when it is no date.
	 */
	private static function instant(mixed $value): ?int {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		$time = strtotime($value);
		if ($time === false) {
			return null;
		}

		return $time;
	}//end instant()

	/**
	 * The contact moments on the case, read as the caller.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param string $register      The register.
	 * @param string $caseId        The case.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function contactMoments(object $objectService, string $register, string $caseId): array {
		$schema = $this->settingsService->getConfigValue('contactmoment_schema');
		if ($schema === '') {
			return [];
		}

		try {
			return $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ['case' => $caseId, '_limit' => self::LIMIT]
			);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the contact moments of a case could not be read', ['reason' => $e->getMessage()]);
			return [];
		}
	}//end contactMoments()

	/**
	 * The portal messages stored against the case, read as the system for this case only.
	 *
	 * @param PortalCaseScope $scope The object service, register and case.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function portalMessages(PortalCaseScope $scope): array {
		$schema = $this->settingsService->getConfigValue('portaal_bericht_schema');
		if ($schema === '') {
			return [];
		}

		try {
			$rows = $this->searchObjectsAsArraysUnscoped(
				objectService: $scope->objectService,
				register: $scope->register,
				schema: $schema,
				filters: ['caseId' => $scope->caseId, '_limit' => self::LIMIT]
			);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the portal messages of a case could not be read', ['reason' => $e->getMessage()]);
			return [];
		}

		return array_values(array_filter($rows, static fn (array $row): bool => ($row['caseId'] ?? null) === $scope->caseId));
	}//end portalMessages()
}//end class
