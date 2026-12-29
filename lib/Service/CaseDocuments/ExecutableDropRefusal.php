<?php

/**
 * Dossiq ExecutableDropRefusal.
 *
 * Keeps an executable out of a case dossier when it was dropped straight into
 * the case folder in Files, so it never passed the upload route's check. The
 * file is removed before any `informatieobject` is created for it, and the
 * person who dropped it is told why (REQ-ZAK-005c).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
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
 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use DateTime;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Notification\Notifier;
use OCP\Files\File;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Removes an executable dropped into a case folder and tells who dropped it.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
 */
class ExecutableDropRefusal {
	/**
	 * Constructor.
	 *
	 * @param ExecutableContentCheck $executables The shared executable test.
	 * @param INotificationManager $notifications Sends the notice.
	 * @param IUserSession $userSession The person who dropped the file.
	 * @param LoggerInterface $logger Where the refusal is recorded.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExecutableContentCheck $executables,
		private readonly INotificationManager $notifications,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse the file when it is an executable: remove it and send the notice.
	 *
	 * @param File $node The file dropped into the case folder.
	 * @param string $caseId The case whose folder holds it.
	 *
	 * @return bool True when the file was an executable and is refused.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
	 */
	public function refuses(File $node, string $caseId): bool {
		if ($this->executables->isExecutableFile(file: $node) === false) {
			return false;
		}

		$name = $node->getName();
		$this->logger->warning(
			'Dossiq: an executable dropped into a case folder was removed: {file}',
			['app' => AppIdentity::APP_ID, 'file' => $name, 'case' => $caseId]
		);
		$node->delete();
		$this->tell(fileName: $name, caseId: $caseId);

		return true;
	}//end refuses()

	/**
	 * Notify the person who dropped the file; a failed notice never undoes the removal.
	 *
	 * @param string $fileName The removed file's name.
	 * @param string $caseId The case.
	 *
	 * @return void
	 */
	private function tell(string $fileName, string $caseId): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		try {
			$this->notifications->notify($this->notice(uid: $user->getUID(), fileName: $fileName, caseId: $caseId));
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: the notice about a removed executable failed: {error}',
				['app' => AppIdentity::APP_ID, 'error' => $e->getMessage(), 'case' => $caseId]
			);
		}
	}//end tell()

	/**
	 * The notification naming the removed file and why.
	 *
	 * @param string $uid The recipient.
	 * @param string $fileName The removed file's name.
	 * @param string $caseId The case.
	 *
	 * @return INotification The notification, not yet sent.
	 */
	private function notice(string $uid, string $fileName, string $caseId): INotification {
		return $this->notifications->createNotification()
			->setApp(AppIdentity::APP_ID)
			->setUser($uid)
			->setDateTime(new DateTime())
			->setObject('case', $caseId)
			->setSubject(Notifier::SUBJECT_EXECUTABLE_REFUSED, ['caseId' => $caseId, 'fileName' => $fileName]);
	}//end notice()
}//end class
