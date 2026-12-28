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
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A stored audience that is not a list.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Dashboard\WidgetAudience::class)]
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

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A shipped declaration that cannot be read, or holds no widget map, ships no audience.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrMalformedShippedDeclarationShipsNoAudience(): void {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturn('');
		$audience = new WidgetAudience(settings: $settings, groups: $this->createMock(originalClassName: IGroupManager::class));
		$this->assertNotSame(expected: [], actual: $audience->all(), message: 'the real declaration ships audiences');

		foreach (['unreadable' => false, 'no widget map' => '{"widgets":"deadline-alerts"}'] as $case => $raw) {
			FunctionShadow::override('file_get_contents', static fn (): string|false => $raw);

			$this->assertSame(expected: [], actual: $audience->all(), message: $case);
		}
	}//end testAnUnreadableOrMalformedShippedDeclarationShipsNoAudience()
}//end class
