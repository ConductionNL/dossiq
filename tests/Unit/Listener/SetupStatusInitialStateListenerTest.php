<?php

/**
 * Dossiq SetupStatusInitialStateListener test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\SetupStatusInitialStateListener;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * A user's dossiq page says setup is not theirs to read; an admin's page asks.
 *
 * @covers \OCA\Dossiq\Listener\SetupStatusInitialStateListener
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
 * @uses \OCA\Dossiq\Listener\Support\OwnPageRender
 */
final class SetupStatusInitialStateListenerTest extends TestCase {

	/**
	 * What the listener provides for one render.
	 *
	 * @param Event     $event   The event.
	 * @param bool|null $isAdmin Whether the signed-in user is an admin; null for no user.
	 *
	 * @return array<string, mixed>
	 */
	private function provided(Event $event, ?bool $isAdmin): array {
		$provided     = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $data) use (&$provided): void {
				$provided[$key] = $data;
			}
		);

		$user = null;
		if ($isAdmin !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('sanne');
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnMap([['sanne', $isAdmin === true]]);

		$listener = new SetupStatusInitialStateListener(initialState: $initialState, userSession: $session, groupManager: $groups);
		$listener->handle(event: $event);

		return $provided;
	}//end provided()

	/**
	 * A render event.
	 *
	 * @param string $app      The response's app.
	 * @param bool   $loggedIn Whether a user is logged in.
	 *
	 * @return BeforeTemplateRenderedEvent
	 */
	private function rendered(string $app, bool $loggedIn): BeforeTemplateRenderedEvent {
		$response = $this->createMock(originalClassName: TemplateResponse::class);
		$response->method('getApp')->willReturn($app);
		$event = $this->createMock(originalClassName: BeforeTemplateRenderedEvent::class);
		$event->method('isLoggedIn')->willReturn($loggedIn);
		$event->method('getResponse')->willReturn($response);

		return $event;
	}//end rendered()

	/**
	 * A user's dossiq page preloads the forbidden status.
	 *
	 * @return void
	 */
	public function testAUsersPagePreloadsForbidden(): void {
		$this->assertSame(
			expected: ['setup_status' => ['forbidden' => true]],
			actual: $this->provided(event: $this->rendered(app: 'dossiq', loggedIn: true), isAdmin: false)
		);
	}//end testAUsersPagePreloadsForbidden()

	/**
	 * An admin's dossiq page preloads nothing, so the shell reads the live status.
	 *
	 * @return void
	 */
	public function testAnAdminsPagePreloadsNothing(): void {
		$this->assertSame(
			expected: [],
			actual: $this->provided(event: $this->rendered(app: 'dossiq', loggedIn: true), isAdmin: true)
		);
	}//end testAnAdminsPagePreloadsNothing()

	/**
	 * Without a user in the session the status is forbidden too.
	 *
	 * @return void
	 */
	public function testNoUserPreloadsForbidden(): void {
		$this->assertSame(
			expected: ['setup_status' => ['forbidden' => true]],
			actual: $this->provided(event: $this->rendered(app: 'dossiq', loggedIn: true), isAdmin: null)
		);
	}//end testNoUserPreloadsForbidden()

	/**
	 * Another app's page, an anonymous render or another event gets nothing.
	 *
	 * @return void
	 */
	public function testEverythingElseGetsNothing(): void {
		$this->assertSame(expected: [], actual: $this->provided(event: $this->rendered(app: 'files', loggedIn: true), isAdmin: false));
		$this->assertSame(expected: [], actual: $this->provided(event: $this->rendered(app: 'dossiq', loggedIn: false), isAdmin: false));
		$this->assertSame(expected: [], actual: $this->provided(event: new Event(), isAdmin: false));
	}//end testEverythingElseGetsNothing()
}//end class
