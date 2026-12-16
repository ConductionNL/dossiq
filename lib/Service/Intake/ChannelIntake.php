<?php

/**
 * What dossiq does with a message integriq routed at a case.
 *
 * Integriq receives on a channel, matches a routing rule and dispatches
 * `IntakeMessageRoutedEvent`, then reads its result slot back. An empty slot
 * makes integriq hold the message with "No app opened a case for this
 * message". That sentence was honest while nothing listened. The moment
 * something listens it becomes a lie, so every path through this class writes
 * to {@see IntakeLog}, which is the page an intake worker already reads.
 *
 * 🔴 WHAT MAKES A SECOND DELIVERY THE SAME MESSAGE IS `channelId` PLUS
 * `externalId`, NEVER integriq's message uuid. `IntakeRoutingService::route()`
 * saves a fresh `intake_message` per delivery, so two deliveries of one Teams
 * post carry two uuids. A duplicate check on the uuid would open a second
 * case, answer the slot, and report success on both. `externalId` is the
 * channel's OWN id for the message and is what survives the retry.
 *
 * 🔴 THE MESSAGE NEVER NAMES THE IDENTITY, THE ASSIGNEE OR THE STATUS. The
 * write runs inside `ObjectService::runAsSystem()`, because a webhook arrives
 * with no Nextcloud session and an anonymous create is fail-closed
 * (OpenRegister #1955). That elevation is why the payload is BUILT here from
 * an allowlist rather than passed through: `runAsSystemIfAvailable()` says in
 * its own docblock to wrap only operations whose inputs come from code, never
 * user-supplied request data, and an inbound channel message is exactly
 * user-supplied request data. So the message may fill a title and a
 * description, and it may not fill an assignee, a status, a grant or a
 * register.
 *
 * 🔴 integriq CALLS ITS TARGET A CASE TYPE AND RESOLVES IT AS A SCHEMA
 * (`SchemaMapper::find()`). dossiq has ONE case schema and holds the case type
 * as an object on `case.caseType`, so the rule's target names the schema and
 * the case type arrives inside the mapped payload. A rule that names no case
 * type, or one this instance does not have, is refused with that sentence
 * rather than opening a case with no type, which would sit outside every
 * status lens with no deadline and look like a working intake.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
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
 * @spec openspec/specs/intake-from-a-channel/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Kernel\Contracts\ChannelIntakeInterface;
use OCA\Dossiq\Service\CommunicationChannel;
use OCA\Dossiq\Service\Email\IntakeLog;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Opens a case for a routed channel message, or refuses it in writing.
 *
 * @spec openspec/specs/intake-from-a-channel/spec.md
 */
class ChannelIntake implements ChannelIntakeInterface {

	use SearchesObjects;

	/**
	 * The fields a message may fill on the case it opens.
	 *
	 * Descriptive only. Everything that decides who may read the case, who
	 * holds it, or where it is in its lifecycle is dossiq's to set, because
	 * the write runs elevated and the values came in off a webhook.
	 *
	 * @var array<int, string>
	 */
	private const ACCEPTED_FIELDS = [
		'title',
		'description',
		'initiatorName',
		'initiatorSourceId',
		'communicationChannel',
	];

	/**
	 * The title a message with nothing to name it gets.
	 *
	 * @var string
	 */
	public const UNTITLED = 'Bericht via kanaal';

