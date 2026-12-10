<?php

/**
 * WidgetAudience malformed-setting test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Dashboard;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Dashboard\WidgetAudience;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * A stored audience that is not a list.
 *
 * @covers \OCA\Dossiq\Service\Dashboard\WidgetAudience
 */
class WidgetAudienceCoverageTest extends TestCase {

	/**
	 * A stored audience that is not a list names no group, so everybody is admitted.
	 *
	 * @return void
	 */
	public function testANonListAudienceAdmitsEverybody(): void {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturn('{"deadline-alerts":"teamleiders"}');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->expects($this->never())->method('isInGroup');
		$audience = new WidgetAudience(settings: $settings, groups: $groups);

		$this->assertSame(expected: [], actual: $audience->groupsFor(widgetId: 'deadline-alerts'));
		$this->assertTrue(condition: $audience->admits(widgetId: 'deadline-alerts', userId: 'jan'));
	}//end testANonListAudienceAdmitsEverybody()
}//end class
