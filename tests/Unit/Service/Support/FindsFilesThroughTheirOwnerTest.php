<?php

/**
 * FindsFilesThroughTheirOwner unit tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\FindsFilesThroughTheirOwner;
use OCP\Files\Config\ICachedMountFileInfo;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * A host exposing the trait's lookup.
 */
class OwnedFileLookupHost {

	use FindsFilesThroughTheirOwner;

	/**
	 * @param IRootFolder|null     $rootFolder The root folder.
	 * @param IUserMountCache|null $mountCache The mount cache.
	 * @param int                  $fileId     The file id.
	 * @return File|null The file.
	 */
	public function find(?IRootFolder $rootFolder, ?IUserMountCache $mountCache, int $fileId): ?File {
		return $this->ownedFileById(rootFolder: $rootFolder, mountCache: $mountCache, fileId: $fileId);
	}//end find()
}//end class

/**
 * @covers \OCA\Dossiq\Service\Support\FindsFilesThroughTheirOwner
 */
class FindsFilesThroughTheirOwnerTest extends TestCase {

	/**
	 * No id, or no root, is no file, and nothing is asked.
	 *
	 * @return void
	 */
	public function testNoIdOrNoRootIsNoFile(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->expects(self::never())->method('getFirstNodeById');
		$cache = $this->createMock(IUserMountCache::class);
		$cache->expects(self::never())->method('getMountsForFileId');

		self::assertNull((new OwnedFileLookupHost())->find(rootFolder: $root, mountCache: $cache, fileId: 0));
		self::assertNull((new OwnedFileLookupHost())->find(rootFolder: null, mountCache: $cache, fileId: 7));
	}//end testNoIdOrNoRootIsNoFile()

	/**
	 * A file the root sees is returned without asking the mount cache.
	 *
	 * @return void
	 */
	public function testAFileTheRootSeesIsTakenFromTheRoot(): void {
		$file = $this->createMock(File::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->with(7)->willReturn($file);
		$cache = $this->createMock(IUserMountCache::class);
		$cache->expects(self::never())->method('getMountsForFileId');

		self::assertSame($file, (new OwnedFileLookupHost())->find(rootFolder: $root, mountCache: $cache, fileId: 7));
	}//end testAFileTheRootSeesIsTakenFromTheRoot()

	/**
	 * A file the root cannot see yet is read through the folder of its mount's owner.
	 *
	 * @return void
	 */
	public function testAFileTheRootCannotSeeIsReadThroughItsOwnersFolder(): void {
		$file = $this->createMock(File::class);
		$ownerFolder = $this->createMock(Folder::class);
		$ownerFolder->method('getFirstNodeById')->with(7)->willReturn($file);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn(null);
		$root->method('getUserFolder')->with('openregister')->willReturn($ownerFolder);

		self::assertSame($file, (new OwnedFileLookupHost())->find(rootFolder: $root, mountCache: $this->cacheOwnedBy(uid: 'openregister'), fileId: 7));
	}//end testAFileTheRootCannotSeeIsReadThroughItsOwnersFolder()

	/**
	 * Without a mount cache, or when the owner's folder holds no file either, there is no file.
	 *
	 * @return void
	 */
	public function testNoCacheOrNoOwnedFileIsNoFile(): void {
		$ownerFolder = $this->createMock(Folder::class);
		$ownerFolder->method('getFirstNodeById')->willReturn($this->createMock(Folder::class));
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn(null);
		$root->method('getUserFolder')->willReturn($ownerFolder);

		self::assertNull((new OwnedFileLookupHost())->find(rootFolder: $root, mountCache: null, fileId: 7));
		self::assertNull((new OwnedFileLookupHost())->find(rootFolder: $root, mountCache: $this->cacheOwnedBy(uid: 'openregister'), fileId: 7));
	}//end testNoCacheOrNoOwnedFileIsNoFile()

	/**
	 * A mount cache naming one owner for every file.
	 *
	 * @param string $uid The owner's uid.
	 *
	 * @return IUserMountCache The cache.
	 */
	private function cacheOwnedBy(string $uid): IUserMountCache {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn($uid);
		$mount = $this->createMock(ICachedMountFileInfo::class);
		$mount->method('getUser')->willReturn($owner);
		$cache = $this->createMock(IUserMountCache::class);
		$cache->method('getMountsForFileId')->willReturn([$mount]);

		return $cache;
	}//end cacheOwnedBy()
}//end class
