<?php

/**
 * Dossiq role holder-uid stamp listener.
 *
 * Copies the Nextcloud uid behind a role row's participant onto the row's
 * `holderUid`, in the same save. The case schema's read rule admits the user a
 * role row on the case names (OpenRegister `$memberOf` over role rows, matched
 * on `holderUid`), and that rule compares one field to the caller's uid: it
 * cannot strip the `user:` prefix CaseSeats writes. So the bare uid is on the
 * row.
 *
 * THE VALUE IS STAMPED, NEVER TYPED. Whatever a save carries in `holderUid` is
 * replaced by the participant's own uid, and a participant that is no Nextcloud
 * user (a contact, an e-mail address) clears it: the read follows who the row
 * binds, not a field anybody writing a role row can fill in.
 *
 * This runs on OpenRegister's PRE-persist events, so the stamp lands in the
 * same save as the row.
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
 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\People\RoleHolderUid;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Stamps the participant's Nextcloud uid onto a role row before it is saved.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
 */
class RoleHolderUidStampListener implements IEventListener {

	private const PAYLOAD_CHECK = 'role holder-uid stamp';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Names the role schema.
	 * @param RoleHolderUid            $holderUid       Reads the uid behind a participant.
	 * @param LoggerInterface          $logger          Records an unreadable payload.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly RoleHolderUid $holderUid,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stamp the uid on a role row's create or update.
	 *
	 * @param Event $event The pre-persist event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->stamp(...));
	}//end handle()

	/**
	 * Put the participant's uid on the row, or clear it.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param ObjectEntity                            $entity The row being saved.
	 *
	 * @return void
	 */
	private function stamp(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: self::PAYLOAD_CHECK);
		$isRole  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: $this->settingsService->getConfigValue('role_schema')
		);
		if ($payload === null || $isRole === false) {
			return;
		}

		$modified    = $event->getModifiedData();
		$participant = (string)(array_merge($payload, $modified)['participant'] ?? '');

		$event->setModifiedData(array_merge($modified, [RoleHolderUid::FIELD => $this->holderUid->forParticipant(participant: $participant)]));
	}//end stamp()
}//end class
