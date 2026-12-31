<?php

/**
 * What happens to a mail the shared mailbox cannot place.
 *
 * 🔴 UNTIL NOW, NOTHING. The inbound poller matched a mail to a case by a tag
 * in its subject and, when that failed, did `continue`. No case, no task, no
 * log line, not even at debug. A citizen who replies without the tag, or writes
 * in for the first time, disappears into an inbox nobody is measured on. Every
 * competitor turns that mail into work; dossiq turned it into silence.
 *
 * The fix is an OPT-IN, and that matters. `email-case-matching` design decision
 * D4 recorded "strict no auto-create", and it was right about the thing it was
 * protecting against: a mailbox that silently manufactures cases out of spam is
 * worse than one that drops them. So creation happens only when an
 * administrator names a fallback case type, and the setting is empty by
 * default. An instance that names none behaves exactly as it does today.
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
 * @spec openspec/specs/email-case-matching/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\UnmatchedMailIntakeInterface;
use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Service\CaseType\CaseTypeHandling;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Turns a mail nothing matched into a case of the configured fallback type.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/email-case-matching/spec.md
 */
class UnmatchedMailIntake implements UnmatchedMailIntakeInterface {

	/**
	 * The app-config key naming the case type an unmatched mail becomes.
	 */
	public const FALLBACK_CASE_TYPE_KEY = 'email_fallback_case_type';

	/**
	 * The title a mail with no subject gets.
	 */
	private const UNTITLED = 'Bericht zonder onderwerp';

