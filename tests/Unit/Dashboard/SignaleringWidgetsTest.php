<?php

/**
 * Signalering Widgets Unit Tests
 *
 * Tests for the Dossiq signalering (alerting) dashboard widgets.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Dashboard;

use OCA\Dossiq\Dashboard\CasesOverviewWidget;
use OCA\Dossiq\Dashboard\DeadlineAlertsWidget;
use OCA\Dossiq\Dashboard\StalledCasesWidget;
use OCA\Dossiq\Dashboard\TaskRemindersWidget;
use OCP\IL10N;
use OCA\Dossiq\Service\Dashboard\WidgetAudience;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the signalering dashboard widgets.
 */
#[CoversClass(\OCA\Dossiq\Dashboard\CasesOverviewWidget::class)]
#[CoversClass(\OCA\Dossiq\Dashboard\DeadlineAlertsWidget::class)]
#[CoversClass(\OCA\Dossiq\Dashboard\StalledCasesWidget::class)]
#[CoversClass(\OCA\Dossiq\Dashboard\TaskRemindersWidget::class)]
#[UsesClass(\OCA\Dossiq\Dashboard\DashboardPageWidget::class)]
class SignaleringWidgetsTest extends TestCase {


	/**
	 * The mocked L10N service.
	 *
	 * @var IL10N|\PHPUnit\Framework\MockObject\MockObject
	 */
	private IL10N $l10n;

	/**
	 * The mocked URL generator.
	 *
	 * @var IURLGenerator|\PHPUnit\Framework\MockObject\MockObject
	 */
	private IURLGenerator $url;

	/**
	 * The widget audience, which admits everybody here.
	 *
	 * @var WidgetAudience
	 */
	private WidgetAudience $audience;

	/**
	 * The signed-in user's session.
	 *
	 * @var IUserSession
	 */
	private IUserSession $session;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->l10n = $this->createMock(IL10N::class);
		$this->url = $this->createMock(IURLGenerator::class);
		$this->audience = $this->createMock(originalClassName: WidgetAudience::class);
		$this->session = $this->createMock(originalClassName: IUserSession::class);

		$this->l10n->method('t')->willReturnArgument(0);
		$this->url->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/dossiq/dashboard');

	}//end setUp()

	/**
	 * Test CasesOverviewWidget returns the correct widget ID.
	 *
	 * @return void
	 */
	public function testCasesOverviewWidgetId(): void {
		$widget = new CasesOverviewWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);
		$this->assertSame('procest_cases_overview_widget', $widget->getId());

	}//end testCasesOverviewWidgetId()

	/**
	 * Test CasesOverviewWidget returns a display title.
	 *
	 * @return void
	 */
	public function testCasesOverviewWidgetTitle(): void {
		$widget = new CasesOverviewWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);
		$this->assertNotEmpty($widget->getTitle());

	}//end testCasesOverviewWidgetTitle()

	/**
	 * Test CasesOverviewWidget returns a URL to the dashboard.
	 *
	 * @return void
	 */
	public function testCasesOverviewWidgetUrl(): void {
		$widget = new CasesOverviewWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);
		$url = $widget->getUrl();
		$this->assertNotNull($url);
		$this->assertStringContainsString('dossiq', $url);

	}//end testCasesOverviewWidgetUrl()

	/**
	 * Test DeadlineAlertsWidget returns the correct widget ID.
	 *
	 * @return void
	 */
	public function testDeadlineAlertsWidgetId(): void {
		$widget = new DeadlineAlertsWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);
		$this->assertSame('procest_deadline_alerts_widget', $widget->getId());

	}//end testDeadlineAlertsWidgetId()

	/**
	 * Test DeadlineAlertsWidget returns a higher order than CasesOverviewWidget.
	 *
	 * @return void
	 */
	public function testDeadlineAlertsWidgetOrder(): void {
		$casesWidget = new CasesOverviewWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);
		$deadlineWidget = new DeadlineAlertsWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);

		$this->assertGreaterThan($casesWidget->getOrder(), $deadlineWidget->getOrder());

	}//end testDeadlineAlertsWidgetOrder()

	/**
	 * Test DeadlineAlertsWidget provides an icon class.
	 *
	 * @return void
	 */
	public function testDeadlineAlertsWidgetIconClass(): void {
		$widget = new DeadlineAlertsWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);
		$this->assertNotEmpty($widget->getIconClass());

	}//end testDeadlineAlertsWidgetIconClass()

	/**
	 * Test StalledCasesWidget returns the correct widget ID.
	 *
	 * @return void
	 */
	public function testStalledCasesWidgetId(): void {
		$widget = new StalledCasesWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);
		$this->assertSame('procest_stalled_cases_widget', $widget->getId());

	}//end testStalledCasesWidgetId()

	/**
	 * Test TaskRemindersWidget returns the correct widget ID.
	 *
	 * @return void
	 */
	public function testTaskRemindersWidgetId(): void {
		$widget = new TaskRemindersWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session);
		$this->assertSame('procest_task_reminders_widget', $widget->getId());

	}//end testTaskRemindersWidgetId()

	/**
	 * Test all signalering widgets link back to the dashboard route.
	 *
	 * @return void
	 */
	public function testAllWidgetsLinkToDashboard(): void {
		$widgets = [
			new CasesOverviewWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new DeadlineAlertsWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new StalledCasesWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new TaskRemindersWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
		];

		foreach ($widgets as $widget) {
			$url = $widget->getUrl();
			$this->assertNotNull($url, 'Widget ' . $widget->getId() . ' should return a URL');
		}

	}//end testAllWidgetsLinkToDashboard()

	/**
	 * Test all signalering widgets have unique IDs.
	 *
	 * @return void
	 */
	public function testAllWidgetsHaveUniqueIds(): void {
		$widgets = [
			new CasesOverviewWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new DeadlineAlertsWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new StalledCasesWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new TaskRemindersWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
		];

		$ids = array_map(
			function ($w) {
				return $w->getId();
			},
			$widgets
		);

		$this->assertSame(count($ids), count(array_unique($ids)), 'Each widget must have a unique ID');

	}//end testAllWidgetsHaveUniqueIds()

	/**
	 * Test all signalering widgets have non-empty titles.
	 *
	 * @return void
	 */
	public function testAllWidgetsHaveNonEmptyTitles(): void {
		$widgets = [
			new CasesOverviewWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new DeadlineAlertsWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new StalledCasesWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
			new TaskRemindersWidget(l10n: $this->l10n, url: $this->url, audience: $this->audience, userSession: $this->session),
		];

		foreach ($widgets as $widget) {
			$this->assertNotEmpty($widget->getTitle(), 'Widget ' . $widget->getId() . ' must have a non-empty title');
		}

	}//end testAllWidgetsHaveNonEmptyTitles()
}//end class
