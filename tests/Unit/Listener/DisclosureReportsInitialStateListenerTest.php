<?php

/**
 * Unit tests for the Woo reports initial state listener.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar;
use OCA\Dossiq\Listener\DisclosureReportsInitialStateListener;
use OCA\Dossiq\Disclosure\DisclosureReportSwitches;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Dossiq's page gets `woo_reports`, offering the throughput only to a reader while it is on.
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-both-reports-are-opt-in-per-organisation-off-by-default-req-wrr-001
 */
#[CoversClass(\OCA\Dossiq\Listener\DisclosureReportsInitialStateListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar::class)]
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosureReportSwitches::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\OwnPageRender::class)]
class DisclosureReportsInitialStateListenerTest extends TestCase {

	/**
	 * Handle a real event and answer the provided state.
	 *
	 * @param array<string, string> $stored The stored app config.
	 * @param string|null $uid The signed-in user.
	 * @param Event|null $event The event, or dossiq's logged-in page.
	 *
	 * @return mixed The provided state, or 'not provided'.
	 */
	private function provided(array $stored, ?string $uid, ?Event $event = null): mixed {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(static fn (string $gid): bool => $gid === 'woo-leiding');
		$groups->method('isInGroup')->willReturnCallback(static fn (string $u, string $g): bool => $u === 'lead' && $g === 'woo-leiding');
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$state = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $value) use (&$state): void {
				$state[$key] = $value;
			}
		);

		$listener = new DisclosureReportsInitialStateListener(
			initialState: $initialState,
			switches: new DisclosureReportSwitches(appConfig: $appConfig, groupManager: $groups, userSession: $session),
		);
		$listener->handle($event ?? new BeforeTemplateRenderedEvent(true, new TemplateResponse('dossiq', 'index')));

		return $state['woo_reports'] ?? 'not provided';
	}//end provided()

	/**
	 * Off, a non-member or signed out: nothing offered. On and a member: offered.
	 *
	 * @return void
	 */
	public function testOnlyAReaderIsOfferedTheThroughputWhileItIsOn(): void {
		$on = [DisclosureReportSwitches::THROUGHPUT => 'true', DisclosureReportSwitches::READERS => 'woo-leiding'];

		$this->assertSame(['throughput' => false, 'parties' => false], $this->provided(stored: [], uid: 'lead'));
		$this->assertSame(['throughput' => false, 'parties' => false], $this->provided(stored: $on, uid: 'reviewer-a'));
		$this->assertSame(['throughput' => false, 'parties' => false], $this->provided(stored: $on, uid: null));
		$this->assertSame(['throughput' => true, 'parties' => false], $this->provided(stored: $on, uid: 'lead'));
	}//end testOnlyAReaderIsOfferedTheThroughputWhileItIsOn()

	/**
	 * The parties report is offered to a signed-in user while it is on, and to nobody signed out.
	 *
	 * @return void
	 */
	public function testThePartiesReportIsOfferedWhileItIsOn(): void {
		$on = [DisclosureReportSwitches::PARTIES => 'true'];

		$this->assertSame(['throughput' => false, 'parties' => true], $this->provided(stored: $on, uid: 'reviewer-a'));
		$this->assertSame(['throughput' => false, 'parties' => false], $this->provided(stored: $on, uid: null));
		$this->assertSame(
			expected: ['throughput' => false, 'parties' => false],
			actual: $this->provided(stored: [DisclosureReportSwitches::PARTIES => 'false'], uid: 'reviewer-a')
		);
	}//end testThePartiesReportIsOfferedWhileItIsOn()

	/**
	 * Another app's page, a logged-out page or another event gets nothing.
	 *
	 * @return void
	 */
	public function testOnlyDossiqsOwnLoggedInPageIsTouched(): void {
		$on = [DisclosureReportSwitches::THROUGHPUT => 'true', DisclosureReportSwitches::READERS => 'woo-leiding'];

		$this->assertSame('not provided', $this->provided(stored: $on, uid: 'lead', event: new BeforeTemplateRenderedEvent(true, new TemplateResponse('files', 'index'))));
		$this->assertSame('not provided', $this->provided(stored: $on, uid: 'lead', event: new BeforeTemplateRenderedEvent(false, new TemplateResponse('dossiq', 'index'))));
		$this->assertSame('not provided', $this->provided(stored: $on, uid: 'lead', event: new Event()));
	}//end testOnlyDossiqsOwnLoggedInPageIsTouched()

	/**
	 * The registrar binds the listener to the template event.
	 *
	 * @return void
	 */
	public function testTheRegistrarBindsTheListener(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerEventListener')
			->with(BeforeTemplateRenderedEvent::class, DisclosureReportsInitialStateListener::class);

		(new DisclosureListenerRegistrar())->register(context: $context);
	}//end testTheRegistrarBindsTheListener()
}//end class
