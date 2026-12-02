<?php

/**
 * Dossiq case type status action keys listener.
 *
 * Keys a case type's `portalStatusActions` by status uuid on every save, so a
 * declaration that names a status by its role or its name reaches the portal,
 * which reads the action by the uuid of the status a case is in.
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
 * @spec openspec/changes/portal-case-page-status-button/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\StatusActionKeys;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Adds the status uuid keys to the `portalStatusActions` a case type save carries.
 *
 * A case type created in the same import as its statuses has none stored when
 * its own create fires; that save is left as it is and the next save keys it.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/portal-case-page-status-button/specs/portal-contribution/spec.md
 */
class CaseTypeStatusActionKeysListener implements IEventListener {

	/**
	 * The case type field this listener keys.
	 */
	public const FIELD = 'portalStatusActions';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService The case type schema.
	 * @param CaseTypeResolverInterface $resolver        The type's statuses, inherited ones included.
	 * @param LoggerInterface           $logger          Says why the statuses could not be read.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTypeResolverInterface $resolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Key the status actions of the case type a create or an update is about to save.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-case-page-status-button/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->key(...));
	}//end handle()

	/**
	 * Write the keyed actions into the save when keying added a key.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return void
	 */
	private function key(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'status action keys');
		if ($payload === null || (new CaseTypeSchema(settingsService: $this->settingsService))->contains(object: $payload) === false) {
			return;
		}

		$modified = $event->getModifiedData();
		$actions = (array_merge($payload, $modified)[self::FIELD] ?? null);
		$self = trim((string)($entity->getUuid() ?? ''));
		if (is_array($actions) === false || $actions === [] || $self === '') {
			return;
		}

		$keyed = (new StatusActionKeys())->keyed(actions: $actions, statuses: $this->statuses(caseTypeId: $self));
		if ($keyed === $actions) {
			return;
		}

		$event->setModifiedData(array_merge($modified, [self::FIELD => $keyed]));
	}//end key()

	/**
	 * The case type's status rows, or none when they cannot be read.
	 *
	 * @param string $caseTypeId The case type uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function statuses(string $caseTypeId): array {
		try {
			return array_values(array_filter($this->resolver->statusTypesFor(caseTypeId: $caseTypeId), 'is_array'));
		} catch (Throwable $e) {
			// The save goes on as it was written; the next save keys it.
			$this->logger->warning(
				'Dossiq: the statuses of a case type could not be read, its status actions were saved as written',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end statuses()
}//end class
