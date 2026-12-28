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
 * @spec openspec/changes/page-renders-without-openregister-reads/specs/my-team/spec.md#requirement-the-page-carries-the-teams-without-reading-openregister
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\MyTeamInitialStateListener;
use OCA\Dossiq\Service\Team\CarriedTeams;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The page carries the answer GET /api/me/team last gave, and reads no organisation roles itself.
 */
final class MyTeamInitialStateListenerTest extends TestCase {

	/**
	 * The initial state the listener provides.
	 *
	 * @param string     $app      The app whose page renders.
	 * @param bool       $loggedIn Whether the page is a logged-in page.
	 * @param array|null $kept     The answer kept for the reader, or null.
	 * @param bool       $withUser Whether there is a reader.
	 *
	 * @return array<string, mixed> The provided state by key.
	 */
	private function provided(string $app, bool $loggedIn, ?array $kept, bool $withUser=true): array {
		$provided     = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideInitialState')
			->willReturnCallback(
				static function (string $key, mixed $data) use (&$provided): void {
					$provided[$key] = $data;
				}
			);

		$carried = $this->createMock(originalClassName: CarriedTeams::class);
		$carried->method('recalled')->willReturnCallback(
			static function (string $userId) use ($kept): ?array {
				if ($userId !== 'pieter') {
					return null;
				}

				return $kept;
			}
		);

		$user = null;
		if ($withUser === true) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('pieter');
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$response = $this->createMock(originalClassName: TemplateResponse::class);
		$response->method('getApp')->willReturn($app);
		$event = $this->createMock(originalClassName: BeforeTemplateRenderedEvent::class);
		$event->method('isLoggedIn')->willReturn($loggedIn);
		$event->method('getResponse')->willReturn($response);

		(new MyTeamInitialStateListener(initialState: $initialState, carried: $carried, userSession: $session))->handle(event: $event);

		return $provided;
	}//end provided()

	/**
	 * Dossiq's page carries the answer the endpoint gave this reader.
	 *
	 * @return void
	 */
	public function testDossiqsPageCarriesTheKeptAnswer(): void {
		$kept = [
			'groupId'  => 'woo',
			'name'     => 'Woo en informatie',
			'groupIds' => ['woo', 'vergunningen'],
			'names'    => ['Woo en informatie', 'Vergunningen'],
		];

		$this->assertSame(
			expected: ['me_team' => $kept],
			actual: $this->provided(app: 'dossiq', loggedIn: true, kept: $kept)
		);
	}//end testDossiqsPageCarriesTheKeptAnswer()

	/**
	 * Without a kept answer nothing is carried, so the frontend asks the endpoint.
	 *
	 * @return void
	 */
	public function testNothingWithoutAKeptAnswer(): void {
		$this->assertSame(expected: [], actual: $this->provided(app: 'dossiq', loggedIn: true, kept: null));
		$this->assertSame(expected: [], actual: $this->provided(app: 'dossiq', loggedIn: true, kept: ['groupId' => 'woo'], withUser: false));
	}//end testNothingWithoutAKeptAnswer()

	/**
	 * Other apps' pages and logged-out pages get nothing.
	 *
	 * @return void
	 */
	public function testOtherPagesGetNothing(): void {
		$this->assertSame(expected: [], actual: $this->provided(app: 'files', loggedIn: true, kept: ['groupId' => 'woo']));
		$this->assertSame(expected: [], actual: $this->provided(app: 'dossiq', loggedIn: false, kept: ['groupId' => 'woo']));

		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->expects($this->never())->method('provideInitialState');
		(new MyTeamInitialStateListener(
			initialState: $initialState,
			carried: $this->createMock(originalClassName: CarriedTeams::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
		))->handle(event: new Event());
	}//end testOtherPagesGetNothing()
}//end class
