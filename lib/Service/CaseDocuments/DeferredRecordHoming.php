<?php

/**
 * Homes a file written into a document record's own folder once the process has written everything else.
 *
 * An example set writes its objects as a system operation, and OpenRegister
 * withholds object lifecycle events inside one (`MagicMapper::
 * suppressLifecycleEvents()`), so {@see \OCA\Dossiq\Listener\DocumentJoinHomingListener}
 * never hears of the set's joins or of the change that names a record's file:
 * on a fresh install of the kvk set HR-2026-0412's confirmation letter stayed in
 * its record's folder. Nextcloud's file events are not withheld, so the file
 * write is the one signal left. At that moment the record's join is not written
 * yet, which is why the homing waits for the end of the process: by then the
 * set has written its joins, and the record is homed into the case of its
 * earliest join, by registration date, as the listener would have done.
 *
 * A file in a case's folder, or in the folder of an object that is not a
 * document record or has no join, moves nothing. It never throws.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-a-document-is-homed-when-it-gains-its-file/specs/document-projection/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentProjectionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentRecordStoreInterface;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Collects the object folders that gained a file and homes their records at the end of the process.
 *
 * @spec openspec/changes/archive/2026-12-03-a-document-is-homed-when-it-gains-its-file/specs/document-projection/spec.md
 */
class DeferredRecordHoming {
	/**
	 * Object ids whose own folder gained a file in this process, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $pending = [];

	/**
	 * Whether the end-of-process flush is registered.
	 *
	 * @var boolean
	 */
	private bool $registered = false;

	/**
	 * @param DocumentJoinHomingInterface        $homing     Moves a record's file into a case.
	 * @param DocumentRecordStoreInterface       $store      Finds a record's joins.
	 * @param DocumentProjectionServiceInterface $projection Runs the homing as the system.
	 * @param LoggerInterface                    $logger     Where a failed flush is reported.
	 */
	public function __construct(
		private readonly DocumentJoinHomingInterface $homing,
		private readonly DocumentRecordStoreInterface $store,
		private readonly DocumentProjectionServiceInterface $projection,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Remember the object whose own folder holds this file, to home its record when the process ends.
	 *
	 * @param File $node A file under the register tree that is not in a case's folder.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-document-is-homed-when-it-gains-its-file/specs/document-projection/spec.md
	 */
	public function homeAtEnd(File $node): void {
		$objectId = $this->ownerOf(path: $node->getPath());
		if ($objectId === '') {
			return;
		}

		$this->pending[$objectId] = true;
		if ($this->registered === false) {
			$this->registered = true;
			register_shutdown_function(fn () => $this->flush());
		}
	}//end homeAtEnd()

	/**
	 * Home every remembered record into the case of its earliest join, as the system.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-document-is-homed-when-it-gains-its-file/specs/document-projection/spec.md
	 */
	public function flush(): void {
		$ids = array_keys($this->pending);
		$this->pending = [];
		if ($ids === []) {
			return;
		}

		try {
			$this->projection->asSystem(
				operation: function () use ($ids): void {
					foreach ($ids as $recordId) {
						$this->homeRecord(recordId: (string)$recordId);
					}
				}
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq documents: could not home the files written into record folders: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID, 'exception' => $e],
			);
		}
	}//end flush()

	/**
	 * Home one record's file into the case of its earliest join; nothing when it has none.
	 *
	 * @param string $recordId The object whose folder gained the file.
	 *
	 * @return void
	 */
	private function homeRecord(string $recordId): void {
		$caseId = $this->earliestCase(joins: $this->store->joinsFor(recordId: $recordId));
		if ($caseId !== '') {
			$this->homing->home(caseUrl: $caseId, informatieobjectUrl: $recordId);
		}
	}//end homeRecord()

	/**
	 * The case of the earliest join, by registration date, or '' when there is none.
	 *
	 * @param array<int, array<string, mixed>> $joins A record's joins.
	 *
	 * @return string The case id or URL.
	 */
	private function earliestCase(array $joins): string {
		usort(
			$joins,
			static fn (array $a, array $b): int => strcmp((string)($a['registrationDate'] ?? ''), (string)($b['registrationDate'] ?? ''))
		);
		foreach ($joins as $join) {
			$caseId = trim((string)($join['case'] ?? ''));
			if ($caseId !== '') {
				return $caseId;
			}
		}

		return '';
	}//end earliestCase()

	/**
	 * The object whose own folder holds a file directly: `.../Open Registers/<register>/<object>/<file>`.
	 *
	 * @param string $path The file's path.
	 *
	 * @return string The object id, or '' for any other place.
	 */
	private function ownerOf(string $path): string {
		$marker = '/' . DocumentProjectionService::REGISTER_ROOT . '/';
		$offset = strpos($path, $marker);
		if ($offset === false) {
			return '';
		}

		$parts    = explode('/', substr($path, ($offset + strlen($marker))));
		$segments = array_values(array_filter($parts, static fn (string $segment): bool => $segment !== ''));
		if (count($segments) !== 3) {
			return '';
		}

		return $segments[1];
	}//end ownerOf()
}//end class
