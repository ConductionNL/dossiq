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
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\Event;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A user's dossiq page says setup is not theirs to read; an admin's page asks.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
 */
#[CoversClass(\OCA\Dossiq\Listener\SetupStatusInitialStateListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\OwnPageRender::class)]
final class SetupStatusInitialStateListenerTest extends TestCase {

	/**
	 * What the listener provides for one render.
	 *
	 * @param Event             $event     The event.
	 * @param bool|null         $isAdmin   Whether the signed-in user is an admin; null for no user.
	 * @param array<int,string> $delegated The groups delegated dossiq's admin settings.
	 * @param array<int,string> $memberOf  The groups the signed-in user is in.
	 *
	 * @return array<string, mixed>
	 */
	private function provided(Event $event, ?bool $isAdmin, array $delegated=[], array $memberOf=[]): array {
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
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $userId, string $group): bool => $userId === 'sanne' && in_array($group, $memberOf, true)
		);

		$listener = new SetupStatusInitialStateListener(
			initialState: $initialState,
			userSession: $session,
			groupManager: $groups,
			db: $this->delegationRows(groups: $delegated)
		);
		$listener->handle(event: $event);

		return $provided;
	}//end provided()

	/**
	 * A database whose authorized_groups rows delegate dossiq's admin settings to the given groups.
	 *
	 * @param array<int,string> $groups The delegated group ids.
	 *
	 * @return IDBConnection
	 */
	private function delegationRows(array $groups): IDBConnection {
		$rows = array_map(static fn (string $group): array => ['group_id' => $group], $groups);
		$rows[] = false;

		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...$rows);

		$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
		$expr->method('eq')->willReturn('class = :class');

		$query = $this->createMock(originalClassName: IQueryBuilder::class);
		$query->method('select')->willReturnSelf();
		$query->method('from')->willReturnSelf();
		$query->method('where')->willReturnSelf();
		$query->method('expr')->willReturn($expr);
		$query->method('createNamedParameter')->willReturn(':class');
		$query->method('executeQuery')->willReturn($result);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);

		return $db;
	}//end delegationRows()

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
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-user-opens-dossiq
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
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-an-administrator-opens-dossiq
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
	 * A delegated administrator's page preloads nothing: the status endpoint admits them.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-delegated-administrator-opens-dossiq
	 *
	 * @return void
	 */
	public function testADelegatedAdminsPagePreloadsNothing(): void {
		$this->assertSame(
			expected: [],
			actual: $this->provided(
				event: $this->rendered(app: 'dossiq', loggedIn: true),
				isAdmin: false,
				delegated: ['zaakbeheer'],
				memberOf: ['zaakbeheer']
			)
		);
	}//end testADelegatedAdminsPagePreloadsNothing()

	/**
	 * A user outside every delegated group still gets the forbidden preload.
	 *
	 * @return void
	 */
	public function testAUserOutsideTheDelegatedGroupsPreloadsForbidden(): void {
		$this->assertSame(
			expected: ['setup_status' => ['forbidden' => true]],
			actual: $this->provided(
				event: $this->rendered(app: 'dossiq', loggedIn: true),
				isAdmin: false,
				delegated: ['zaakbeheer'],
				memberOf: ['behandelaars']
			)
		);
	}//end testAUserOutsideTheDelegatedGroupsPreloadsForbidden()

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
