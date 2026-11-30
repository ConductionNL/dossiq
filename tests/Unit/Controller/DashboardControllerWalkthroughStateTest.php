<?php

/**
 * The page carries the two walkthrough preferences the shell reads on every page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DashboardController;
use OCA\Dossiq\Controller\PreferencesController;
use OCA\Dossiq\Controller\Support\SurfaceLoadEvents;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests for the `walkthrough_preferences` initial state of DashboardController.
 */
class DashboardControllerWalkthroughStateTest extends TestCase {

	/**
	 * Render the page and evaluate its `walkthrough_preferences` lazy state.
	 *
	 * @param ContainerInterface|null $container The container the controller resolves the preferences through.
	 *
	 * @return mixed The value the page hands the SPA.
	 */
	private function renderedWalkthroughState(?ContainerInterface $container): mixed {
		$lazy = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			function (string $key, \Closure $fn) use (&$lazy): void {
				$lazy[$key] = $fn;
			}
		);

		$controller = new DashboardController(
			request: $this->createMock(originalClassName: IRequest::class),
			initialState: $initialState,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			surfaces: new SurfaceLoadEvents(eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class)),
			container: $container,
		);
		$controller->page();

		$this->assertArrayHasKey(key: 'walkthrough_preferences', array: $lazy);

		return $lazy['walkthrough_preferences']();
	}//end renderedWalkthroughState()

	/**
	 * A container answering with the given preferences controller.
	 *
	 * @param PreferencesController $preferences The controller.
	 *
	 * @return ContainerInterface The container.
	 */
	private function containerWith(PreferencesController $preferences): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(PreferencesController::class)->willReturn($preferences);

		return $container;
	}//end containerWith()

	/**
	 * The page carries both preferences, read under the manifest's completion key.
	 *
	 * @return void
	 */
	public function testThePageCarriesTheWalkthroughPreferences(): void {
		$asked = [];
		$preferences = $this->createMock(originalClassName: PreferencesController::class);
		$preferences->method('getPreference')->willReturnCallback(
			function (string $key) use (&$asked): JSONResponse {
				$asked[] = $key;
				$stored  = ['walkthrough_completed_version' => '1.4.0'];

				return new JSONResponse(data: ['value' => ($stored[$key] ?? null)]);
			}
		);

		$this->assertSame(expected: ['seen' => '1.4.0', 'progress' => null], actual: $this->renderedWalkthroughState(container: $this->containerWith(preferences: $preferences)));
		$this->assertSame(expected: ['walkthrough_completed_version', 'walkthrough_completed_version-progress'], actual: $asked);
	}//end testThePageCarriesTheWalkthroughPreferences()

	/**
	 * A failed read carries nothing, so the shell asks the endpoint as before.
	 *
	 * @return void
	 */
	public function testAFailedReadCarriesNothing(): void {
		$preferences = $this->createMock(originalClassName: PreferencesController::class);
		$preferences->method('getPreference')->willReturn(new JSONResponse(data: ['message' => 'Not logged in'], statusCode: Http::STATUS_UNAUTHORIZED));

		$this->assertNull(actual: $this->renderedWalkthroughState(container: $this->containerWith(preferences: $preferences)));
	}//end testAFailedReadCarriesNothing()

	/**
	 * No container, or one that cannot resolve the controller, carries nothing.
	 *
	 * @return void
	 */
	public function testAnUnresolvableControllerCarriesNothing(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not resolvable'));

		$this->assertNull(actual: $this->renderedWalkthroughState(container: $container));
		$this->assertNull(actual: $this->renderedWalkthroughState(container: null));
	}//end testAnUnresolvableControllerCarriesNothing()

	/**
	 * The key the page reads is the walkthrough's completion key in the manifest.
	 *
	 * @return void
	 */
	public function testTheKeyIsTheManifestsCompletionKey(): void {
		$manifest = json_decode((string) file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);

		$this->assertSame(expected: DashboardController::WALKTHROUGH_KEY, actual: $manifest['walkthrough']['completionConfigKey'] ?? null);
	}//end testTheKeyIsTheManifestsCompletionKey()
}//end class
