<?php

/**
 * The page carries the reader's preferences (carried-user-preferences).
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
 * @spec openspec/changes/carried-user-preferences/specs/user-preferences/spec.md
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
	 * A listener over these stored user values of dossiq.
	 *
	 * @param array<string, string> $stored       IConfig key => value for the user.
	 * @param bool                  $loggedIn     Whether a user is in the session.
	 * @param IInitialState|null    $initialState The initial state to provide into, or a mock.
	 *
	 * @return UserPreferencesInitialStateListener
	 */
	private function listener(array $stored, bool $loggedIn=true, ?IInitialState $initialState=null): UserPreferencesInitialStateListener {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserKeys')->willReturn(array_keys($stored));
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $userId, string $appName, string $key, mixed $default=''): string => $stored[$key] ?? (string) $default
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$sessionUser = null;
		if ($loggedIn === true) {
			$sessionUser = $user;
		}

		$session->method('getUser')->willReturn($sessionUser);

		return new UserPreferencesInitialStateListener(
			initialState: $initialState ?? $this->createMock(originalClassName: IInitialState::class),
			config: $config,
			userSession: $session,
		);
	}//end listener()

	/**
	 * Stored preferences are carried under the key the library looks them up by.
	 *
	 * @return void
	 */
	public function testCarriesStoredPreferencesByLookupKey(): void {
		$listener = $this->listener(
			stored: [
				'pref_columns.Cases'           => '{"columns":["title"]}',
				'pref_cn_saved_view_menu'      => '[{"id":"v1"}]',
				'pref_cn_page_view:MyWorkHome' => 'cards',
				'pref_never_set'               => '',
				'walkthrough_seen'             => '1',
			]
		);
		$this->assertSame(
			expected: '{"values":{"columnscases":"{\\"columns\\":[\\"title\\"]}","cnsavedviewmenu":"[{\\"id\\":\\"v1\\"}]","cnpageviewmyworkhome":"cards"}}',
			actual: json_encode(value: $listener->carried())
		);
	}//end testCarriesStoredPreferencesByLookupKey()

	/**
	 * A reader without preferences gets an empty map, `{}` in JSON: every read answers "never set".
	 *
	 * @return void
	 */
	public function testNoPreferencesCarriesAnEmptyMap(): void {
		$this->assertSame(expected: '{"values":{}}', actual: json_encode(value: $this->listener(stored: [])->carried()));
	}//end testNoPreferencesCarriesAnEmptyMap()

	/**
	 * Two keys that reduce to one lookup key cannot both be carried: nothing is.
	 *
	 * @return void
	 */
	public function testCollidingKeysCarryNothing(): void {
		$listener = $this->listener(stored: ['pref_case.view' => 'a', 'pref_caseview' => 'b']);
		$this->assertNull(actual: $listener->carried());
	}//end testCollidingKeysCarryNothing()

	/**
	 * Too many bytes of values: nothing is carried, so the page stays small.
	 *
	 * @return void
	 */
	public function testTooLargeCarriesNothing(): void {
		$stored = [];
		for ($i = 0; $i < 10; $i++) {
			$stored['pref_layout'.$i] = str_repeat(string: 'x', times: 8000);
		}

		$this->assertNull(actual: $this->listener(stored: $stored)->carried());
	}//end testTooLargeCarriesNothing()

	/**
	 * Without a user nothing is carried.
	 *
	 * @return void
	 */
	public function testNoUserCarriesNothing(): void {
		$this->assertNull(actual: $this->listener(stored: ['pref_a' => 'b'], loggedIn: false)->carried());
	}//end testNoUserCarriesNothing()

	/**
	 * The lookup key matches nextcloud-vue's storedPreferenceKey.
	 *
	 * @return void
	 */
	public function testLookupKey(): void {
		$this->assertSame(expected: 'cnmanualordercases', actual: UserPreferencesInitialStateListener::lookupKey(key: 'cn_manual_order_Cases'));
		$layout = UserPreferencesInitialStateListener::lookupKey(key: 'dashboard-layout.MyWorkHome');
		$this->assertSame(expected: 'dashboard-layoutmyworkhome', actual: $layout);
		$long = UserPreferencesInitialStateListener::lookupKey(key: str_repeat(string: 'a', times: 80));
		$this->assertSame(expected: 64, actual: strlen($long));
	}//end testLookupKey()

	/**
	 * Provided lazily on dossiq's own logged-in page only.
	 *
	 * @return void
	 */
	public function testProvidedOnDossiqsPageOnly(): void {
		foreach ([['dossiq', true, 1], ['files', true, 0], ['dossiq', false, 0]] as [$app, $loggedIn, $times]) {
			$initialState = $this->createMock(originalClassName: IInitialState::class);
			$initialState->expects($this->exactly(count: $times))
				->method('provideLazyInitialState')
				->with(UserPreferencesInitialStateListener::STATE_KEY, $this->isInstanceOf(className: \Closure::class));
			$response = $this->createMock(originalClassName: TemplateResponse::class);
			$response->method('getApp')->willReturn($app);
			$event = $this->createMock(originalClassName: BeforeTemplateRenderedEvent::class);
			$event->method('isLoggedIn')->willReturn($loggedIn);
			$event->method('getResponse')->willReturn($response);
			$this->listener(stored: [], initialState: $initialState)->handle(event: $event);
		}
	}//end testProvidedOnDossiqsPageOnly()

	/**
	 * An unrelated event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->expects($this->never())->method('provideLazyInitialState');
		$this->listener(stored: [], initialState: $initialState)->handle(event: new Event());
	}//end testAnotherEventIsIgnored()
}//end class
