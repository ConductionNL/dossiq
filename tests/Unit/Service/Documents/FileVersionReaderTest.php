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
			public array $versions = [];

			public ?object $askedAs = null;

			public array $rolledBack = [];

			public function getVersionsForFile(object $user, object $file): array {
				$this->askedAs = $user;
				return $this->versions;
			}

			public function read(object $version) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, 'bytes of ' . $version->getRevisionId());
				rewind($stream);
				return $stream;
			}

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
			public function __construct(private int $revision, private ?int $size, private ?string $author) {
			}

			public function getRevisionId(): int {
				return $this->revision;
			}

			public function getTimestamp(): int {
				return $this->revision;
			}

			public function getSize(): ?int {
				return $this->size;
			}

			public function getMetadataValue(string $key): ?string {
				return $key === 'author' ? $this->author : null;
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
		$file = $this->createMock(File::class);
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
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $id) {
			if ($this->hasManager === false || $id !== FileVersionReader::VERSION_MANAGER) {
				throw new RuntimeException('not there');
			}

			return $this->manager;
		});

		return new FileVersionReader(container: $container, userManager: $users ?? $this->createMock(IUserManager::class));
	}

	/**
	 * The earlier versions come newest first, without the current content, as the owner.
	 *
	 * @return void
	 */
	public function testListsEarlierVersionsNewestFirstAsTheOwner(): void {
		$owner = $this->createMock(IUser::class);

		$rows = $this->reader()->versions(file: $this->file(owner: $owner));

		$this->assertSame($owner, $this->manager->askedAs);
		$this->assertSame(['2000', '1000'], array_column($rows, 'revision'));
		$this->assertSame(
			['revision' => '1000', 'timestamp' => '1970-01-01T00:16:40+00:00', 'size' => 10, 'author' => 'anna'],
			$rows[1]
		);
		$this->assertNull($rows[0]['size']);
		$this->assertSame('', $rows[0]['author']);
	}

	/**
	 * A file that names no owner is read as the store account.
	 *
	 * @return void
	 */
	public function testFallsBackToTheStoreAccount(): void {
		$store = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->once())->method('get')->with('openregister')->willReturn($store);

		$this->reader(users: $users)->versions(file: $this->file(owner: null));

		$this->assertSame($store, $this->manager->askedAs);
	}

	/**
	 * Without files_versions the reader answers null, never an empty history.
	 *
	 * @return void
	 */
	public function testAnswersNullWithoutABackend(): void {
		$this->hasManager = false;
		$reader = $this->reader();
		$file   = $this->file(owner: $this->createMock(IUser::class));

		$this->assertNull($reader->versions(file: $file));
		$this->assertNull($reader->version(file: $file, revision: '1000'));
		$this->assertFalse($reader->restore(version: $this->version(revision: 1000, size: 1, author: null)));
	}

	/**
	 * One version is found by its revision, read and restored.
	 *
	 * @return void
	 */
	public function testFindsReadsAndRestoresOneVersion(): void {
		$reader = $this->reader();
		$file   = $this->file(owner: $this->createMock(IUser::class));

		$version = $reader->version(file: $file, revision: '1000');

		$this->assertNotNull($version);
		$this->assertNull($reader->version(file: $file, revision: '999'));
		$this->assertSame('bytes of 1000', $reader->content(version: $version));
		$this->assertTrue($reader->restore(version: $version));
		$this->assertSame([1000], $this->manager->rolledBack);
	}
}
