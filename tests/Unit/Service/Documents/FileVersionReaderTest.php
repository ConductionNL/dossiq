<?php

/**
 * Unit tests for FileVersionReader.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Documents
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Documents;

use OCA\Dossiq\Service\Documents\FileVersionReader;
use OCP\Files\File;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

/**
 * Tests that versions are read as the file's owner and shaped for the panel.
 */
final class FileVersionReaderTest extends TestCase {

	/**
	 * The fake version manager the container answers.
	 *
	 * @var object
	 */
	private object $manager;

	/**
	 * Whether the container has a version manager.
	 *
	 * @var boolean
	 */
	private bool $hasManager = true;

	/**
	 * Set up a manager holding two earlier versions and the current one.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->manager = new class {
			/**
			 * Fake state: versions.
			 *
			 * @var array
			 */
			public array $versions = [];

			/**
			 * Fake state: askedAs.
			 *
			 * @var object|null
			 */
			public ?object $askedAs = null;

			/**
			 * Fake state: rolledBack.
			 *
			 * @var array
			 */
			public array $rolledBack = [];

			/**
			 * Fake getVersionsForFile.
			 *
			 * @param object $user The user.
			 * @param object $file The file.
			 *
			 * @return array
			 */
			public function getVersionsForFile(object $user, object $file): array {
				$this->askedAs = $user;
				return $this->versions;
			}

			/**
			 * Fake read.
			 *
			 * @param object $version The version.
			 *
			 * @return mixed
			 */
			public function read(object $version) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, 'bytes of ' . $version->getRevisionId());
				rewind($stream);
				return $stream;
			}

			/**
			 * Fake rollback.
			 *
			 * @param object $version The version.
			 *
			 * @return bool
			 */
			public function rollback(object $version): bool {
				$this->rolledBack[] = $version->getRevisionId();
				return true;
			}
		};
		$this->manager->versions = [
			$this->version(revision: 1000, size: 10, author: 'anna'),
			$this->version(revision: 3000, size: 30, author: 'piet'),
			$this->version(revision: 2000, size: null, author: null),
		];
	}

	/**
	 * A backend version.
	 *
	 * @param int         $revision The revision id and timestamp.
	 * @param int|null    $size     The byte count.
	 * @param string|null $author   The author metadata.
	 *
	 * @return object
	 */
	private function version(int $revision, ?int $size, ?string $author): object {
		return new class ($revision, $size, $author) {
			/**
			 * Fake __construct.
			 *
			 * @param int $revision The revision.
			 * @param int|null $size The size.
			 * @param string|null $author The author.
			 */
			public function __construct(private int $revision, private ?int $size, private ?string $author) {
			}

			/**
			 * Fake getRevisionId.
			 *
			 * @return int
			 */
			public function getRevisionId(): int {
				return $this->revision;
			}

			/**
			 * Fake getTimestamp.
			 *
			 * @return int
			 */
			public function getTimestamp(): int {
				return $this->revision;
			}

			/**
			 * Fake getSize.
			 *
			 * @return int|null
			 */
			public function getSize(): ?int {
				return $this->size;
			}

			/**
			 * Fake getMetadataValue.
			 *
			 * @param string $key The key.
			 *
			 * @return string|null
			 */
			public function getMetadataValue(string $key): ?string {
				if ($key === 'author') {
					return $this->author;
				}

				return null;
			}
		};
	}

	/**
	 * The case file, modified at 3000 (so 3000 is its current content).
	 *
	 * @param IUser|null $owner The owner the file names.
	 *
	 * @return File
	 */
	private function file(?IUser $owner): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMTime')->willReturn(3000);
		$file->method('getOwner')->willReturn($owner);
		return $file;
	}

	/**
	 * The reader over the fakes.
	 *
	 * @param IUserManager|null $users The user manager.
	 *
	 * @return FileVersionReader
	 */
	private function reader(?IUserManager $users = null): FileVersionReader {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturnCallback(fn (string $id): bool => $this->hasManager === true && $id === FileVersionReader::VERSION_MANAGER);
		$container->method('get')->willReturnCallback(function (string $id) {
			if ($this->hasManager === false || $id !== FileVersionReader::VERSION_MANAGER) {
				throw new class('not there') extends RuntimeException implements NotFoundExceptionInterface {
				};
			}

			return $this->manager;
		});

		return new FileVersionReader(container: $container, userManager: $users ?? $this->createMock(originalClassName: IUserManager::class));
	}

	/**
	 * The earlier versions come newest first, without the current content, as the owner.
	 *
	 * @return void
	 */
	public function testListsEarlierVersionsNewestFirstAsTheOwner(): void {
		$owner = $this->createMock(originalClassName: IUser::class);

		$rows = $this->reader()->versions(file: $this->file(owner: $owner));

		$this->assertSame(expected: $owner, actual: $this->manager->askedAs);
		$this->assertSame(expected: ['2000', '1000'], actual: array_column($rows, 'revision'));
		$this->assertSame(expected: ['revision' => '1000', 'timestamp' => '1970-01-01T00:16:40+00:00', 'size' => 10, 'author' => 'anna'], actual: $rows[1]);
		$this->assertNull(actual: $rows[0]['size']);
		$this->assertSame(expected: '', actual: $rows[0]['author']);
	}

	/**
	 * A file that names no owner is read as the store account.
	 *
	 * @return void
	 */
	public function testFallsBackToTheStoreAccount(): void {
		$store = $this->createMock(originalClassName: IUser::class);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->expects($this->once())->method('get')->with('openregister')->willReturn($store);

		$this->reader(users: $users)->versions(file: $this->file(owner: null));

		$this->assertSame(expected: $store, actual: $this->manager->askedAs);
	}

	/**
	 * The app container answers has() false for another app's service while
	 * get() resolves it through the server; the reader asks get().
	 *
	 * @return void
	 */
	public function testReadsTheManagerTheAppContainerOnlyResolvesThroughTheServer(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(false);
		$container->method('get')->with(FileVersionReader::VERSION_MANAGER)->willReturn($this->manager);
		$reader = new FileVersionReader(container: $container, userManager: $this->createMock(originalClassName: IUserManager::class));

		$rows = $reader->versions(file: $this->file(owner: $this->createMock(originalClassName: IUser::class)));

		$this->assertSame(expected: ['2000', '1000'], actual: array_column($rows, 'revision'));
	}

	/**
	 * Without files_versions the reader answers null, never an empty history.
	 *
	 * @return void
	 */
	public function testAnswersNullWithoutABackend(): void {
		$this->hasManager = false;
		$reader = $this->reader();
		$file   = $this->file(owner: $this->createMock(originalClassName: IUser::class));

		$this->assertNull(actual: $reader->versions(file: $file));
		$this->assertNull(actual: $reader->version(file: $file, revision: '1000'));
		$this->assertFalse(condition: $reader->restore(version: $this->version(revision: 1000, size: 1, author: null)));
	}

	/**
	 * One version is found by its revision, read and restored.
	 *
	 * @return void
	 */
	public function testFindsReadsAndRestoresOneVersion(): void {
		$reader = $this->reader();
		$file   = $this->file(owner: $this->createMock(originalClassName: IUser::class));

		$version = $reader->version(file: $file, revision: '1000');

		$this->assertNotNull(actual: $version);
		$this->assertNull(actual: $reader->version(file: $file, revision: '999'));
		$this->assertSame(expected: 'bytes of 1000', actual: $reader->content(version: $version));
		$this->assertTrue(condition: $reader->restore(version: $version));
		$this->assertSame(expected: [1000], actual: $this->manager->rolledBack);
	}
}