	/**
	 * Constructor.
	 *
	 * @param SettingsService     $settingsService Register and schema resolution.
	 * @param IntakeLog           $log             The surface, and the duplicate ledger.
	 * @param LoggerInterface     $logger          Logger.
	 * @param MessageFacts        $facts           What a routed message says about itself.
	 * @param RoutedFilesFiling|null $files        Files the message's files on the case it opens.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IntakeLog $log,
		private readonly LoggerInterface $logger,
		private readonly MessageFacts $facts,
		private readonly ?RoutedFilesFiling $files = null,
	) {
	}//end __construct()

	/**
	 * Whether a routed message is addressed at a dossiq case at all.
	 *
	 * A rule naming another app's schema is not this app's to answer, and
	 * answering it would take a message away from whoever it was for.
	 *
	 * @param string $targetSchema The schema the rule named.
	 *
	 * @return boolean True when it names this app's case schema.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	#[Override]
	public function isForACase(string $targetSchema): bool {
		$target = strtolower(trim($targetSchema));
		if ($target === '') {
			return false;
		}

		$configured = strtolower(trim($this->settingsService->getConfigValue('case_schema')));

		return ($target === 'case' || ($configured !== '' && $target === $configured));
	}//end isForACase()

	/**
	 * Open a case for one routed message, or say why not.
	 *
	 * @param array<string, mixed> $message       The message, as integriq stored it.
	 * @param array<string, mixed> $targetPayload The rule's field mapping, already applied.
	 * @param string               $ruleName      The rule that matched, for the log.
	 * @param array<array-key, mixed> $files         The message's attachments and media, bytes included; filed on a case it opens.
	 *
	 * @return string The case id, or '' when no case was opened.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	#[Override]
	public function caseFor(array $message, array $targetPayload, string $ruleName = '', array $files = []): string {
		$channel = trim((string)($message['channelId'] ?? ''));
		$externalId = trim((string)($message['externalId'] ?? ''));
		$routed = new RoutedMessage(
			message: $message,
			payload: $targetPayload,
			ruleName: $ruleName,
			channel: $channel,
			externalId: $externalId,
			files: $files
		);

		return $this->openOnce(routed: $routed);
	}//end caseFor()

	/**
	 * Open the case of a message once: a message that cannot be recognised is refused, a second delivery answers the first case.
	 *
	 * @param RoutedMessage $routed The message, the rule's mapped payload, its channel and its own id.
	 *
	 * @return string The case id, or '' when none was opened.
	 */
	private function openOnce(RoutedMessage $routed): string {
		$channel = $routed->channel;
		$externalId = $routed->externalId;

		// A message with no channel or no id of its own cannot be recognised
		// on a second delivery. Opening a case for it means accepting that a
		// retry opens another one, so it is refused instead, in writing.
		if ($channel === '' || $externalId === '') {
			$this->refuse(
				routed: $routed,
				reason: 'The message carries no channel or no id of its own, so a second delivery of it '
					. 'could not be told apart from a new message.'
			);
			return '';
		}

		$duplicate = $this->duplicateAnswer(channel: $channel, externalId: $externalId);
		if ($duplicate !== null) {
			return $duplicate;
		}

		return $this->openCase(routed: $routed);
	}//end openOnce()

