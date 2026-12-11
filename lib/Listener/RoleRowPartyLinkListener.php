<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Listener\Support\SerialisedObject;
use OCA\Dossiq\Service\People\RoleRowPartyLink;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * A role row saved on a case links the party it names, so it shows on the
 * case's Roles card.
 *
 * Hears every object create and update, keeps the `role` rows and hands them
 * to RoleRowPartyLink. It never throws: the row is already saved, and a link
 * that cannot be made must not fail that save.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/roles-decisions/spec.md#requirement-you-add-a-party-from-the-case-page-with-the-case-filled-in-req-role-008
 */
class RoleRowPartyLinkListener implements IEventListener {

	/**
	 * @param RoleRowPartyLink $linker          Links the party a row names.
	 * @param SettingsService  $settingsService The configured role schema.
	 * @param LoggerInterface  $logger          Says what failed.
	 */
	public function __construct(
		private readonly RoleRowPartyLink $linker,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Link the party of a created or updated role row.
	 *
	 * @param Event $event The object event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/roles-decisions/spec.md#requirement-you-add-a-party-from-the-case-page-with-the-case-filled-in-req-role-008
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatedEvent === false && $event instanceof ObjectUpdatedEvent === false) {
			return;
		}

		try {
			$object = (new SerialisedObject())->fromEvent(event: $event, methods: ['getObject', 'getNewObject']);
			if ($object === null || $this->isRoleRow(object: $object) === false) {
				return;
			}

			$this->linker->link(role: $object);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq people: linking the party of a role row failed: ' . $e->getMessage(),
				['exception' => $e]
			);
		}
	}//end handle()

	/**
	 * Whether an object is a row of the configured role schema.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return bool True for a role row.
	 */
	private function isRoleRow(array $object): bool {
		return (new SchemaMembership())->belongsTo(object: $object, expected: (string)$this->settingsService->getConfigValue('role_schema'));
	}//end isRoleRow()
}//end class
