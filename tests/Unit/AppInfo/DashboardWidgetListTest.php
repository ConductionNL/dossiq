<?php

/**
 * The widget list the AppHost registrar passes on.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/dashboard/spec.md
 * @spec openspec/specs/signalering-widgets/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Dashboard\DashboardWidgetList;
use OCA\Dossiq\Dashboard\DeadlineAlertsWidget;
use OCA\Dossiq\Dashboard\MyOpenWorkWidget;
use OCA\Dossiq\Dashboard\StalledCasesWidget;
use OCA\Dossiq\Dashboard\TaskRemindersWidget;
use OCA\Dossiq\Service\Dashboard\WidgetAudience;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Dashboard\DashboardPageWidget::class)]
#[UsesClass(\OCA\Dossiq\Dashboard\DeadlineAlertsWidget::class)]
#[UsesClass(\OCA\Dossiq\Dashboard\StalledCasesWidget::class)]
#[UsesClass(\OCA\Dossiq\Dashboard\TaskRemindersWidget::class)]
#[CoversClass(\OCA\Dossiq\Dashboard\DashboardWidgetList::class)]
class DashboardWidgetListTest extends TestCase {
	public function testEveryListedWidgetClassExistsOnce(): void {
		$classes = (new DashboardWidgetList())->classes();

		self::assertContains(MyOpenWorkWidget::class, $classes);
		// One Mijn werk widget replaces My tasks and Overdue cases (board DqNextcloudDashboard).
		self::assertNotContains(needle: 'OCA\\Dossiq\\Dashboard\\MyTasksWidget', haystack: $classes);
		self::assertNotContains(needle: 'OCA\\Dossiq\\Dashboard\\OverdueCasesWidget', haystack: $classes);
		self::assertSame($classes, array_values(array_unique($classes)));
		foreach ($classes as $class) {
			self::assertTrue(class_exists($class), $class);
		}
	}

	/**
	 * The three signalering widgets are registered once each, in the order their getOrder() gives.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signalering-widgets/spec.md
	 */
	public function testTheSignaleringWidgetsAreListedInTheirOrder(): void {
		$signalering = [DeadlineAlertsWidget::class, TaskRemindersWidget::class, StalledCasesWidget::class];
		$listed = array_values(array_filter(
			(new DashboardWidgetList())->classes(),
			static fn (string $class): bool => in_array(needle: $class, haystack: $signalering, strict: true)
		));

		$orders = array_map(
			fn (string $class): int => (new $class(
				l10n: $this->createMock(originalClassName: IL10N::class),
				url: $this->createMock(originalClassName: IURLGenerator::class),
				audience: $this->createMock(originalClassName: WidgetAudience::class),
				userSession: $this->createMock(originalClassName: IUserSession::class)
			))->getOrder(),
			$listed
		);
		$sorted = $orders;
		sort($sorted);

		self::assertSame(expected: $signalering, actual: $listed);
		self::assertSame(expected: $sorted, actual: $orders);
	}
}
