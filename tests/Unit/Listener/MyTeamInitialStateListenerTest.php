<?php

/**
 * Tests for MyTeamInitialStateListener.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\PrimaryTeamServiceInterface;
use OCA\Dossiq\Listener\MyTeamInitialStateListener;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for MyTeamInitialStateListener.
 */
final class MyTeamInitialStateListenerTest extends TestCase {

	/**
	 * Run the listener for one page and collect what it provided.
	 *
	 * @param string                                 $app      The app whose page renders.
	 * @param bool                                   $loggedIn Whether the page is a logged-in one.
	 * @param array<int, array<string, string>>|null $teams    The teams the service answers; null makes it throw.
	 * @param bool                                   $withUser Whether a user is signed in.
	 *
	 * @return array<string, mixed> The initial state provided.
	 */
	private function provided(string $app, bool $loggedIn, ?array $teams, bool $withUser=true): array {
		$provided     = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideInitialState')
			->willReturnCallback(
				static function (string $key, mixed $data) use (&$provided): void {
					$provided[$key] = $data;
				}
			);
		$service = $this->createMock(originalClassName: PrimaryTeamServiceInterface::class);
		if ($teams === null) {
			$service->method('teamsOf')->willThrowException(new RuntimeException('roles unreadable'));
		} else {
			$service->method('teamsOf')->willReturn($teams);
		}

		$user = null;
		if ($withUser === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$response = $this->createMock(originalClassName: TemplateResponse::class);
		$response->method('getApp')->willReturn($app);
		$event = $this->createMock(originalClassName: BeforeTemplateRenderedEvent::class);
		$event->method('isLoggedIn')->willReturn($loggedIn);
		$event->method('getResponse')->willReturn($response);

		(new MyTeamInitialStateListener(initialState: $initialState, teams: $service, userSession: $session))->handle(event: $event);
		return $provided;
	}//end provided()

	/**
	 * Dossiq's own page carries the teams in the shape of GET /api/me/team.
	 *
	 * @return void
	 */
	public function testDossiqsPageCarriesTheTeams(): void {
		$teams = [
			['groupId' => 'woo', 'name' => 'Woo en informatie'],
			['groupId' => 'vergunningen', 'name' => 'Vergunningen'],
		];
		$this->assertSame(
			expected: [
				'me_team' => [
					'groupId'  => 'woo',
					'name'     => 'Woo en informatie',
					'groupIds' => ['woo', 'vergunningen'],
					'names'    => ['Woo en informatie', 'Vergunningen'],
				],
			],
			actual: $this->provided(app: 'dossiq', loggedIn: true, teams: $teams)
		);
	}//end testDossiqsPageCarriesTheTeams()

	/**
	 * A team whose queue includes its sub-teams carries their groups too,
	 * exactly as GET /api/me/team lists them (TeamQueueGroupIds).
	 *
	 * @return void
	 */
	public function testSubTeamGroupsAreCarriedLikeTheEndpoint(): void {
		$teams = [
			['groupId' => 'woo', 'name' => 'Woo en informatie', 'groupIds' => ['woo', 'woo-intake']],
			['groupId' => 'vergunningen', 'name' => 'Vergunningen'],
		];
		$this->assertSame(
			expected: ['woo', 'woo-intake', 'vergunningen'],
			actual: $this->provided(app: 'dossiq', loggedIn: true, teams: $teams)['me_team']['groupIds']
		);
	}//end testSubTeamGroupsAreCarriedLikeTheEndpoint()

	/**
	 * A user in no team gets nulls and empty lists.
	 *
	 * @return void
	 */
	public function testNoTeamIsCarriedAsNone(): void {
		$this->assertSame(
			expected: ['me_team' => ['groupId' => null, 'name' => null, 'groupIds' => [], 'names' => []]],
			actual: $this->provided(app: 'dossiq', loggedIn: true, teams: [])
		);
	}//end testNoTeamIsCarriedAsNone()

	/**
	 * Unreadable roles or no user: nothing is carried, so the page asks the endpoint.
	 *
	 * @return void
	 */
	public function testNothingWhenTheTeamCannotBeRead(): void {
		$this->assertSame(expected: [], actual: $this->provided(app: 'dossiq', loggedIn: true, teams: null));
		$this->assertSame(expected: [], actual: $this->provided(app: 'dossiq', loggedIn: true, teams: [], withUser: false));
	}//end testNothingWhenTheTeamCannotBeRead()

	/**
	 * Another app's page, a public page and an unrelated event get nothing.
	 *
	 * @return void
	 */
	public function testOtherPagesGetNothing(): void {
		$this->assertSame(expected: [], actual: $this->provided(app: 'files', loggedIn: true, teams: []));
		$this->assertSame(expected: [], actual: $this->provided(app: 'dossiq', loggedIn: false, teams: []));

		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->expects($this->never())->method('provideInitialState');
		(new MyTeamInitialStateListener(
			initialState: $initialState,
			teams: $this->createMock(originalClassName: PrimaryTeamServiceInterface::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
		))->handle(event: new Event());
	}//end testOtherPagesGetNothing()
}//end class
