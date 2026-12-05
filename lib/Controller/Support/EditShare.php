<?php

/**
 * Dossiq EditShare
 *
 * Shares a store file with the caller for editing and answers with the link that opens it.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The share of a store file for editing: the grant, its acceptance and the editor link.
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class EditShare {

	/**
	 * OpenRegister's sharing handler, named as a string: OpenRegister is an optional dependency.
	 */
	public const SHARING_HANDLER = 'OCA\\OpenRegister\\Files\\Service\\File\\FileSharingHandlerInterface';

	/**
	 * The grant the sharing handler takes.
	 */
	public const SHARE_GRANT = 'OCA\\OpenRegister\\Files\\Service\\File\\UserShareGrant';

	/**
	 * Read and update: enough to edit, not to delete, rename or reshare.
	 */
	public const EDIT_PERMISSIONS = 3;

	/**
	 * The office editor app, and the document types it edits in its own page.
	 */
	public const OFFICE_APP = 'onlyoffice';

	public const OFFICE_MIME = '#^application/(vnd\.openxmlformats-officedocument\.|vnd\.oasis\.opendocument\.|msword$|vnd\.ms-(excel|powerpoint)$)#';

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator      $urlGenerator Builds the editor link.
	 * @param IAppManager        $appManager   Whether the office editor is there.
	 * @param ContainerInterface $container    Resolves OpenRegister's sharing handler and the share manager.
	 * @param LoggerInterface    $logger       Logger.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Share the file with the caller for editing and answer with the link that opens it.
	 *
	 * @param IUser $user The caller.
	 * @param File  $node The file.
	 *
	 * @return JSONResponse
	 *
	 * @psalm-suppress UndefinedClass OpenRegister is an optional dependency; a missing class is caught below.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function share(IUser $user, File $node): JSONResponse {
		try {
			$grantClass = self::SHARE_GRANT;
			$this->container->get(self::SHARING_HANDLER)->shareFileWithUser(
				new $grantClass(node: $node, userId: $user->getUID(), permissions: self::EDIT_PERMISSIONS)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'CaseFileEditorController: a case file could not be shared for editing',
				['file' => $node->getId(), 'user' => $user->getUID(), 'error' => $e->getMessage()]
			);
			return new JSONResponse(['error' => 'This file could not be opened for editing.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$this->acceptShare(user: $user, node: $node);

		return new JSONResponse(['fileId' => $node->getId(), 'url' => $this->editorUrl(user: $user, node: $node)]);
	}//end share()

	/**
	 * Accept the store's share of the file for the caller, so it is mounted in the caller's files.
	 *
	 * A share created for a user who does not take shares by default stays
	 * pending, and a pending share is not mounted: the editor, which resolves
	 * the file id in the caller's own files, then finds nothing. A failure is
	 * logged and not fatal; the link still goes out.
	 *
	 * @param IUser $user The caller.
	 * @param File  $node The shared file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function acceptShare(IUser $user, File $node): void {
		$userId = $user->getUID();
		try {
			$shareManager = $this->container->get(IShareManager::class);
			$shares       = $shareManager->getSharesBy(
				userId: CaseFileChecks::STORE_USER,
				shareType: IShare::TYPE_USER,
				path: $node,
				reshares: false,
				limit: -1
			);
			foreach ($shares as $share) {
				if ($share->getSharedWith() === $userId && $share->getStatus() !== IShare::STATUS_ACCEPTED) {
					$shareManager->acceptShare(share: $share, recipientId: $userId);
				}
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'CaseFileEditorController: the share of a case file could not be accepted for the caller',
				['file' => $node->getId(), 'user' => $userId, 'error' => $e->getMessage()]
			);
		}
	}//end acceptShare()

	/**
	 * The link that opens the file: the office editor's own page for an office document, else the Files app.
	 *
	 * @param IUser $user The caller.
	 * @param File  $node The file.
	 *
	 * @return string
	 */
	private function editorUrl(IUser $user, File $node): string {
		if ($this->appManager->isEnabledForUser(self::OFFICE_APP, $user) === true
			&& preg_match(self::OFFICE_MIME, $node->getMimetype()) === 1
		) {
			return $this->urlGenerator->linkToRoute(self::OFFICE_APP . '.editor.index', ['fileId' => $node->getId()]);
		}

		return $this->urlGenerator->linkToRoute('files.View.showFile', ['fileid' => $node->getId()]);
	}//end editorUrl()
}//end class
