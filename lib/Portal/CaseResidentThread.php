<?php

/**
 * The conversation with the resident on a case, as the handler reads it.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 * @author   Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 * @spec     openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The thread of the case's Contact tab (board DqCaseContact): the contact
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
 * WHO WROTE AN OUTGOING ENTRY is named in `authorName`: the employee's
 * display name, or, for a portal message the organisation sent (its sender is
 * no Nextcloud user, such as the municipality's automatic receipt), the sender
 * name the message stores. Without it the thread printed the sender's id.
 *
 * ONE MESSAGE IS SHOWN ONCE. The portal message dialog can log the message it
 * sends as an outbound webformulier contact moment at the message's own
 * `sentAt`; such a handler message is then shown as that contact moment only.
 *
 * WHO MAY READ. Only a signed-in user who may read the case gets a thread.
 * Contact moments are then read as that user, as the widget read them before.
 * The case's portal messages are read as the system for this one case: a
 * resident's message is written through the portal, where the handler's own
 * RBAC scope does not reach, and every row is checked against the case id.
 *
 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
 */
class CaseResidentThread {
	use SearchesObjects;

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
	 * @param CaseAccessQuestionInterface $caseAccessGuard The per-case read check.
	 * @param IUserSession             $userSession     Who is asking.
	 * @param LoggerInterface          $logger          Where an unreadable store is reported.
	 * @param IUserManager             $userManager     Display names of the employees who wrote.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The thread of one case for the signed-in reader, or null when they may not read the case.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>>|null The contact moments as stored, then the portal messages in their words.
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
	 */
	public function forReader(string $caseId): ?array {
		$user = $this->userSession->getUser();
		if ($user === null || $this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user) === false) {
			return null;
		}

		$moments = $this->rowsOf(schemaKey: 'contactmoment_schema', filters: ['case' => $caseId], asSystem: false);
		$messages = array_filter(
			$this->rowsOf(schemaKey: 'portaal_bericht_schema', filters: ['caseId' => $caseId], asSystem: true),
			static fn (array $row): bool => ($row['caseId'] ?? null) === $caseId
		);

		return array_map(
			fn (array $entry): array => $this->withAuthorName(entry: $entry),
			array_merge($moments, self::messagesNotLogged(messages: array_values($messages), moments: $moments))
		);
	}//end forReader()

	/**
	 * An outgoing entry with `authorName`: the employee's display name, else the sender name a portal message
	 * stores (an organisation sender is no Nextcloud user), else the id as stored. Incoming entries are unchanged.
	 *
	 * @param array<string, mixed> $entry A contact moment, or a portal message in its words.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
	 */
	public function withAuthorName(array $entry): array {
		if (($entry['direction'] ?? '') !== 'outbound') {
			return $entry;
		}

		$uid = trim((string)($entry['kccEmployeeId'] ?? ''));
		$name = null;
		if ($uid !== '') {
			$name = $this->userManager->getDisplayName($uid);
		}

		$stored = trim((string)($entry['callerIdentification'] ?? ''));
		if ($name === null && ($entry['kind'] ?? '') === 'portaalBericht' && $stored !== '') {
			$name = $stored;
		}

		$entry['authorName'] = ($name ?? $uid);

		return $entry;
	}//end withAuthorName()

	/**
	 * The portal messages not already shown as a logged contact moment, in the contact moment's words.
	 *
	 * @param array<int, array<string, mixed>> $messages The case's portaalBerichten.
	 * @param array<int, array<string, mixed>> $moments  The case's contact moments.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
	 */
	public static function messagesNotLogged(array $messages, array $moments): array {
		$logged = [];
		foreach ($moments as $moment) {
			if (($moment['direction'] ?? '') === 'outbound' && ($moment['notificationChannel'] ?? '') === self::PORTAL_CHANNEL) {
				$logged[] = self::instant(value: $moment['startTime'] ?? null);
			}
		}

		$logged = array_filter($logged);
		$entries = [];
		foreach ($messages as $message) {
			$outbound = (($message['direction'] ?? '') === 'handler_to_citizen');
			if ($outbound === true && in_array(self::instant(value: $message['sentAt'] ?? null), $logged, true) === true) {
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
	 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
	 */
	public static function asMoment(array $message): array {
		$direction = 'inbound';
		$employee = '';
		if (($message['direction'] ?? '') === 'handler_to_citizen') {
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
			'attachmentCount' => count(array_filter((array)($message['attachments'] ?? []), 'is_string')),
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
		$time = false;
		if (is_string($value) === true && trim($value) !== '') {
			$time = strtotime($value);
		}

		if ($time === false) {
			return null;
		}

		return $time;
	}//end instant()

	/**
	 * The rows of one configured schema in the app's register; none when the store cannot answer.
	 *
	 * @param string               $schemaKey The setting that names the schema.
	 * @param array<string, mixed> $filters   The object-field filters.
	 * @param bool                 $asSystem  Whether to read past the caller's scope.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rowsOf(string $schemaKey, array $filters, bool $asSystem): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue($schemaKey);
		if ($objectService === null || $register === '' || $schema === '') {
			return [];
		}

		$filters['_limit'] = 200;
		try {
			if ($asSystem === true) {
				return $this->searchObjectsAsArraysUnscoped(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
			}

			return $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the resident thread could not read '.$schemaKey, ['reason' => $e->getMessage()]);
			return [];
		}
	}//end rowsOf()
}//end class
