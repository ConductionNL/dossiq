<?php

/**
 * Unit tests for EditShare.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File {
	if (class_exists(UserShareGrant::class) === false) {
		/**
		 * Stand-in for OpenRegister's grant: the node, the user and the permissions.
		 */
		final class UserShareGrant {
			/**
			 * Constructor.
			 *
			 * @param mixed  $node        The node.
			 * @param string $userId      The user.
			 * @param int    $permissions The permissions.
			 */
			public function __construct(
				public readonly mixed $node,
				public readonly string $userId,
				public readonly int $permissions = 31,
			) {
			}
		}
	}
}

namespace OCA\Dossiq\Tests\Unit\Controller\Support {

	use OCA\Dossiq\Controller\Support\EditShare;
	use OCP\App\IAppManager;
	use OCP\AppFramework\Http;
	use OCP\Files\File;
	use OCP\IURLGenerator;
	use OCP\IUser;
	use OCP\Share\IManager as IShareManager;
	use PHPUnit\Framework\TestCase;
	use Psr\Container\ContainerInterface;
	use Psr\Log\LoggerInterface;
	use RuntimeException;

	/**
	 * Tests the share of a file for editing and the link it answers.
	 */
	final class EditShareTest extends TestCase {

		/**
		 * A share the sharing handler refuses answers an error, logs it, and accepts nothing.
		 *
		 * @return void
		 */
		public function testARefusedShareAnswersAnErrorAndIsLogged(): void {
			$shareManager = $this->createMock(originalClassName: IShareManager::class);
			$shareManager->expects(self::never())->method('getSharesBy');
			$container = $this->createMock(originalClassName: ContainerInterface::class);
			$container->method('get')->willReturnCallback(
				function (string $id) use ($shareManager) {
					if ($id === EditShare::SHARING_HANDLER) {
						throw new RuntimeException('no openregister');
					}

					return $shareManager;
				}
			);
			$logger = $this->createMock(originalClassName: LoggerInterface::class);
			$logger->expects(self::once())->method('warning');

			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('pieter');
			$file = $this->createMock(originalClassName: File::class);
			$file->method('getId')->willReturn(42);

			$response = (new EditShare(
				urlGenerator: $this->createMock(originalClassName: IURLGenerator::class),
				appManager: $this->createMock(originalClassName: IAppManager::class),
				container: $container,
				logger: $logger,
			))->share(user: $user, node: $file);

			self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
			self::assertSame(expected: 'This file could not be opened for editing.', actual: $response->getData()['error']);
		}//end testARefusedShareAnswersAnErrorAndIsLogged()

		/**
		 * The grant is for the caller with read and update only, and the answer carries the file and its link.
		 *
		 * @return void
		 */
		public function testTheGrantIsReadAndUpdateForTheCaller(): void {
			$handler = new class {
				/**
				 * The grants the handler was given.
				 *
				 * @var array<int, object>
				 */
				public array $grants = [];

				/**
				 * Keep the grant.
				 *
				 * @param object $grant The grant.
				 *
				 * @return void
				 */
				public function shareFileWithUser(object $grant): void {
					$this->grants[] = $grant;
				}
			};
			$shareManager = $this->createMock(originalClassName: IShareManager::class);
			$shareManager->method('getSharesBy')->willReturn([]);
			$container = $this->createMock(originalClassName: ContainerInterface::class);
			$container->method('get')->willReturnCallback(
				function (string $id) use ($handler, $shareManager) {
					if ($id === EditShare::SHARING_HANDLER) {
						return $handler;
					}

					return $shareManager;
				}
			);
			$urls = $this->createMock(originalClassName: IURLGenerator::class);
			$urls->method('linkToRoute')->with('files.View.showFile', ['fileid' => 7])->willReturn('/index.php/f/7');

			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('anna');
			$file = $this->createMock(originalClassName: File::class);
			$file->method('getId')->willReturn(7);
			$file->method('getMimetype')->willReturn('text/plain');

			$response = (new EditShare(
				urlGenerator: $urls,
				appManager: $this->createMock(originalClassName: IAppManager::class),
				container: $container,
				logger: $this->createMock(originalClassName: LoggerInterface::class),
			))->share(user: $user, node: $file);

			self::assertSame(expected: ['fileId' => 7, 'url' => '/index.php/f/7'], actual: $response->getData());
			self::assertCount(expectedCount: 1, haystack: $handler->grants);
			self::assertSame(expected: 'anna', actual: $handler->grants[0]->userId);
			self::assertSame(expected: 3, actual: $handler->grants[0]->permissions);
		}//end testTheGrantIsReadAndUpdateForTheCaller()
	}//end class
}