	/**
	 * The answer for a message this intake cannot or need not open a case for.
	 *
	 * @param string $channel    The channel the message came in on.
	 * @param string $externalId The message's own id on that channel.
	 *
	 * @return string|null '' when the log cannot answer, the existing case id when
	 *                     the message was already handled, null to open a case.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function duplicateAnswer(string $channel, string $externalId): ?string {
		// 🔴 THE DUPLICATE CHECK COMES BEFORE EVERYTHING, AND IT NEEDS A PLACE
		// TO READ. An unprovisioned log cannot answer "have I seen this", and
		// opening a case on an unanswerable question is how a retry silently
		// doubles a citizen's report.
		if ($this->log->isConfigured() === false) {
			$this->logger->warning(
				'ChannelIntake: the intake log is not provisioned, so a channel message was refused rather '
					. 'than opened without a duplicate check',
				['channel' => $channel, 'message' => $externalId]
			);
			return '';
		}

		$seen = $this->log->findChannelEntry(channel: $channel, channelMessageId: $externalId);
		if ($seen !== null) {
			$existing = trim((string)($seen['case'] ?? ''));
			$this->logger->info(
				'ChannelIntake: this message was already handled, so no second case was opened',
				['channel' => $channel, 'message' => $externalId, 'case' => $existing]
			);

			// The same case is answered back, so integriq marks the second
			// delivery routed at the case the first one opened rather than
			// holding it as unanswered.
			return $existing;
		}

		return null;
	}//end duplicateAnswer()

	/**
	 * Open a case for a message not seen before, or say why not.
	 *
	 * @param RoutedMessage $routed The message, its mapped payload, rule, channel and id.
	 *
	 * @return string The case id, or '' when no case was opened.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function openCase(RoutedMessage $routed): string {
		$caseTypeId = $this->caseTypeIdIn(payload: $routed->payload);
		if ($caseTypeId === '') {
			$this->refuse(
				routed: $routed,
				reason: 'The routing rule "' . $routed->ruleName . '" names no case type this instance has. '
					. 'A dossiq rule maps a case type id onto `caseType`.'
			);
			return '';
		}

		$caseId = $this->write(caseTypeId: $caseTypeId, routed: $routed);
		if ($caseId === '') {
			$this->refuse(
				routed: $routed,
				reason: 'The case could not be written. The reason is in the log beside this entry.'
			);
			return '';
		}

		$this->log->recordChannelMessage(
			channel: $routed->channel,
			channelMessageId: $routed->externalId,
			sender: $this->facts->correspondent(message: $routed->message),
			subject: $this->facts->titleFor(message: $routed->message, payload: $routed->payload),
			outcome: IntakeLog::OUTCOME_CASE,
			reason: 'Opened by routing rule "' . $routed->ruleName . '".',
			caseId: $caseId
		);

		// The files go on the case only when this message opened it: a second
		// delivery answers the first case above and files nothing twice.
		$this->files?->fileOn(caseId: $caseId, routed: $routed);

		return $caseId;
	}//end openCase()

	/**
	 * Write the case, elevated, from fields this app chose.
	 *
	 * @param string        $caseTypeId The case type, already resolved.
	 * @param RoutedMessage $routed     The message and the rule's mapped payload.
	 *
	 * @return string The new case's id, or '' when nothing was written.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function write(string $caseTypeId, RoutedMessage $routed): string {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$caseSchema = $this->settingsService->getConfigValue('case_schema');
		if ($this->registerMissing(store: [$objectService, $register, $caseSchema], caseTypeId: $caseTypeId) === true) {
			return '';
		}

		$object = $this->caseObjectFor(caseTypeId: $caseTypeId, routed: $routed);

		try {
			$created = $this->runAsSystemIfAvailable(
				objectService: $objectService,
				operation: fn (): mixed => $objectService->saveObject(
					object: $object,
					options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $caseSchema))
				)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'ChannelIntake: could not open a case for a routed message',
				['caseType' => $caseTypeId, 'error' => $e->getMessage()]
			);
			return '';
		}

		return $this->writtenCaseId(created: $created, caseTypeId: $caseTypeId);
	}//end write()

	/**
	 * Whether the register is unconfigured, logging a warning when it is.
	 *
	 * @param array{0: object|null, 1: string, 2: string} $store      OpenRegister's ObjectService (or null), the
	 *                                                         configured register and the configured case schema.
	 * @param string                                       $caseTypeId The case type, for the log line.
	 *
	 * @return bool True when no case can be written.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function registerMissing(array $store, string $caseTypeId): bool {
		[$objectService, $register, $caseSchema] = $store;
		if ($objectService === null || $register === '' || $caseSchema === '') {
			$this->logger->warning(
				'ChannelIntake: the register is not configured, so a routed message opened no case',
				['caseType' => $caseTypeId]
			);
			return true;
		}

		return false;
	}//end registerMissing()

	/**
	 * The id the written case answered, or '' (logged) when it answered none.
	 *
	 * @param mixed  $created    What the save returned.
	 * @param string $caseTypeId The case type, for the log line.
	 *
	 * @return string The new case's id, or ''.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function writtenCaseId(mixed $created, string $caseTypeId): string {
		$row = $this->objectAsArray(value: $created);
		$caseId = (string)($row['@self']['id'] ?? ($row['id'] ?? ''));
		if ($caseId === '') {
			$this->logger->error(
				'ChannelIntake: the case was written but answered no id, so the message cannot be linked to it',
				['caseType' => $caseTypeId]
			);
			return '';
		}

		return $caseId;
	}//end writtenCaseId()

	/**
	 * The case's `intakeChannel` value for an integriq channel id.
	 *
	 * `intakeChannel` is an enum of dossiq's own channel words, and integriq
	 * names its channels by id (`teams`, `form-submission`, ...). Writing the id
	 * as it came made the case save refuse every channel message, so no routed
	 * message ever opened a case. A channel the enum has a word for gets that
	 * word; any other channel is `other`, and its id stays on the intake log
	 * and on integriq's message.
	 *
	 * @param string $channelId The integriq channel id.
	 *
	 * @return string A value of the case's `intakeChannel` enum.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	public static function intakeChannelOf(string $channelId): string {
		$channelId = strtolower(trim($channelId));

		return match (true) {
			$channelId === 'form-submission' || $channelId === 'forms' => 'forms',
			$channelId === 'email' || str_starts_with($channelId, 'mail') => 'email',
			$channelId === 'website' || $channelId === 'phone' || $channelId === 'post' => $channelId,
			default => 'other',
		};
	}//end intakeChannelOf()

	/**
	 * The case a routed message opens, before it is written.
	 *
	 * @param string        $caseTypeId The case type the message routed to.
	 * @param RoutedMessage $routed     The message and what the channel parsed out of it.
	 *
	 * @return array<string, mixed> The case object.
	 */
	private function caseObjectFor(string $caseTypeId, RoutedMessage $routed): array {
		$message = $routed->message;
		$payload = $routed->payload;
		$object = [
			'title' => $this->facts->titleFor(message: $message, payload: $payload),
			'caseType' => $caseTypeId,
			'intakeChannel' => self::intakeChannelOf(channelId: (string)($message['channelId'] ?? '')),
			// The statutory clock starts the day it came in. `deadline` is
			// dateAdd(startDate, caseType.processingDeadline), so a startDate
			// left out means no deadline at all.
			'startDate' => $this->facts->receivedDate(message: $message),
		] + $this->facts->receivedAtField(message: $message);

		$object = $this->withAcceptedFields(object: $object, payload: $payload);

		// Decision 171: the channel is a slug enum, so a message's words
		// ("E-mail", "brief") become their slug and the words are kept. A word
		// that names no channel writes no channel, never a value the schema
		// refuses, which would lose the whole case.
		$object = $this->withChannelSlug(object: $object);

		return $this->withInitialStatus(
			object: $this->withCorrespondent(object: $object, message: $message),
			caseTypeId: $caseTypeId,
		);
	}//end caseObjectFor()

