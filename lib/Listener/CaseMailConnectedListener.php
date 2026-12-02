<?php

/**
 * Dossiq CaseMailConnectedListener.
 *
 * A mail connected to a case from Nextcloud Mail (OpenRegister's Mail panel
 * writes it to the case's linked `mail` ids) is filed on that case: recorded as
 * an incoming document, and the message with its attachments put in the case's
 * files. It reacts after the save, to the ids the save added, so connecting is
 * never blocked by filing, and a mail already connected is not filed again.
 *
 * Connecting a mail to a case that was just made from it (New case from this
 * mail) is the same save, so both Mail entry points file the same way.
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
 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Service\Email\ConnectedMailFiling;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Files the mails a save connected to a case.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
 */
class CaseMailConnectedListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Tells a case from any other object.
	 * @param ConnectedMailFiling               $filing       Files one connected mail.
	 * @param IUserSession                      $userSession  Who connected it.
	 * @param LoggerInterface                   $logger       Logger.
	 */
	public function __construct(
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly ConnectedMailFiling $filing,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * File the mails this save connected, when the object is a case.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		try {
			$this->fileAdded(event: $event);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: filing a connected mail failed; the connection itself is saved',
				['error' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * File each mail id the save added to a case.
	 *
	 * @param ObjectUpdatedEvent $event The update.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
	 */
	private function fileAdded(ObjectUpdatedEvent $event): void {
		$new   = $event->getNewObject();
		$added = array_diff(self::mailIds(entity: $new), self::mailIds(entity: $event->getOldObject()));
		if ($added === []) {
			return;
		}

		$user = $this->userSession->getUser();
		if ($user === null || $this->slugResolver->resolveFromPayload(payload: $new->jsonSerialize()) !== 'case') {
			return;
		}

		foreach ($added as $reference) {
			$outcome = $this->filing->fileOnCase(
				caseId: (string)$new->getUuid(),
				reference: $reference,
				userId: $user->getUID()
			);
			if ($outcome['filed'] === false) {
				$this->logger->info(
					'Dossiq: a connected mail was not filed on its case',
					['case' => $new->getUuid(), 'mail' => $reference, 'reason' => $outcome['reason']]
				);
			}
		}
	}//end fileAdded()

	/**
	 * The linked mail ids an object carries.
	 *
	 * @param object|null $entity The object, or null.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
	 */
	public static function mailIds(?object $entity): array {
		if ($entity === null || is_callable([$entity, 'getMail']) === false) {
			return [];
		}

		$ids = $entity->getMail();
		if (is_array($ids) === false) {
			return [];
		}

		return array_values(array_unique(array_map('strval', array_filter($ids, 'is_scalar'))));
	}//end mailIds()
}//end class
