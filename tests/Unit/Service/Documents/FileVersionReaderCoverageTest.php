<?php

/**
 * FileVersionReader odd-backend tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Documents
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Documents\FileVersionReader::class)]
class FileVersionReaderCoverageTest extends TestCase {

	/**
	 * The reader over a container answering the given version manager.
	 *
	 * @param mixed $manager What the container answers.
	 *
	 * @return FileVersionReader The reader.
	 */
	private function reader(mixed $manager): FileVersionReader {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($manager);

		return new FileVersionReader(container: $container, userManager: $this->createMock(originalClassName: IUserManager::class));
	}//end reader()

	/**
	 * A file owned by a user.
	 *
	 * @return File The file.
	 */
	private function file(): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getOwner')->willReturn($this->createMock(originalClassName: IUser::class));
		return $file;
	}//end file()

	/**
	 * A manager that answers something other than a stream has no content.
	 *
	 * @return void
	 */
	public function testNonStreamHasNoContent(): void {
		$manager = new class {
			/**
			 * Not a stream.
			 *
			 * @param object $version The version.
			 *
			 * @return string Not a resource.
			 */
			public function read(object $version): string {
				return 'bytes';
			}//end read()
		};

		$this->assertNull(actual: $this->reader(manager: $manager)->content(version: new stdClass()));
	}//end testNonStreamHasNoContent()

	/**
	 * A stream's bytes are the content.
	 *
	 * @return void
	 */
	public function testStreamIsTheContent(): void {
		$manager = new class {
			/**
			 * A stream.
			 *
			 * @param object $version The version.
			 *
			 * @return mixed The stream.
			 */
			public function read(object $version): mixed {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, 'versie 1');
				rewind($stream);
				return $stream;
			}//end read()
		};

		$this->assertSame(expected: 'versie 1', actual: $this->reader(manager: $manager)->content(version: new stdClass()));
	}//end testStreamIsTheContent()

	/**
	 * A backend answering no list has no versions.
	 *
	 * @return void
	 */
	public function testNonListAnswerHasNoVersions(): void {
		$manager = new class {
			/**
			 * Not a list.
			 *
			 * @param IUser $user The owner.
			 * @param File  $file The file.
			 *
			 * @return mixed Not an array.
			 */
			public function getVersionsForFile(IUser $user, File $file): mixed {
				return false;
			}//end getVersionsForFile()
		};

		$this->assertNull(actual: $this->reader(manager: $manager)->versions(file: $this->file()));
	}//end testNonListAnswerHasNoVersions()

	/**
	 * A container answering a non-object is no version manager.
	 *
	 * @return void
	 */
	public function testNonObjectManagerIsNone(): void {
		$reader = $this->reader(manager: 'not a manager');

		$this->assertFalse(condition: $reader->restore(version: new stdClass()));
		$this->assertNull(actual: $reader->content(version: new stdClass()));
	}//end testNonObjectManagerIsNone()
}//end class
