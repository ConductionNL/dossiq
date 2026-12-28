<?php

/**
 * DashboardPageWidget audience tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Dashboard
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
 *
 * @spec openspec/specs/dashboard-widget-visibility/spec.md#requirement-req-dwv-002-a-user-outside-the-audience-never-sees-the-widget
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Dashboard;

use OCA\Dossiq\Dashboard\StartCaseWidget;
use OCA\Dossiq\Service\Dashboard\WidgetAudience;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A page widget is offered only to a user its audience admits.
 */
#[CoversClass(\OCA\Dossiq\Dashboard\DashboardPageWidget::class)]
#[CoversClass(\OCA\Dossiq\Dashboard\StartCaseWidget::class)]
class DashboardPageWidgetCoverageTest extends TestCase {

	/**
	 * The audience is asked about this widget for the signed-in user, and decides.
	 *
	 * @return void
	 */
	public function testTheAudienceDecidesForTheSignedInUser(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anouk');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$audience = $this->createMock(originalClassName: WidgetAudience::class);
		$audience->expects($this->exactly(count: 2))
			->method('admits')
			->willReturnCallback(
				static fn (string $widgetId, ?string $userId): bool => $widgetId === 'procest_start_case_widget' && $userId === 'anouk'
			);

		$widget = new StartCaseWidget(
			l10n: $this->createMock(originalClassName: IL10N::class),
			url: $this->createMock(originalClassName: IURLGenerator::class),
			audience: $audience,
			userSession: $session
		);

		$this->assertTrue(condition: $widget->isEnabled());
		$this->assertFalse(condition: $widget->isEnabled());
	}//end testTheAudienceDecidesForTheSignedInUser()
}//end class
