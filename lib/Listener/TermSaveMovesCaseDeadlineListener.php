<?php

/**
 * Dossiq term save moves case deadline listener.
 *
 * Inside a system operation, OpenRegister withholds the after-save object
 * events (MagicMapper::suppressLifecycleEvents()), so a statutory term an
 * example set install writes never reaches TermInstanceMovesCaseDeadlineListener
 * and its case kept the calculated fallback until a repair or its next save.
 * The before-save event still comes: this listener lets the term move its
 * case's deadline then. Outside a system operation it does nothing, and the
 * after-save listener does the work as before.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseDeadlineMirrorInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SystemOperation;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Moves a case's deadline when a statutory term is saved inside a system operation.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
 */
class TermSaveMovesCaseDeadlineListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface    $settingsService Reads which schema holds the term instances.
	 * @param CaseDeadlineMirrorInterface $mirror          Writes the deadline the term decides onto its case.
	 * @param SystemOperation             $systemOperation Says whether the after-save events are withheld.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseDeadlineMirrorInterface $mirror,
		private readonly SystemOperation $systemOperation,
	) {
	}//end __construct()

	/**
	 * Follow a term instance that is being saved, when its after-save event will be withheld.
	 *
	 * @param Event $event The before-save event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($this->systemOperation->isActive() === false) {
			return;
		}

		$entity = $this->incomingEntity(event: $event);
		if ($entity === null || $this->isTermInstance(entity: $entity) === false) {
			return;
		}

		// What earlier listeners changed in this save is part of the instance as it will be stored.
		$instance = array_merge((array)$entity->getObject(), $this->modifiedData(event: $event));
		$this->mirror->followIncoming(instance: $instance, uuid: (string)($entity->getUuid() ?? ''));
	}//end handle()

	/**
	 * The object a before-save event is about to store, or null for any other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null The object.
	 */
	private function incomingEntity(Event $event): ?ObjectEntity {
		$entity = null;
		if ($event instanceof ObjectCreatingEvent === true) {
			$entity = $event->getObject();
		}

		if ($event instanceof ObjectUpdatingEvent === true) {
			$entity = $event->getNewObject();
		}

		return $entity;
	}//end incomingEntity()

	/**
	 * The changes earlier listeners made to the save.
	 *
	 * @param Event $event The before-save event.
	 *
	 * @return array<string, mixed> The changes.
	 */
	private function modifiedData(Event $event): array {
		if ($event instanceof ObjectCreatingEvent === true || $event instanceof ObjectUpdatingEvent === true) {
			return $event->getModifiedData();
		}

		return [];
	}//end modifiedData()

	/**
	 * Whether the object is a term instance.
	 *
	 * @param ObjectEntity $entity The object.
	 *
	 * @return bool True for a row of the term instance schema.
	 */
	private function isTermInstance(ObjectEntity $entity): bool {
		$expected = (string)$this->settingsService->getConfigValue(key: 'termijn_instance_schema');

		return $expected !== '' && (string)$entity->getSchema() === $expected;
	}//end isTermInstance()
}//end class
