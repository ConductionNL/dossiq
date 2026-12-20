<?php

/**
 * Dossiq status type unique name listener.
 *
 * A case type's statuses each carry their own name: two statuses called
 * "In behandeling" on one case type cannot be told apart in the status list,
 * the case page or a rule ("If status In behandeling is entered"). The status
 * form already refuses a duplicate name through its `unique` override, but a
 * save through the API or an import never sees that form, so the store itself
 * refuses it here, on OpenRegister's pre-persist, stoppable events. The same
 * name on another case type stays allowed (#6409).
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCP\EventDispatcher\IEventListener;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Refuses a status whose name its case type already gives another status.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md
 */
class StatusTypeUniqueNameListener implements IEventListener {

	/**
	 * The code a refused save carries in `errors.codes`.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'statusType.nameTaken';

	/**
	 * Wire the status schema, the store the siblings are read from, the
	 * refusal's words and the log.
	 *
	 * @param SettingsServiceInterface $settingsService Names the status type schema.
	 * @param CaseTypeStore            $store           Reads the other statuses of the case type.
	 * @param IL10N                    $l10n            Words the refusal.
	 * @param LoggerInterface          $logger          Notes a refusal or an unreadable store.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTypeStore $store,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check a status on its way into the store, with the row it replaces.
	 *
	 * @param Event $event A pre-persist create or update; anything else passes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function handle(Event $event): void {
		$check = new PreSaveCheck(logger: $this->logger);
		$check->inspect(event: $event, inspect: $this->inspect(...));
	}//end handle()

	/**
	 * Refuse the save when a sibling status already carries its name.
	 *
	 * An update that keeps the name its own stored row has is left alone, so a
	 * reorder or a recolour of a status stored before this rule still saves.
	 * The stored name is read from the case type's rows, not from the event's
	 * old object: on some request paths that object already holds the new
	 * name, which let a rename to a sibling's name through (case-types CT-16e).
	 *
	 * Names are compared language by language. The page's row Edit writes the
	 * reader's language only (`X-Translation-Target-Language`), so an English
	 * reader's rename lands in `name.en` and leaves `name.nl` as it was; reading
	 * one language only took that rename for "keeps its name" (CT-16e, again).
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The stoppable event.
	 * @param ObjectEntity                            $entity The entity being written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function inspect(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = $this->statusPayload(entity: $entity);
		$caseType = $this->store->referenceId(value: ($payload['caseType'] ?? null));
		$name = ($payload['name'] ?? null);
		if ($caseType === '' || $this->key(value: $name) === '') {
			return;
		}

		$self = (string)($entity->getUuid() ?? '');
		$clash = $this->clashWith(siblings: $this->siblings(caseTypeId: $caseType), status: ['id' => $self, 'name' => $name]);
		if ($clash !== '') {
			$this->refuse(event: $event, name: $clash);
			$this->logger->info('Dossiq: refused a status save whose name the case type already has', ['caseType' => $caseType, 'status' => $self]);
		}
	}//end inspect()

	/**
	 * The payload of a status-type save, or an empty one for any other save.
	 *
	 * @param ObjectEntity $entity The entity being written.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function statusPayload(ObjectEntity $entity): array {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'status name check');
		$expected = (string)$this->settingsService->getConfigValue('status_type_schema');
		if ($payload === null || (new SchemaMembership())->belongsTo(object: $payload, expected: $expected) === false) {
			return [];
		}

		return $payload;
	}//end statusPayload()

	/**
	 * The name the status would share with another status of its case type.
	 *
	 * A status that keeps its own stored name in every language never clashes.
	 *
	 * @param array<int, array<string, mixed>> $siblings The case type's stored statuses.
	 * @param array{id: string, name: mixed}   $status   The status's id and incoming name.
	 *
	 * @return string The clashing name, or '' when none clashes.
	 */
	private function clashWith(array $siblings, array $status): string {
		if ($this->keepsName(siblings: $siblings, self: $status['id'], name: $status['name']) === true) {
			return '';
		}

		$others = array_filter($siblings, fn (array $row): bool => $this->store->rowId(row: $row) !== $status['id']);
		return $this->firstClash(others: $others, name: $status['name']);
	}//end clashWith()

	/**
	 * The first name another status of the case type already has, in any language.
	 *
	 * @param array<int, array<string, mixed>> $others The case type's other stored statuses.
	 * @param mixed                            $name   The incoming name: a string or a language map.
	 *
	 * @return string The clashing name, or '' when none clashes.
	 */
	private function firstClash(array $others, $name): string {
		foreach ($others as $row) {
			$clash = $this->clash(name: $name, other: ($row['name'] ?? null));
			if ($clash !== '') {
				return $clash;
			}
		}

		return '';
	}//end firstClash()

