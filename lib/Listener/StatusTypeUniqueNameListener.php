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

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Refuse a status save whose name another status of the same case type has.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md
 */
class StatusTypeUniqueNameListener implements IEventListener {

	/**
	 * The error code a refused save carries back to the client.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'statusType.nameTaken';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The status type schema.
	 * @param CaseTypeStore            $store           The case type's other statuses.
	 * @param IL10N                    $l10n            Translation service.
	 * @param LoggerInterface          $logger          Structured logger.
	 * @param LanguageMapText          $text            A translatable name as one string.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTypeStore $store,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly LanguageMapText $text = new LanguageMapText(),
	) {
	}//end __construct()

	/**
	 * Inspect a pre-persist status save and refuse a name the case type has.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspectWithPrevious(event: $event, inspect: $this->inspect(...));
	}//end handle()

	/**
	 * Refuse the save when a sibling status already carries its name.
	 *
	 * An update that keeps the stored name is left alone, so a reorder or a
	 * recolour of a status stored before this rule still saves.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event    The stoppable event.
	 * @param ObjectEntity                            $entity   The entity being written.
	 * @param ObjectEntity|null                       $previous The stored entity it replaces, null on a create.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function inspect(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity, ?ObjectEntity $previous): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'status name check');
		$expected = (string)$this->settingsService->getConfigValue('status_type_schema');
		if ($payload === null || (new SchemaMembership())->belongsTo(object: $payload, expected: $expected) === false) {
			return;
		}

		$caseType = $this->store->referenceId(value: ($payload['caseType'] ?? null));
		$name = $this->key(value: ($payload['name'] ?? null));
		if ($caseType === '' || $name === '' || $this->keepsName(previous: $previous, name: $name, caseType: $caseType) === true) {
			return;
		}

		$self = (string)($entity->getUuid() ?? '');
		foreach ($this->siblings(caseTypeId: $caseType) as $row) {
			if ($this->store->rowId(row: $row) !== $self && $this->key(value: ($row['name'] ?? null)) === $name) {
				$this->refuse(event: $event, name: $this->text->textOf(value: $payload['name']));
				$this->logger->info(
					'Dossiq: refused a status save whose name the case type already has',
					['caseType' => $caseType, 'status' => $self]
				);
				return;
			}
		}
	}//end inspect()

	/**
	 * Whether an update keeps the name and case type the status already had.
	 *
	 * @param ObjectEntity|null $previous The stored status, null on a create.
	 * @param string            $name     The incoming name key.
	 * @param string            $caseType The incoming case type id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function keepsName(?ObjectEntity $previous, string $name, string $caseType): bool {
		if ($previous === null) {
			return false;
		}

		$stored = (new PreSaveCheck(logger: $this->logger))->read(entity: $previous, check: 'status name check');
		return $stored !== null
			&& $this->key(value: ($stored['name'] ?? null)) === $name
			&& $this->store->referenceId(value: ($stored['caseType'] ?? null)) === $caseType;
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
	 * A name as the key two statuses clash on: its text, trimmed, any case.
	 *
	 * @param mixed $value A string or a language map.
	 *
	 * @return string The key, or '' for no name.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function key(mixed $value): string {
		return mb_strtolower($this->text->textOf(value: $value));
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
		$event->setErrors(
			[
				'message' => $this->l10n->t('This case type already has a status called %s; choose another name.', [$name]),
				// An array, not a bare string: the form dialog joins every
				// string value of `errors` into the message a person reads.
				'codes' => [self::ERROR_CODE],
			]
		);
		$event->stopPropagation();
	}//end refuse()
}//end class
