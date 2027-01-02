<?php

/**
 * Dossiq answer to OpenRegister's question "may this person read this restricted file"
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-access-exception/spec.md#requirement-every-path-that-returns-the-document-or-its-file-honours-the-exception
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\DocumentAccessExceptionRuleInterface;
use OCA\Dossiq\Kernel\Contracts\FileDocumentLookupInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserManager;
use Throwable;
use Override;

/**
 * Admits the handler of a case the document is on (and administrators, whom OpenRegister admits already).
 *
 * OpenRegister has already admitted the listed people and groups before it asks; this only adds the case rule
 * OpenRegister cannot know. It never refuses anybody.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/document-access-exception/spec.md#requirement-every-path-that-returns-the-document-or-its-file-honours-the-exception
 */
class FileRestrictionAdmitListener implements IEventListener {

	/**
	 * OpenRegister's event, named as a string: OpenRegister is an optional dependency.
	 */
	public const EVENT = 'OCA\OpenRegister\Event\FileRestrictionAdmitEvent';

	/**
	 * Constructor.
	 *
	 * @param FileDocumentLookupInterface      $files       Which document names the file.
	 * @param DocumentAccessExceptionRuleInterface $rule        Whether the person handles a case of the document.
	 * @param IUserManager            $userManager Resolves the person asking.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FileDocumentLookupInterface $files,
		private readonly DocumentAccessExceptionRuleInterface $rule,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * Admit the person when they may change a case the file's document is on.
	 *
	 * @param Event $event OpenRegister's FileRestrictionAdmitEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-every-path-that-returns-the-document-or-its-file-honours-the-exception
	 */
	#[Override]
	public function handle(Event $event): void {
		$request = $this->fileRequest(event: $event);
		if ($request === null || method_exists($event, 'admit') === false) {
			return;
		}

		try {
			if ($this->admits(request: $request) === true) {
				$event->admit();
			}
		} catch (Throwable $e) {
			return;
		}
	}//end handle()

	/**
	 * The file and the user a file restriction event asks about, or null for any other event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{fileId: int, userId: string}|null
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-every-path-that-returns-the-document-or-its-file-honours-the-exception
	 */
	private function fileRequest(Event $event): array|null {
		if (is_a($event, self::EVENT) === false
			|| method_exists($event, 'getFileId') === false
			|| method_exists($event, 'getUserId') === false
		) {
			return null;
		}

		return ['fileId' => (int)$event->getFileId(), 'userId' => (string)$event->getUserId()];
	}//end fileRequest()

	/**
	 * Whether the user holds a case of the document the file belongs to, so the restriction is lifted.
	 *
	 * @param array{fileId: int, userId: string} $request The file and the user.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-every-path-that-returns-the-document-or-its-file-honours-the-exception
	 */
	private function admits(array $request): bool {
		$user = $this->userManager->get($request['userId']);
		if ($user === null) {
			return false;
		}

		$documentId = $this->files->recordIdOfFile(fileId: $request['fileId']);

		return $documentId !== '' && $this->rule->handlesACaseOf(user: $user, documentId: $documentId) === true;
	}//end admits()
}//end class