	/**
	 * The case object with the accepted payload fields copied onto it.
	 *
	 * @param array<string, mixed> $object  The case object.
	 * @param array<string, mixed> $payload What the channel parsed out of the message.
	 *
	 * @return array<string, mixed> The case object.
	 */
	private function withAcceptedFields(array $object, array $payload): array {
		foreach (self::ACCEPTED_FIELDS as $field) {
			$value = ($payload[$field] ?? null);
			if (is_scalar($value) === false) {
				continue;
			}

			$text = trim((string)$value);
			if ($text === '') {
				continue;
			}

			$object[$field] = $text;
		}

		return $object;
	}//end withAcceptedFields()

	/**
	 * The case object with its description and correspondent filled from the message.
	 *
	 * @param array<string, mixed> $object  The case object.
	 * @param array<string, mixed> $message The message as the channel delivered it.
	 *
	 * @return array<string, mixed> The case object.
	 */
	private function withCorrespondent(array $object, array $message): array {
		$description = trim((string)($message['text'] ?? ''));
		if (($object['description'] ?? '') === '' && $description !== '') {
			$object['description'] = $description;
		}

		// 🔴 THE CORRESPONDENT IS WRITTEN AS A FIELD, NOT LEFT IN THE PROSE.
		// Awb 4:3a owes whoever wrote in a confirmation of receipt, and
		// AcknowledgementService reads `initiatorSourceId`. A correspondent
		// living only inside the description is an address no code can reach,
		// which is the defect UnmatchedMailIntake wrote down for mail. NO
		// PERSON RECORD IS CREATED: a handle that wrote in once is not a
		// citizen record, and resolving one to a party dossiq holds is a
		// lookup this change does not do.
		$correspondent = $this->facts->correspondent(message: $message);
		if (($object['initiatorSourceId'] ?? '') === '' && $correspondent !== '') {
			$object['initiatorSourceId'] = $correspondent;
			$object['initiatorType'] = 'contact';
		}

		return $object;
	}//end withCorrespondent()

