<?php

/**
 * OwnedFileFinder unit tests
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

use OCA\Dossiq\Service\Support\OwnedFileFinder;
use OCP\Files\Config\ICachedMountFileInfo;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Service\Support\OwnedFileFinder::class)]
class OwnedFileFinderTest extends TestCase {

	/**
	 * No id is no file, and nothing is asked.
	 *
	 * @return void
	 */
	public function testNoIdIsNoFile(): void {
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->expects(self::never())->method('getFirstNodeById');
		$cache = $this->createMock(originalClassName: IUserMountCache::class);
		$cache->expects(self::never())->method('getMountsForFileId');

		self::assertNull(actual: (new OwnedFileFinder(rootFolder: $root, mountCache: $cache))->byId(fileId: 0));
	}//end testNoIdIsNoFile()

	/**
	 * A file the root sees is returned without asking the mount cache.
	 *
	 * @return void
	 */
	public function testAFileTheRootSeesIsTakenFromTheRoot(): void {
		$file = $this->createMock(originalClassName: File::class);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getFirstNodeById')->with(7)->willReturn($file);
		$cache = $this->createMock(originalClassName: IUserMountCache::class);
		$cache->expects(self::never())->method('getMountsForFileId');

		self::assertSame(expected: $file, actual: (new OwnedFileFinder(rootFolder: $root, mountCache: $cache))->byId(fileId: 7));
	}//end testAFileTheRootSeesIsTakenFromTheRoot()

	/**
	 * A file the root cannot see yet is read through the folder of its mount's owner.
	 *
	 * @return void
	 */
	public function testAFileTheRootCannotSeeIsReadThroughItsOwnersFolder(): void {
		$file = $this->createMock(originalClassName: File::class);
		$ownerFolder = $this->createMock(originalClassName: Folder::class);
		$ownerFolder->method('getFirstNodeById')->with(7)->willReturn($file);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn(null);
		$root->method('getUserFolder')->with('openregister')->willReturn($ownerFolder);

		$finder = new OwnedFileFinder(rootFolder: $root, mountCache: $this->cacheOwnedBy(uid: 'openregister'));
		self::assertSame(expected: $file, actual: $finder->byId(fileId: 7));
	}//end testAFileTheRootCannotSeeIsReadThroughItsOwnersFolder()

	/**
	 * Without a mount cache, or when the owner's folder holds no file either, there is no file.
	 *
	 * @return void
	 */
	public function testNoCacheOrNoOwnedFileIsNoFile(): void {
		$ownerFolder = $this->createMock(originalClassName: Folder::class);
		$ownerFolder->method('getFirstNodeById')->willReturn($this->createMock(originalClassName: Folder::class));
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn(null);
		$root->method('getUserFolder')->willReturn($ownerFolder);

		self::assertNull(actual: (new OwnedFileFinder(rootFolder: $root, mountCache: null))->byId(fileId: 7));
		self::assertNull(actual: (new OwnedFileFinder(rootFolder: $root, mountCache: $this->cacheOwnedBy(uid: 'openregister')))->byId(fileId: 7));
	}//end testNoCacheOrNoOwnedFileIsNoFile()

	/**
	 * The injectable finder answers through the owner's folder too.
	 *
	 * @return void
	 */
	public function testTheFinderReadsThroughTheOwnersFolder(): void {
		$file = $this->createMock(originalClassName: File::class);
		$ownerFolder = $this->createMock(originalClassName: Folder::class);
		$ownerFolder->method('getFirstNodeById')->willReturn($file);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn(null);
		$root->method('getUserFolder')->willReturn($ownerFolder);

		$finder = new OwnedFileFinder(rootFolder: $root, mountCache: $this->cacheOwnedBy(uid: 'openregister'));
		self::assertSame(expected: $file, actual: $finder->byId(fileId: 7));
		self::assertNull(actual: (new OwnedFileFinder(rootFolder: $root))->byId(fileId: 7));
	}//end testTheFinderReadsThroughTheOwnersFolder()

	/**
	 * A mount cache naming one owner for every file.
	 *
	 * @param string $uid The owner's uid.
	 *
	 * @return IUserMountCache The cache.
	 */
	private function cacheOwnedBy(string $uid): IUserMountCache {
		$owner = $this->createMock(originalClassName: IUser::class);
		$owner->method('getUID')->willReturn($uid);
		$mount = $this->createMock(originalClassName: ICachedMountFileInfo::class);
		$mount->method('getUser')->willReturn($owner);
		$cache = $this->createMock(originalClassName: IUserMountCache::class);
		$cache->method('getMountsForFileId')->willReturn([$mount]);

		return $cache;
	}//end cacheOwnedBy()
}//end class
