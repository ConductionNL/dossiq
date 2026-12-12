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
	 * A name is compared per language: a save with a target language
	 * (`X-Translation-Target-Language`, as the case type page sends) writes
	 * only that language into the stored map, so `{nl: Intake, en: ontvangen}`
	 * beside a sibling `Ontvangen` clashes in English while its Dutch text is
	 * unchanged (case-types CT-16e). A sibling without a text in a language is
	 * read in its default text there, as a reader of that language sees it.
	 *
	 * Only a language whose text changes is checked, so an update that keeps the
	 * texts its own stored row has (a reorder or a recolour of a status stored
	 * before this rule) still saves. The stored texts are read from the case
	 * type's rows, not from the event's old object, which on some request paths
	 * already holds the new name.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The stoppable event.
	 * @param ObjectEntity                            $entity The entity being written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function inspect(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'status name check');
		$expected = (string)$this->settingsService->getConfigValue('status_type_schema');
		if ($payload === null || (new SchemaMembership())->belongsTo(object: $payload, expected: $expected) === false) {
			return;
		}

		$caseType = $this->store->referenceId(value: ($payload['caseType'] ?? null));
		$incoming = ($payload['name'] ?? null);
		if ($caseType === '' || $this->key(value: $incoming) === '') {
			return;
		}

		$self = (string)($entity->getUuid() ?? '');
		$siblings = $this->siblings(caseTypeId: $caseType);
		$clash = $this->clash(incoming: $incoming, siblings: $siblings, self: $self);
		if ($clash !== null) {
			$this->refuse(event: $event, name: $this->text(value: $incoming, language: $clash));
			$this->logger->info(
				'Dossiq: refused a status save whose name the case type already has',
				['caseType' => $caseType, 'status' => $self, 'language' => $clash]
			);
		}
	}//end inspect()

	/**
	 * The first language in which the incoming name changes and a sibling
	 * already carries it, or null when the name is free.
	 *
	 * @param mixed                            $incoming The incoming name: a string or a language map.
	 * @param array<int, array<string, mixed>> $siblings The case type's stored statuses.
	 * @param string                           $self     The status's id, or '' for a new one.
	 *
	 * @return string|null The clashing language ('' for the default text), or null.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function clash(mixed $incoming, array $siblings, string $self): ?string {
		$own = $this->ownName(siblings: $siblings, self: $self);
		$others = array_filter($siblings, fn (array $row): bool => $self === '' || $this->store->rowId(row: $row) !== $self);
		$others = array_map(static fn (array $row): mixed => ($row['name'] ?? null), $others);

		foreach ($this->languages(names: array_merge([$incoming], array_column($siblings, 'name'))) as $language) {
			$name = $this->key(value: $incoming, language: $language);
			if ($name === '' || ($own['found'] === true && $this->key(value: $own['name'], language: $language) === $name)) {
				continue;
			}

			foreach ($others as $other) {
				if ($this->key(value: $other, language: $language) === $name) {
					return $language;
				}
			}
		}

		return null;
	}//end clash()

	/**
	 * The name the status's own stored row in this case type has.
	 *
	 * @param array<int, array<string, mixed>> $siblings The case type's stored statuses.
	 * @param string                           $self     The status's id.
	 *
	 * @return array{found: bool, name: mixed} Whether the row was found, and its name.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function ownName(array $siblings, string $self): array {
		if ($self !== '') {
			foreach ($siblings as $row) {
				if ($this->store->rowId(row: $row) === $self) {
					return ['found' => true, 'name' => ($row['name'] ?? null)];
				}
			}
		}

		return ['found' => false, 'name' => null];
	}//end ownName()

	/**
	 * The languages to compare in: '' for the default text, plus every
	 * language a name carries.
	 *
	 * @param array<int, mixed> $names Strings or language maps.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function languages(array $names): array {
		$languages = [''];
		foreach ($names as $name) {
			if (is_array($name) === true) {
				foreach (array_keys($name) as $code) {
					$languages[] = (string)$code;
				}
			}
		}

		return array_values(array_unique($languages));
	}//end languages()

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
	 * A name as the key two statuses clash on: its text in a language (its own
	 * text there, else its default text), trimmed, any case.
	 *
	 * @param mixed  $value    A string or a language map.
	 * @param string $language The language, or '' for the default text.
	 *
	 * @return string The key, or '' for no name.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function key(mixed $value, string $language=''): string {
		return mb_strtolower($this->text(value: $value, language: $language));
	}//end key()

	/**
	 * A name's text in a language: the map's own value there, else its default text.
	 *
	 * @param mixed  $value    A string or a language map.
	 * @param string $language The language, or '' for the default text.
	 *
	 * @return string The text, or '' for no name.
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
