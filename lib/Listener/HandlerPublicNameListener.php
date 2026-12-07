<?php

/**
 * Dossiq handler public name listener.
 *
 * Writes `assigneePublicName` into every save of a case: the display name of
 * the colleague who handles it, and only when the handling team lets a
 * resident read it (`organisatieRol.publishesHandlerName`, calculated onto
 * the case as `assignedGroupPublishesHandlerName`). Otherwise it writes an
 * empty name, so a team that switches the option off takes the name off its
 * cases on their next save. The portal projects a case to a field list and
 * cannot look up a Nextcloud user, so the name lives on the case.
 *
 * Runs on the PRE-persist create and update events, below OpenRegister's
 * calculation listener, so it reads the team's opt-in as the save will
 * store it. Its value goes back through `setModifiedData`, and only when it
 * differs from what the case carries.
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
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-handler-public-name/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Puts the handler's public name on a case whose team opts in.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-07-handler-public-name/specs/portal-contribution/spec.md
 */
class HandlerPublicNameListener implements IEventListener {
	/**
	 * The case field the portal reads the handler's name from.
	 */
	public const NAME_FIELD = 'assigneePublicName';

	/**
	 * The calculated case field that says whether the team opts in.
	 */
	public const OPT_IN_FIELD = 'assignedGroupPublishesHandlerName';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The settings, for the case schema id.
	 * @param IUserManager             $users           The Nextcloud users, for the display name.
	 * @param LoggerInterface          $logger          The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IUserManager $users,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the handler's public name into a case save.
	 *
	 * @param Event $event The pre-persist create or update event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-handler-public-name/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === false && ($event instanceof ObjectCreatingEvent) === false) {
			return;
		}

		try {
			$payload = $this->entityOf(event: $event)->jsonSerialize();
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: the handler public name listener could not read the payload: ' . $e->getMessage());
			return;
		}

		if ((new SchemaMembership())->belongsTo(object: $payload, expected: (string)$this->settingsService->getConfigValue('case_schema')) === false) {
			return;
		}

		$modified = $event->getModifiedData();
		$case = array_merge($payload, $modified);
		$name = $this->publicName(case: $case);
		if ((string)($case[self::NAME_FIELD] ?? '') === $name) {
			return;
		}

		$modified[self::NAME_FIELD] = $name;
		$event->setModifiedData($modified);
	}//end handle()

	/**
	 * The name a resident may read for the case's handler, '' when none.
	 *
	 * @param array<string, mixed> $case The case as the save will store it.
	 *
	 * @return string The handler's display name, or ''.
	 */
	public function publicName(array $case): string {
		if (($case[self::OPT_IN_FIELD] ?? false) !== true) {
			return '';
		}

		$uid = $case['assignee'] ?? '';
		if (is_string($uid) === false || trim($uid) === '') {
			return '';
		}

		$user = $this->users->get(trim($uid));
		if ($user === null) {
			return '';
		}

		return trim($user->getDisplayName());
	}//end publicName()

	/**
	 * The object a create or update event saves.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event.
	 *
	 * @return ObjectEntity The object as the save will store it.
	 */
	private function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ObjectEntity {
		if ($event instanceof ObjectCreatingEvent) {
			return $event->getObject();
		}

		return $event->getNewObject();
	}//end entityOf()
}//end class
