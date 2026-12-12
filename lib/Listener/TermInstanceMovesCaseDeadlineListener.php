<?php

/**
 * Dossiq term instance moves case deadline listener.
 *
 * A statutory term written through OpenRegister directly, rather than
 * through the term engine (an example set, an import, the API), moves its
 * case's deadline as soon as it is saved, as one the term engine writes
 * does. Without it the case keeps the calculated fallback (startDate plus the
 * case type's term) until something else saves it. The mirror decides which
 * of the case's terms counts and writes only when the case differs, so a term
 * the engine already followed costs a read.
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
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseDeadlineMirrorInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\ReadsSavedEntity;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * After a term instance is saved, bring its case's deadline in line.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class TermInstanceMovesCaseDeadlineListener implements IEventListener {
	use ReadsSavedEntity;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface    $settingsService Names the term instance schema.
	 * @param CaseDeadlineMirrorInterface $mirror          Follows a statutory term onto its case.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseDeadlineMirrorInterface $mirror,
	) {
	}//end __construct()

	/**
	 * Follow a created or updated term instance onto its case; note a created case for that follow.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[Override]
	public function handle(Event $event): void {
		$entity = $this->savedEntity(event: $event);
		if ($entity === null) {
			return;
		}

		if ($event instanceof ObjectCreatedEvent && $this->isOfSchema(entity: $entity, key: 'case_schema') === true) {
			// The case's first term is followed onto it right after this: that
			// follow compares against the case as created instead of reading it back.
			$this->mirror->caseCreated(caseId: (string)($entity->getUuid() ?? ''), case: (array)$entity->getObject());
			return;
		}

		if ($this->isOfSchema(entity: $entity, key: 'termijn_instance_schema') === false) {
			return;
		}

		$this->mirror->followInstance(instance: (array)$entity->getObject());
	}//end handle()

	/**
	 * Whether the entity is of the schema a setting names (the term instance or the case schema).
	 *
	 * @param ObjectEntity $entity The saved object.
	 * @param string       $key    The setting that names the schema.
	 *
	 * @return bool
	 */
	private function isOfSchema(ObjectEntity $entity, string $key): bool {
		$expected = (string)$this->settingsService->getConfigValue(key: $key);

		return $expected !== '' && (string)$entity->getSchema() === $expected;
	}//end isOfSchema()
}//end class
