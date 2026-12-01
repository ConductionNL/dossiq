<?php

/**
 * A non-admin's page carries `setup_status: {forbidden: true}`.
 *
 * First-time setup is admin-only: `GET /api/setup/status` answers 403 to a
 * user. The shell (nextcloud-vue `useSetupStatus`) reads a preloaded
 * `setup_status` before it fetches, so a user's page settles without a
 * request that can only fail.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/setup-status-non-admin-preload/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DashboardController;
use OCA\Dossiq\Controller\Support\SurfaceLoadEvents;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Controller\DashboardController
 * @uses   \OCA\Dossiq\Service\Settings\MenuStructure
 */
final class DashboardControllerSetupStatusPreloadTest extends TestCase {

	/**
	 * Render the page for a user who is, or is not, an admin.
	 *
	 * @param bool|null $isAdmin Admin or not; null renders without a session wired.
	 *
	 * @return array<string, mixed> Every initial state the page provided.
	 */
	private function renderFor(?bool $isAdmin): array {
		$provided = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideInitialState')
			->willReturnCallback(
				static function (string $key, mixed $data) use (&$provided): void {
					$provided[$key] = $data;
				}
			);

		$session = null;
		$groups = null;
		if ($isAdmin !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('sanne');
			$session = $this->createMock(originalClassName: IUserSession::class);
			$session->method('getUser')->willReturn($user);
			$groups = $this->createMock(originalClassName: IGroupManager::class);
			$groups->method('isAdmin')->with('sanne')->willReturn($isAdmin);
		}

		$controller = new DashboardController(
			request: $this->createMock(originalClassName: IRequest::class),
			initialState: $initialState,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			surfaces: new SurfaceLoadEvents(eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class)),
			userSession: $session,
			groupManager: $groups,
		);
		$controller->page();

		return $provided;
	}//end renderFor()

	/**
	 * A user's page says setup is not theirs to read.
	 *
	 * @return void
	 */
	public function testAUsersPagePreloadsForbidden(): void {
		$provided = $this->renderFor(isAdmin: false);

		$this->assertSame(expected: ['forbidden' => true], actual: $provided['setup_status'] ?? null);
	}//end testAUsersPagePreloadsForbidden()

	/**
	 * An admin's page preloads nothing, so the shell reads the live status.
	 *
	 * @return void
	 */
	public function testAnAdminsPagePreloadsNothing(): void {
		$this->assertArrayNotHasKey(key: 'setup_status', array: $this->renderFor(isAdmin: true));
	}//end testAnAdminsPagePreloadsNothing()

	/**
	 * Without a session wired the page behaves as before.
	 *
	 * @return void
	 */
	public function testWithoutASessionThePageIsUnchanged(): void {
		$this->assertArrayNotHasKey(key: 'setup_status', array: $this->renderFor(isAdmin: null));
	}//end testWithoutASessionThePageIsUnchanged()
}//end class
