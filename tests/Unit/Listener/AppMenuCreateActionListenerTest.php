<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\AppMenuCreateActionListener;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Dossiq declares New case as an app-menu action that opens its New case dialog.
 *
 * @covers \OCA\Dossiq\Listener\AppMenuCreateActionListener
 */
class AppMenuCreateActionListenerTest extends TestCase {

	/** @var INavigationManager&MockObject */
	private $navigation;

	/** @var IUserSession&MockObject */
	private $session;

	/** @var IAppManager&MockObject */
	private $apps;

	/**
	 * The listener with a URL generator that writes plain paths and an IL10N that marks translations.
	 *
	 * @return AppMenuCreateActionListener
	 */
	private function listener(): AppMenuCreateActionListener {
		$this->navigation = $this->createMock(originalClassName: INavigationManager::class);
		$this->session    = $this->createMock(originalClassName: IUserSession::class);
		$this->apps       = $this->createMock(originalClassName: IAppManager::class);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route): string => '/index.php/apps/'.str_replace(search: '.dashboard.page', replace: '/', subject: $route)
		);
		$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $file): string => "/apps/$app/img/$file");

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:'.$text);

		return new AppMenuCreateActionListener(
			navigationManager: $this->navigation,
			urlGenerator: $urls,
			userSession: $this->session,
			appManager: $this->apps,
			l10n: $l10n
		);
	}//end listener()

	/**
	 * The action is type action, translated, and link to the page that opens the create dialog.
	 *
	 * @return void
	 */
	public function testTheActionOpensTheNewCaseDialog(): void {
		$entries = $this->listener()->entries();

		$this->assertSame(expected: ['dossiq-new-case'], actual: array_column($entries, 'id'));
		$this->assertSame(expected: ['NL:New case'], actual: array_column($entries, 'name'));
		$this->assertSame(expected: ['/index.php/apps/dossiq/cases?action=create'], actual: array_column($entries, 'href'));
		foreach ($entries as $entry) {
			$this->assertSame(expected: 'action', actual: $entry['type']);
			$this->assertSame(expected: 'dossiq', actual: $entry['app']);
			$this->assertSame(expected: '/apps/dossiq/img/app.svg', actual: $entry['icon']);
		}
	}//end testTheActionOpensTheNewCaseDialog()

	/**
	 * A signed-in user who may use dossiq gets the action added.
	 *
	 * @return void
	 */
	public function testASignedInUserGetsTheAction(): void {
		$listener = $this->listener();
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->apps->method('isEnabledForUser')->with('dossiq')->willReturn(true);

		$added = [];
		$this->navigation->expects($this->once())->method('add')->willReturnCallback(
			static function ($entry) use (&$added): void {
				$added[] = $entry['id'];
			}
		);

		$listener->handle(new LoadAdditionalEntriesEvent());
		$this->assertSame(expected: ['dossiq-new-case'], actual: $added);
	}//end testASignedInUserGetsTheAction()

	/**
	 * No user, a user without dossiq, or another event: nothing is added.
	 *
	 * @return void
	 */
	public function testNothingWithoutAUserWhoMayUseDossiq(): void {
		$listener = $this->listener();
		$this->navigation->expects($this->never())->method('add');

		$this->session->method('getUser')->willReturnOnConsecutiveCalls(null, $this->createMock(originalClassName: IUser::class));
		$this->apps->method('isEnabledForUser')->willReturn(false);

		$listener->handle(new LoadAdditionalEntriesEvent());
		$listener->handle(new LoadAdditionalEntriesEvent());
		$listener->handle(new Event());
	}//end testNothingWithoutAUserWhoMayUseDossiq()

	/**
	 * The registered event name is Nextcloud's load event.
	 *
	 * @return void
	 */
	public function testTheEventNameIsNextcloudsLoadEvent(): void {
		$this->assertSame(expected: LoadAdditionalEntriesEvent::class, actual: AppMenuCreateActionListener::EVENT);
	}//end testTheEventNameIsNextcloudsLoadEvent()
}//end class