	/**
	 * Constructor.
	 *
	 * @param SettingsService  $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param AssigneeResolver $assignees       The app's one answer to who work goes to.
	 * @param IAppConfig       $appConfig       Instance configuration.
	 * @param LoggerInterface  $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly AssigneeResolver $assignees,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether this instance turns unmatched mail into cases.
	 *
	 * @return boolean True when a fallback case type is configured.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	public function isConfigured(): bool {
		return ($this->fallbackCaseTypeId() !== '');
	}//end isConfigured()

	/**
	 * The case type an unmatched mail becomes a case of.
	 *
	 * @return string The case type id, or '' when the instance names none.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	public function fallbackCaseTypeId(): string {
		return trim(
			$this->appConfig->getValueString(AppIdentity::APP_ID, self::FALLBACK_CASE_TYPE_KEY, '')
		);
	}//end fallbackCaseTypeId()

	/**
	 * File an unmatched mail as a new case.
	 *
	 * @param array<string, mixed> $message The normalised message row.
	 *
	 * @return string|null The new case's id, or `null` when nothing was created.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	#[Override]
	public function caseFor(array $message): ?string {
		$caseTypeId = $this->fallbackCaseTypeId();
		if ($caseTypeId === '') {
			return null;
		}

		$store = $this->caseStore(caseTypeId: $caseTypeId);
		if ($store === null) {
			return null;
		}

		$caseId = $this->file(store: $store, payload: $this->payloadFor(message: $message, caseTypeId: $caseTypeId));
		if ($caseId !== null) {
			$this->logger->info('UnmatchedMailIntake: filed an unmatched mail as case {case}', ['case' => $caseId, 'caseType' => $caseTypeId]);
		}

		return $caseId;
	}//end caseFor()

	/**
	 * Where the case is written, or null when the register is not configured.
	 *
	 * @param string $caseTypeId The fallback case type.
	 *
	 * @return array{objectService: object, register: string, schema: string, caseType: string}|null The store.
	 */
	private function caseStore(string $caseTypeId): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$caseSchema = $this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $caseSchema === '') {
			$this->logger->warning(
				'UnmatchedMailIntake: a fallback case type is configured but the register is not, '
					. 'so the mail stays in the mailbox',
				['caseType' => $caseTypeId]
			);
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $caseSchema, 'caseType' => $caseTypeId];
	}//end caseStore()

	/**
	 * The case a mail becomes.
	 *
	 * @param array<string, mixed> $message    The normalised message row.
	 * @param string               $caseTypeId The fallback case type.
	 *
	 * @return array<string, mixed> The case.
	 */
	private function payloadFor(array $message, string $caseTypeId): array {
		$payload = [
			'title' => $this->titleFor(message: $message),
			'description' => $this->descriptionFor(message: $message),
			'caseType' => $caseTypeId,
			// The channel is not a guess: this poller reads one mailbox.
			'intakeChannel' => 'email',
			'assignee' => $this->assigneeFor(caseTypeId: $caseTypeId),
		];

		// 🔴 THE SENDER IS THE ONLY ADDRESS THIS CASE WILL EVER HAVE, so it is
		// written as a field rather than left in the description. Awb 4:3a owes
		// this sender a confirmation of receipt, and until this line the
		// address existed only inside a prose sentence no code could read:
		// `AcknowledgementService` would refuse every mail-filed case for
		// having nowhere to send to. `initiatorSourceId` is the schema's own
		// place for "the initiator's reference in its source", and for a
		// message that arrived by mail that reference is the address it came
		// from.
		$sender = $this->senderAddress(message: $message);
		if ($sender !== '') {
			$payload['initiatorSourceId'] = $sender;
			$payload['initiatorType'] = 'contact';
		}

		return $payload;
	}//end payloadFor()

	/**
	 * Write the case and answer its id, or null when it was not written or answered no id.
	 *
	 * @param array{objectService: object, register: string, schema: string, caseType: string} $store   Where the case is written.
	 * @param array<string, mixed>                                                               $payload The case.
	 *
	 * @return string|null The new case's id.
	 */
	private function file(array $store, array $payload): ?string {
		try {
			$created = $store['objectService']->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $store['register'], schema: $store['schema']))
			);
		} catch (Throwable $e) {
			$this->logger->error('UnmatchedMailIntake: could not file the mail as a case', ['caseType' => $store['caseType'], 'error' => $e->getMessage()]);
			return null;
		}

		return $this->createdCaseId(store: $store, created: $created);
	}//end file()

	/**
	 * The id of the case the store answered, or null, logged, when it answered none.
	 *
	 * @param array<string, mixed> $store   Where the case was written, and its case type.
	 * @param mixed                $created What the store answered.
	 *
	 * @return string|null The case id.
	 */
	private function createdCaseId(array $store, mixed $created): ?string {
		$caseId = $this->assignees->caseId(case: $this->normaliseObjectRow(row: $created));
		if ($caseId === '') {
			$this->logger->error(
				'UnmatchedMailIntake: the case was written but answered no id, so the mail cannot be linked to it',
				['caseType' => $store['caseType']]
			);
			return null;
		}

		return $caseId;
	}//end createdCaseId()

	/**
	 * The address this mail came from, when it is one.
	 *
	 * @param array<string, mixed> $message The normalised message row.
	 *
	 * @return string The lowercased address, or '' when the row names none.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	private function senderAddress(array $message): string {
		$from = trim((string)($message['from'] ?? ''));
		if ($from === '') {
			return '';
		}

		// A From header is often `Naam <adres@example.nl>`. Take the address.
		if (preg_match('/<([^>]+)>/', $from, $matches) === 1) {
			$from = trim($matches[1]);
		}

		if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
			return '';
		}

		return strtolower($from);
	}//end senderAddress()

	/**
	 * The title the case takes from the mail.
	 *
	 * @param array<string, mixed> $message The message row.
	 *
	 * @return string The title, within the schema's 255.
	 */
	private function titleFor(array $message): string {
		$subject = trim((string)($message['subject'] ?? ''));
		if ($subject === '') {
			return self::UNTITLED;
		}

		return mb_substr($subject, 0, 255);
	}//end titleFor()

	/**
	 * What the case says about where it came from.
	 *
	 * The sender and the date, because the first question a handler asks of a
	 * case that appeared on its own is who sent it.
	 *
	 * @param array<string, mixed> $message The message row.
	 *
	 * @return string The description.
	 */
	private function descriptionFor(array $message): string {
		$from = trim((string)($message['from'] ?? ''));
		$sentAt = trim((string)($message['sentAt'] ?? ''));

		$lines = ['Deze zaak is aangemaakt uit een e-mail aan de functionele mailbox.'];
		if ($from !== '') {
			$lines[] = 'Afzender: ' . $from;
		}

		if ($sentAt !== '') {
			$lines[] = 'Verzonden: ' . $sentAt;
		}

		return implode("\n", $lines);
	}//end descriptionFor()

	/**
	 * Who the new case goes to.
	 *
	 * The case type's `defaultAssignee`, resolved through the same rule every
	 * other assignment uses. It is read here rather than left to the store
	 * because the schema's prefill maps `defaultAssignee` onto `assignee` at
	 * FORM time, and no form is involved: a case filed by a background job that
	 * left it to the prefill would arrive with nobody on it.
	 *
	 * @param string $caseTypeId The fallback case type.
	 *
	 * @return string The principal, or '' when the type names none.
	 */
	private function assigneeFor(string $caseTypeId): string {
		$source = $this->caseTypeSource();
		if ($source === null) {
			return '';
		}

		[$objectService, $register, $schema] = $source;
		try {
			$caseType = $objectService->find($caseTypeId, new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->debug('UnmatchedMailIntake: could not read the fallback case type', ['caseType' => $caseTypeId, 'error' => $e->getMessage()]);
			return '';
		}

		return $this->defaultAssigneeOf(row: $this->normaliseObjectRow(row: $caseType));
	}//end assigneeFor()

	/**
	 * The object service, register and case type schema, when all are configured.
	 *
	 * @return array{0: object, 1: mixed, 2: mixed}|null Null when one is missing.
	 */
	private function caseTypeSource(): array|null {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_type_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end caseTypeSource()

	/**
	 * The principal a case type assigns new cases to.
	 *
	 * @param array<string, mixed> $row The case type.
	 *
	 * @return string The principal, or '' when the type names none.
	 */
	private function defaultAssigneeOf(array $row): string {
		// Through CaseTypeHandling, so the block an administrator filled in on
		// the case type wins and `defaultAssignee` is the fallback for a type
		// nobody has migrated. Reading the raw property here is how one of the
		// three readers of this value kept answering the old one.
		return $this->assignees->resolve(
			primary: $this->assignees->referenceId(
				value: (new CaseTypeHandling())->defaultHandler(caseType: $row)
			),
			fallback: '',
			case: []
		);
	}//end defaultAssigneeOf()

	/**
	 * Normalise one store answer into a plain row.
	 *
	 * @param mixed $row The answer.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function normaliseObjectRow(mixed $row): array {
		return (new SerialisedResult())->arrayOf(value: $row);
	}//end normaliseObjectRow()
}//end class
