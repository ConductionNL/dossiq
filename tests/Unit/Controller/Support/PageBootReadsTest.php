<?php

/**
 * PageBootReads Unit Tests
 *
 * The page carries the reads its shell asks at boot: each read that answers
 * 200 is carried as `{path, data}`; a refused or failing one is left out; the
 * setup status is carried for an administrator only; nothing is carried
 * without a session.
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
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\ManifestController;
use OCA\Dossiq\Controller\MyTeamController;
use OCA\Dossiq\Controller\PreferencesController;
use OCA\Dossiq\Controller\SettingsController;
use OCA\Dossiq\Controller\SetupController;
use OCA\Dossiq\Controller\Support\AdminCaller;
use OCA\Dossiq\Controller\Support\PageBootReads;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for PageBootReads.
 *
 * @covers \OCA\Dossiq\Controller\Support\PageBootReads
 */
final class PageBootReadsTest extends TestCase {

	/**
	 * The caller's standing: signed in or not, admin or not.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 * @param bool $admin    Whether that user is an administrator.
	 *
	 * @return AdminCaller
	 */
	private function caller(bool $signedIn, bool $admin=false): AdminCaller {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user    = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session->method('getUser')->willReturn(null);
		if ($signedIn === true) {
			$session = $this->createMock(originalClassName: IUserSession::class);
			$session->method('getUser')->willReturn($user);
		}
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return new AdminCaller(userSession: $session, groupManager: $groups);
	}//end caller()

	/**
	 * A container whose controllers answer as given.
	 *
	 * @param array<string, mixed> $answers Controller class => response, or a Throwable to throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $answers): ContainerInterface {
		$controller = static function (mixed $answer): object {
			return new class($answer) {

				/**
				 * Constructor.
				 *
				 * @param mixed $answer The response, or a Throwable to throw.
				 */
				public function __construct(private readonly mixed $answer) {
				}//end __construct()

				/**
				 * Every action answers the same.
				 *
				 * @param string $name The action.
				 * @param array  $args Its arguments.
				 *
				 * @return mixed
				 */
				public function __call(string $name, array $args): mixed {
					if ($this->answer instanceof \Throwable) {
						throw $this->answer;
					}

					return $this->answer;
				}//end __call()
			};
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $controller($answers[$id] ?? new JSONResponse(data: [], statusCode: 404))
		);

		return $container;
	}//end container()

	/**
	 * Every read that answers 200 is carried, by path, with its data.
	 *
	 * @return void
	 */
	public function testCarriesEachReadThatAnswers(): void {
		$reads = new PageBootReads(
			container: $this->container(
				answers: [
					ManifestController::class    => new JSONResponse(data: ['menu' => []]),
					SettingsController::class    => new JSONResponse(data: ['register' => 'dossiq']),
					MyTeamController::class      => new JSONResponse(data: ['groupId' => null]),
					PreferencesController::class => new JSONResponse(data: ['value' => null]),
				]
			),
			adminCaller: $this->caller(signedIn: true),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		self::assertSame(
			expected: [
				['path' => '/api/manifest', 'data' => ['menu' => []]],
				['path' => '/api/settings', 'data' => ['register' => 'dossiq']],
				['path' => '/api/me/team', 'data' => ['groupId' => null]],
				['path' => '/api/preferences/cn_saved_view_menu', 'data' => ['value' => null]],
			],
			actual: $reads->reads()
		);
	}//end testCarriesEachReadThatAnswers()

	/**
	 * A refused or failing read is left out, so the browser asks it.
	 *
	 * @return void
	 */
	public function testLeavesOutARefusedOrFailingRead(): void {
		$reads = new PageBootReads(
			container: $this->container(
				answers: [
					ManifestController::class    => new JSONResponse(data: [], statusCode: 401),
					SettingsController::class    => new RuntimeException('settings unreadable'),
					MyTeamController::class      => new JSONResponse(data: ['message' => 'roles unreadable'], statusCode: 503),
					PreferencesController::class => new JSONResponse(data: ['value' => 'x']),
				]
			),
			adminCaller: $this->caller(signedIn: true),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		self::assertSame(expected: [['path' => '/api/preferences/cn_saved_view_menu', 'data' => ['value' => 'x']]], actual: $reads->reads());
	}//end testLeavesOutARefusedOrFailingRead()

	/**
	 * An administrator's page also carries the setup status, under nextcloud-vue's key.
	 *
	 * @return void
	 */
	public function testCarriesTheSetupStatusForAnAdministrator(): void {
		$provided = [];
		$state    = $this->createMock(originalClassName: IInitialState::class);
		$state->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $data) use (&$provided): void {
				$provided[$key] = $data;
			}
		);

		$reads = new PageBootReads(
			container: $this->container(answers: [SetupController::class => new DataResponse(data: ['completed' => true])]),
			adminCaller: $this->caller(signedIn: true, admin: true),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$reads->provideTo(state: $state);

		self::assertSame(expected: ['completed' => true], actual: $provided['setup_status']);
		self::assertSame(expected: [], actual: $provided[PageBootReads::STATE_KEY]);
	}//end testCarriesTheSetupStatusForAnAdministrator()

	/**
	 * Someone who is not an administrator gets no setup status; the shell asks it.
	 *
	 * @return void
	 */
	public function testCarriesNoSetupStatusForOthers(): void {
		$provided = [];
		$state    = $this->createMock(originalClassName: IInitialState::class);
		$state->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $data) use (&$provided): void {
				$provided[$key] = $data;
			}
		);

		$reads = new PageBootReads(
			container: $this->container(answers: [SetupController::class => new DataResponse(data: ['completed' => true])]),
			adminCaller: $this->caller(signedIn: true),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$reads->provideTo(state: $state);

		self::assertArrayNotHasKey(key: 'setup_status', array: $provided);
		self::assertArrayHasKey(key: PageBootReads::STATE_KEY, array: $provided);
	}//end testCarriesNoSetupStatusForOthers()

	/**
	 * Without a session nothing is carried and no controller is built.
	 *
	 * @return void
	 */
	public function testCarriesNothingWithoutASession(): void {
		$state = $this->createMock(originalClassName: IInitialState::class);
		$state->expects(self::never())->method('provideInitialState');
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects(self::never())->method('get');

		(new PageBootReads(
			container: $container,
			adminCaller: $this->caller(signedIn: false),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		))->provideTo(state: $state);
	}//end testCarriesNothingWithoutASession()
}//end class
