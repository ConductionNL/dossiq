<?php

/**
 * Page Assets Script Test
 *
 * With Nextcloud's script dependency class present, the Dashboard widgets, the
 * Mail listener and the Files surface queue their script through the funnel, and
 * the funnel hands it to `\OCP\Util::addScript()` unchanged.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Controller\Support\SurfaceLoadEvents;
use OCA\Dossiq\Dashboard\DeadlineAlertsWidget;
use OCA\Dossiq\Dashboard\StartCaseWidget;
use OCA\Dossiq\Listener\MailCreateDialogListener;
use OCA\Dossiq\Service\Dashboard\WidgetAudience;
use OCA\Dossiq\Service\Support\PageAssets;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/../../../Support/RecordingOcUtil.php';

/**
 * Each test defines a stand-in for the server's `OC\AppScriptDependency`, which
 * the bootstrap does not load, so each runs in its own process and leaks
 * nothing into the tests that rely on its absence.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Support\PageAssets::class)]
#[CoversClass(\OCA\Dossiq\Dashboard\DashboardPageWidget::class)]
#[CoversClass(\OCA\Dossiq\Listener\MailCreateDialogListener::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\SurfaceLoadEvents::class)]
final class PageAssetsScriptTest extends TestCase {

	/**
	 * The funnel hands the app and file to Nextcloud, which queues the script by its path.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testTheFunnelQueuesTheScriptByItsPath(): void {
		$this->defineScriptDependency();

		(new PageAssets())->addScript(application: 'dossiq', file: 'dossiq-x-l10nOnDemand');

		$this->assertSame(expected: ['dossiq' => ['dossiq/js/dossiq-x-l10nOnDemand']], actual: $this->queuedScripts());
	}//end testTheFunnelQueuesTheScriptByItsPath()

	/**
	 * A Dashboard widget's load() queues only the registrar script and its stylesheet.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testAWidgetLoadsTheRegistrarScriptAndItsStylesheet(): void {
		$this->defineScriptDependency();
		\OC_Util::$styles = [];

		$widget = new StartCaseWidget(
			l10n: $this->createMock(originalClassName: IL10N::class),
			url: $this->createMock(originalClassName: IURLGenerator::class),
			audience: $this->createMock(originalClassName: WidgetAudience::class),
			userSession: $this->createMock(originalClassName: IUserSession::class)
		);
		$widget->load();

		$this->assertSame(expected: ['dossiq' => ['dossiq/js/dossiq-dashboardWidgets-l10nOnDemand']], actual: $this->queuedScripts());
		$this->assertSame(expected: [['dossiq', 'dashboardWidgets', false]], actual: \OC_Util::$styles);
	}//end testAWidgetLoadsTheRegistrarScriptAndItsStylesheet()

	/**
	 * A signalering widget's load() queues the same shared registrar, and no bundle of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signalering-widgets/spec.md
	 */
	#[RunInSeparateProcess]
	public function testASignaleringWidgetLoadsOnlyTheSharedRegistrar(): void {
		$this->defineScriptDependency();
		\OC_Util::$styles = [];

		$widget = new DeadlineAlertsWidget(
			l10n: $this->createMock(originalClassName: IL10N::class),
			url: $this->createMock(originalClassName: IURLGenerator::class),
			audience: $this->createMock(originalClassName: WidgetAudience::class),
			userSession: $this->createMock(originalClassName: IUserSession::class)
		);
		$widget->load();

		$this->assertSame(expected: ['dossiq' => ['dossiq/js/dossiq-dashboardWidgets-l10nOnDemand']], actual: $this->queuedScripts());
		$this->assertSame(expected: [['dossiq', 'dashboardWidgets', false]], actual: \OC_Util::$styles);
	}//end testASignaleringWidgetLoadsOnlyTheSharedRegistrar()

	/**
	 * Mail's page for a signed-in user gets the dialog script; any other page gets nothing.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testMailsPageGetsTheDialogScript(): void {
		$this->defineScriptDependency();
		$listener = new MailCreateDialogListener();

		$listener->handle(event: new BeforeTemplateRenderedEvent(loggedIn: true, response: new TemplateResponse(appName: 'dossiq', templateName: 'main')));
		$this->assertSame(expected: [], actual: $this->queuedScripts());

		$listener->handle(event: new BeforeTemplateRenderedEvent(loggedIn: true, response: new TemplateResponse(appName: 'mail', templateName: 'main')));
		$this->assertSame(expected: ['dossiq' => ['dossiq/js/dossiq-mail-create-dialog-l10nOnDemand']], actual: $this->queuedScripts());
	}//end testMailsPageGetsTheDialogScript()

	/**
	 * The Files surface adds the Files app's own init script, with that app's catalogue.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testTheFilesSurfaceAddsTheFilesInitScript(): void {
		$this->defineScriptDependency();
		\OC::$server = new class {
			/**
			 * @param string $name Service name.
			 *
			 * @return object A language factory that answers Dutch.
			 */
			public function get(string $name): object {
				return new class {
					/**
					 * @param string $app App id.
					 *
					 * @return string
					 */
					public function findLanguage(string $app): string {
						return 'nl';
					}
				};
			}
		};

		(new SurfaceLoadEvents(eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class)))->forFiles();

		$this->assertSame(expected: ['files' => ['files/l10n/nl', 'files/js/init']], actual: $this->queuedScripts());
	}//end testTheFilesSurfaceAddsTheFilesInitScript()

	/**
	 * A stand-in for the server's script dependency record.
	 *
	 * @return void
	 */
	private function defineScriptDependency(): void {
		if (class_exists(class: 'OC\\AppScriptDependency', autoload: false) === false) {
			eval(<<<'PHP'
				namespace OC;
				final class AppScriptDependency {
					public function __construct(private string $id, private array $deps = []) {
					}
					public function addDep(string $dep): void {
						$this->deps[] = $dep;
					}
				}
				PHP);
		}
	}//end defineScriptDependency()

	/**
	 * The scripts Nextcloud has queued for the page.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function queuedScripts(): array {
		return (new ReflectionProperty(class: Util::class, property: 'scripts'))->getValue();
	}//end queuedScripts()
}//end class