	/**
	 * Whether the status's own stored row in this case type has the same name
	 * in every language.
	 *
	 * @param array<int, array<string, mixed>> $siblings The case type's stored statuses.
	 * @param string                           $self     The status's id.
	 * @param mixed                            $name     The incoming name: a string or a language map.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function keepsName(array $siblings, string $self, mixed $name): bool {
		if ($self === '') {
			return false;
		}

		foreach ($siblings as $row) {
			if ($this->store->rowId(row: $row) !== $self) {
				continue;
			}

			$stored = ($row['name'] ?? null);
			foreach ($this->languages(left: $name, right: $stored) as $language) {
				if ($this->key(value: $name, language: $language) !== $this->key(value: $stored, language: $language)) {
					return false;
				}
			}

			return true;
		}

		return false;
	}//end keepsName()

	/**
	 * The case type's stored statuses, or none when they cannot be read: a
	 * check that cannot be made does not block the save.
	 *
	 * @param string $caseTypeId The case type uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function siblings(string $caseTypeId): array {
		try {
			return array_values(array_filter($this->store->rowsOfType(schemaKey: 'status_type_schema', caseTypeId: $caseTypeId), 'is_array'));
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the statuses of a case type could not be read, the status name was not checked',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end siblings()

	/**
	 * The text of a name two statuses clash on, in the language either one
	 * reads the same in, or '' when they read differently in every language.
	 *
	 * @param mixed $name  The incoming name: a string or a language map.
	 * @param mixed $other A sibling's stored name.
	 *
	 * @return string The incoming name's text in the clashing language, or ''.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function clash(mixed $name, mixed $other): string {
		foreach ($this->languages(left: $name, right: $other) as $language) {
			$key = $this->key(value: $name, language: $language);
			if ($key !== '' && $key === $this->key(value: $other, language: $language)) {
				return $this->text(value: $name, language: $language);
			}
		}

		return '';
	}//end clash()

	/**
	 * The languages two names are compared in: every language either map
	 * carries, or one unnamed language when both are plain strings.
	 *
	 * @param mixed $left  A string or a language map.
	 * @param mixed $right A string or a language map.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function languages(mixed $left, mixed $right): array {
		$languages = [];
		foreach ([$left, $right] as $value) {
			if (is_array($value) === true) {
				foreach (array_keys($value) as $language) {
					$languages[(string)$language] = true;
				}
			}
		}

		if ($languages === []) {
			return [''];
		}

		return array_map('strval', array_keys($languages));
	}//end languages()

	/**
	 * A name as a reader of one language sees it: that language's text, else
	 * the name's fallback text.
	 *
	 * @param mixed  $value    A string or a language map.
	 * @param string $language The reader's language, '' for the fallback.
	 *
	 * @return string The text, trimmed, or '' for no name.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function text(mixed $value, string $language=''): string {
		if ($language !== '' && is_array($value) === true && is_string($value[$language] ?? null) === true && trim($value[$language]) !== '') {
			return trim($value[$language]);
		}

		return (new LanguageMapText())->textOf(value: $value);
	}//end text()

	/**
	 * A name as the key two statuses clash on: its text in one language,
	 * trimmed, any case.
	 *
	 * @param mixed  $value    A string or a language map.
	 * @param string $language The language read, '' for the fallback text.
	 *
	 * @return string The key, or '' for no name.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function key(mixed $value, string $language=''): string {
		return mb_strtolower($this->text(value: $value, language: $language));
	}//end key()

	/**
	 * Stop the save and say the name is taken.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The save.
	 * @param string                                  $name  The name as typed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function refuse(ObjectCreatingEvent|ObjectUpdatingEvent $event, string $name): void {
		$message = $this->l10n->t('This case type already has a status called %s; choose another name.', [$name]);
		$event->setErrors(
			[
				'message' => $message,
				// An array, not a bare string: the form dialog joins every
				// string value of `errors` into the message a person reads.
				'codes' => [self::ERROR_CODE],
				// The field the refusal is about, so the form shows it under
				// Name (nextcloud-vue refusalFieldErrors, case-types CT-16e).
				// A map, not a string, for the reason `codes` is an array.
				'fields' => ['name' => $message],
			]
		);
		$event->stopPropagation();
	}//end refuse()
}//end class
