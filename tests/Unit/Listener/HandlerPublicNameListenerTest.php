<?php

/**
 * Tests for HandlerPublicNameListener.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-handler-public-name/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\HandlerPublicNameListener;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The handler's name reaches the resident only where the team opts in.
 */
class HandlerPublicNameListenerTest extends TestCase {

	/**
	 * The listener under test, with one user, sanne, called Sanne Verhoeven.
	 *
	 * @return HandlerPublicNameListener The listener.
	 */
	private function listener(): HandlerPublicNameListener {
		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn(' Sanne Verhoeven ');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			static fn (string $uid): ?IUser => ($uid === 'sanne') ? $user : null
		);

		return new HandlerPublicNameListener(
			settingsService: $this->createMock(SettingsServiceInterface::class),
			users: $users,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end listener()

	/**
	 * A team that opts in names its handler.
	 *
	 * @return void
	 */
	public function testATeamThatOptsInNamesItsHandler(): void {
		self::assertSame(
			'Sanne Verhoeven',
			$this->listener()->publicName(case: ['assignee' => 'sanne', 'assignedGroupPublishesHandlerName' => true])
		);
	}//end testATeamThatOptsInNamesItsHandler()

	/**
	 * By default the handler stays internal.
	 *
	 * @return void
	 */
	public function testTheDefaultKeepsTheHandlerInternal(): void {
		$listener = $this->listener();
		self::assertSame('', $listener->publicName(case: ['assignee' => 'sanne']));
		self::assertSame('', $listener->publicName(case: ['assignee' => 'sanne', 'assignedGroupPublishesHandlerName' => false]));
	}//end testTheDefaultKeepsTheHandlerInternal()

	/**
	 * No handler, or one Nextcloud does not know, gives no name.
	 *
	 * @return void
	 */
	public function testNoHandlerGivesNoName(): void {
		$listener = $this->listener();
		self::assertSame('', $listener->publicName(case: ['assignedGroupPublishesHandlerName' => true]));
		self::assertSame('', $listener->publicName(case: ['assignee' => '', 'assignedGroupPublishesHandlerName' => true]));
		self::assertSame('', $listener->publicName(case: ['assignee' => 'gone', 'assignedGroupPublishesHandlerName' => true]));
	}//end testNoHandlerGivesNoName()
}//end class