	/**
	 * The case object with the case type's initial status.
	 *
	 * @param array<string, mixed> $object     The case object.
	 * @param string               $caseTypeId The case type the message routed to.
	 *
	 * @return array<string, mixed> The case object.
	 */
	private function withInitialStatus(array $object, string $caseTypeId): array {
		// A case with no status is off every status-filtered lens, has no
		// available transitions and reads as Unknown in the header. The status
		// comes from the case TYPE and never from the message.
		$initial = $this->initialStatusOf(caseTypeId: $caseTypeId);
		if ($initial !== '') {
			$object['status'] = $initial;
		}

		return $object;
	}//end withInitialStatus()

	/**
	 * The case object with its channel words turned into a slug, the words
	 * kept beside it (decision 171). An object without a channel is unchanged.
	 *
	 * @param array<string, mixed> $object The case object.
	 *
	 * @return array<string, mixed> The case object.
	 */
	private function withChannelSlug(array $object): array {
		$fields = array_filter(
			(new CommunicationChannel())->normalise(value: ($object['communicationChannel'] ?? null)),
			static fn ($value): bool => $value !== null
		);
		unset($object['communicationChannel']);

		return array_merge($object, $fields);
	}//end withChannelSlug()

	/**
	 * The case type the rule mapped, when this instance has it.
	 *
	 * @param array<string, mixed> $payload The rule's mapped payload.
	 *
	 * @return string The case type id, or '' when it names none or none resolves.
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function caseTypeIdIn(array $payload): string {
		$caseTypeId = trim((string)($payload['caseType'] ?? ''));
		if ($caseTypeId === '') {
			return '';
		}

		if ($this->caseType(caseTypeId: $caseTypeId) === null) {
			return '';
		}

		return $caseTypeId;
	}//end caseTypeIdIn()

	/**
	 * The case type object, read elevated, or null when it is not there.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * 🔴 IT CATCHES NOTHING, DELIBERATELY. A case type that is not there comes
	 * back as null from `findObjectAsArray()`, which is the answer this method
	 * exists to give, and it becomes a refusal a handler can read. Anything
	 * else that throws here is the register being unreachable, and swallowing
	 * that would turn "I could not look" into "there is no such case type",
	 * which is a different sentence and a wrong one. The listener catches it,
	 * the slot stays empty, and integriq holds the message until somebody can
	 * look again.
	 *
	 * @return array<string, mixed>|null The case type, or null when it is not there.
	 */
	private function caseType(string $caseTypeId): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_type_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return $this->runAsSystemIfAvailable(
			objectService: $objectService,
			operation: fn (): ?array => $this->findObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $caseTypeId
			)
		);
	}//end caseType()

	/**
	 * The status a case of this type starts in.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * @return string The status, or '' when the type declares none.
	 */
	private function initialStatusOf(string $caseTypeId): string {
		$caseType = $this->caseType(caseTypeId: $caseTypeId);

		return trim((string)($caseType['initialStatus'] ?? ''));
	}//end initialStatusOf()

	/**
	 * Record a refusal where the intake worker reads it.
	 *
	 * @param RoutedMessage $routed The message, its channel and its id.
	 * @param string        $reason Why, in a sentence a handler can read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function refuse(RoutedMessage $routed, string $reason): void {
		$this->logger->warning(
			'ChannelIntake: a routed message opened no case',
			['channel' => $routed->channel, 'message' => $routed->externalId, 'reason' => $reason]
		);

		$this->log->recordChannelMessage(
			channel: $routed->channel,
			channelMessageId: $routed->externalId,
			sender: $this->facts->correspondent(message: $routed->message),
			subject: $this->facts->titleFor(message: $routed->message, payload: []),
			outcome: IntakeLog::OUTCOME_REFUSED,
			reason: $reason
		);
	}//end refuse()

	/**
	 * Coerce whatever the object service answered into an array.
	 *
	 * @param mixed $value The answer.
	 *
	 * @return array<string, mixed> The row, or an empty array.
	 */
	private function objectAsArray(mixed $value): array {
		return ($this->objectToArrayOrNull(value: $value) ?? []);
	}//end objectAsArray()
}//end class
