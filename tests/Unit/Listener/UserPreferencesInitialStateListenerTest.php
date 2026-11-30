<?php

/**
 * The page hands the frontend the reader's preferences (user-preferences-initial-state).
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/user-preferences-initial-state/specs/user-preferences-initial-state/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\UserPreferencesInitialStateListener;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for UserPreferencesInitialStateListener.
 */
final class UserPreferencesInitialStateListenerTest extends TestCase {

	/**
	 * Run the listener for one page and collect what it provided.
	 *
	 * @param string                $app      The app whose page renders.
	 * @param bool                  $loggedIn Whether the page is a logged-in one.
	 * @param array<string, string> $values   The reader's dossiq user values.
	 * @param bool                  $hasUser  Whether a reader is in session.
	 *
	 * @return array<string, mixed> The initial state provided.
	 */
	private function provided(string $app, bool $loggedIn, array $values, bool $hasUser=true): array {
		$provided     = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideInitialState')
			->willReturnCallback(
				static function (string $key, mixed $data) use (&$provided): void {
					$provided[$key] = $data;
				}
			);
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserKeys')->willReturn(array_keys($values));
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $userId, string $appName, string $key, mixed $default='') => $values[$key] ?? $default
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($hasUser === true ? $user : null);

		$response = $this->createMock(originalClassName: TemplateResponse::class);
		$response->method('getApp')->willReturn($app);
		$event = $this->createMock(originalClassName: BeforeTemplateRenderedEvent::class);
		$event->method('isLoggedIn')->willReturn($loggedIn);
		$event->method('getResponse')->willReturn($response);

		(new UserPreferencesInitialStateListener(initialState: $initialState, config: $config, userSession: $session))->handle(event: $event);
		return $provided;
	}//end provided()

	/**
	 * Only the stored preferences ride with dossiq's page, without their prefix.
	 *
	 * @return void
	 */
	public function testDossiqsPageCarriesThePreferences(): void {
		$provided = $this->provided(
			app: 'dossiq',
			loggedIn: true,
			values: ['pref_columns.Cases' => '["title"]', 'setup_dismissed_version' => '1', 'pref_empty' => '']
		);
		$this->assertSame(expected: ['user_preferences'], actual: array_keys($provided));
		$this->assertSame(expected: ['columns.Cases' => '["title"]'], actual: (array) $provided['user_preferences']);
	}//end testDossiqsPageCarriesThePreferences()

	/**
	 * No preferences set is an empty object, not an empty list.
	 *
	 * @return void
	 */
	public function testNoPreferencesIsAnEmptyObject(): void {
		$provided = $this->provided(app: 'dossiq', loggedIn: true, values: []);
		$this->assertSame(expected: '{}', actual: json_encode($provided['user_preferences']));
	}//end testNoPreferencesIsAnEmptyObject()

	/**
	 * Another app's page, a public page and a page without a reader get nothing.
	 *
	 * @return void
	 */
	public function testOtherPagesGetNothing(): void {
		$values = ['pref_x' => '1'];
		$this->assertSame(expected: [], actual: $this->provided(app: 'files', loggedIn: true, values: $values));
		$this->assertSame(expected: [], actual: $this->provided(app: 'dossiq', loggedIn: false, values: $values));
		$this->assertSame(expected: [], actual: $this->provided(app: 'dossiq', loggedIn: true, values: $values, hasUser: false));
	}//end testOtherPagesGetNothing()

	/**
	 * An unrelated event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->expects($this->never())->method('provideInitialState');
		$listener = new UserPreferencesInitialStateListener(
			initialState: $initialState,
			config: $this->createMock(originalClassName: IConfig::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
		);
		$listener->handle(event: new Event());
	}//end testAnotherEventIsIgnored()
}//end class
