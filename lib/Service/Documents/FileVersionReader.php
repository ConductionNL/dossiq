<?php

/**
 * The versions of one case file, read as the account that owns the file.
 *
 * OpenRegister keeps every object folder in the home of its own system
 * account, and shares nothing with the case's reader. The reader's versions
 * DAV collection therefore names no version of a dossier file, and the version
 * panel said "No previous versions" for every one of them while the versions
 * backend held them all. This reader asks the versions backend as the file's
 * owner instead. It decides nothing about access: the caller has already
 * checked that the reader may read the case and that the file is on it.
 *
 * The versions backend is the files_versions app's, named as a string: the app
 * can be disabled, and then this reader answers null rather than failing. A
 * backend that fails while it is there is not hidden: its error goes up.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Documents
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
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Documents;

use DateTimeImmutable;
use DateTimeInterface;
use OCP\Files\File;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

/**
 * Lists, reads and restores the earlier versions of one file as its owner.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */
class FileVersionReader {

	/**
	 * The files_versions app's version manager.
	 */
	public const VERSION_MANAGER = 'OCA\\Files_Versions\\Versions\\IVersionManager';

	/**
	 * The account that owns every OpenRegister object folder, when the file names no owner.
	 */
	public const STORE_USER = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container   Resolves the version manager.
	 * @param IUserManager       $userManager Resolves the file's owner.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The file's earlier versions, newest first, or null when no backend answers.
	 *
	 * The current content is not an earlier version, so the version whose
	 * revision is the file's own modification time is left out.
	 *
	 * @param File $file The case file.
	 *
	 * @return list<array{revision: string, timestamp: string, size: int|null, author: string}>|null
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	public function versions(File $file): ?array {
		$found = $this->backendVersions(file: $file);
		if ($found === null) {
			return null;
		}

		$current = (string) $file->getMTime();
		$rows    = [];
		foreach ($found as $version) {
			$revision = (string) $version->getRevisionId();
			if ($revision === $current) {
				continue;
			}

			$rows[] = $this->describe(version: $version, revision: $revision);
		}

		usort($rows, static fn (array $a, array $b): int => strcmp($b['timestamp'], $a['timestamp']));

		return $rows;
	}//end versions()

	/**
	 * The version of the file with this revision, or null.
	 *
	 * @param File   $file     The case file.
	 * @param string $revision The revision id.
	 *
	 * @return object|null The backend's version.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	public function version(File $file, string $revision): ?object {
		foreach ($this->backendVersions(file: $file) ?? [] as $version) {
			if ((string) $version->getRevisionId() === $revision) {
				return $version;
			}
		}

		return null;
	}//end version()

	/**
	 * The bytes of one version, or null when the backend cannot read it.
	 *
	 * @param object $version The backend's version.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	public function content(object $version): ?string {
		$stream = $this->manager()?->read($version);

		if (is_resource($stream) === false) {
			return null;
		}

		$bytes = stream_get_contents($stream);
		fclose($stream);

		if (is_string($bytes) === false) {
			return null;
		}

		return $bytes;
	}//end content()

	/**
	 * Make one version the file's current content again.
	 *
	 * @param object $version The backend's version.
	 *
	 * @return bool Whether the backend restored it.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	public function restore(object $version): bool {
		$manager = $this->manager();
		if ($manager === null) {
			return false;
		}

		return $manager->rollback($version) !== false;
	}//end restore()

	/**
	 * What the backend holds for the file, as its owner, or null.
	 *
	 * @param File $file The case file.
	 *
	 * @return array<object>|null
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function backendVersions(File $file): ?array {
		$manager = $this->manager();
		$owner   = $this->owner(file: $file);
		if ($manager === null || $owner === null) {
			return null;
		}

		$versions = $manager->getVersionsForFile($owner, $file);

		if (is_array($versions) === false) {
			return null;
		}

		return array_values(array_filter($versions, 'is_object'));
	}//end backendVersions()

	/**
	 * One version as the panel shows it.
	 *
	 * @param object $version  The backend's version.
	 * @param string $revision Its revision id.
	 *
	 * @return array{revision: string, timestamp: string, size: int|null, author: string}
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function describe(object $version, string $revision): array {
		$sent = $version->getSize();
		$size = null;
		if (is_int($sent) === true || is_float($sent) === true) {
			$size = (int) $sent;
		}

		$author = '';
		if (method_exists($version, 'getMetadataValue') === true) {
			$author = (string) ($version->getMetadataValue('author') ?? '');
		}

		return [
			'revision'  => $revision,
			'timestamp' => (new DateTimeImmutable('@' . (int) $version->getTimestamp()))->format(DateTimeInterface::ATOM),
			'size'      => $size,
			'author'    => $author,
		];
	}//end describe()

	/**
	 * The account that owns the file, or null.
	 *
	 * @param File $file The case file.
	 *
	 * @return IUser|null
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function owner(File $file): ?IUser {
		$owner = $file->getOwner();

		if ($owner instanceof IUser === true) {
			return $owner;
		}

		return $this->userManager->get(self::STORE_USER);
	}//end owner()

	/**
	 * The version manager, or null when files_versions is not there.
	 *
	 * Asked with get(), never decided by has(): the app's own container
	 * answers has() false for a service another app registers, even when
	 * get() resolves it through the server, so a has() guard read every
	 * instance as having no versions and the route answered 503 (live,
	 * NC 34, e2e-citation-integrity 1.8).
	 *
	 * @return object|null
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function manager(): ?object {
		try {
			$manager = $this->container->get(self::VERSION_MANAGER);
		} catch (ContainerExceptionInterface) {
			return null;
		}

		if (is_object($manager) === false) {
			return null;
		}

		return $manager;
	}//end manager()
}//end class
