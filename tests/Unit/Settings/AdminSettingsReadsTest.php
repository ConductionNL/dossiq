<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Controller\AiSettingsController;
use OCA\Dossiq\Controller\BackgroundServiceAccountController;
use OCA\Dossiq\Controller\CaseEmailMatchController;
use OCA\Dossiq\Controller\EmailSettingsController;
use OCA\Dossiq\Controller\SettingsController;
use OCA\Dossiq\Controller\StoreController;
use OCA\Dossiq\Controller\WidgetAudienceController;
use OCA\Dossiq\Settings\AdminSettingsReads;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The admin form answers the page's settings reads in its own request: an
 * action that answers 200 is passed on with its body, a refused or failing
 * one is left for the page to send.
 *
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Settings\AdminSettingsReads::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\FoldedApiRoute::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\RouteOrder::class)]
class AdminSettingsReadsTest extends TestCase {

	/**
	 * A controller whose action answers the given response, or throws it.
	 *
	 * @param JSONResponse|\Throwable|string $answer The response, an exception to throw, or a non-response.
	 *
	 * @return object
	 */
	private function controller(JSONResponse|\Throwable|string $answer): object {
		return new class($answer) {
			/**
			 * Constructor.
			 *
			 * @param JSONResponse|\Throwable|string $answer The answer.
			 */
			public function __construct(private JSONResponse|\Throwable|string $answer) {
			}

			/**
			 * Every action name the reads call.
			 *
			 * @param string       $name The action.
			 * @param array<mixed> $args The arguments.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $args): mixed {
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end controller()

	/**
	 * The reads over a container that builds these controllers.
	 *
	 * @param array<class-string, object> $controllers The controller per class.
	 *
	 * @return AdminSettingsReads
	 */
	private function reads(array $controllers): AdminSettingsReads {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($controllers): object {
				if (isset($controllers[$id]) === false) {
					throw new RuntimeException('not registered: '.$id);
				}

				return $controllers[$id];
			}
		);

		return new AdminSettingsReads(container: $container);
	}//end reads()

	/**
	 * Every read that answers 200 is passed on with its body, by the path the section names.
	 *
	 * @return void
	 */
	public function testEveryReadThatAnswersIsPassedOnByItsPath(): void {
		$answers = $this->reads(
			controllers: [
				SettingsController::class => $this->controller(answer: new JSONResponse(['config' => ['register' => 'dossiq'], 'isAdmin' => true])),
				BackgroundServiceAccountController::class => $this->controller(answer: new JSONResponse(['userId' => 'svc'])),
				WidgetAudienceController::class => $this->controller(answer: new JSONResponse(['audiences' => []])),
				EmailSettingsController::class => $this->controller(answer: new JSONResponse(['email_transport' => 'smtp'])),
				CaseEmailMatchController::class => $this->controller(answer: new JSONResponse(['email_case_matching_enabled' => 'no'])),
				AiSettingsController::class => $this->controller(answer: new JSONResponse(['settings' => ['enabled' => false]])),
				StoreController::class => $this->controller(answer: new JSONResponse(['sources' => []])),
			]
		)->answers();

		$this->assertSame(expected: array_keys(AdminSettingsReads::READS), actual: array_keys($answers));
		$this->assertSame(
			expected: ['config' => ['register' => 'dossiq'], 'isAdmin' => true],
			actual: $answers['/apps/dossiq/api/settings']
		);
		$this->assertSame(expected: ['settings' => ['enabled' => false]], actual: $answers['/apps/dossiq/api/ai/settings']);
	}//end testEveryReadThatAnswersIsPassedOnByItsPath()

	/**
	 * A read its action refuses (a delegated admin on an admin-only action) is left for the page to send.
	 *
	 * @return void
	 */
	public function testARefusedReadIsLeftOut(): void {
		$answers = $this->reads(
			controllers: [
				SettingsController::class => $this->controller(answer: new JSONResponse(['config' => []])),
				BackgroundServiceAccountController::class => $this->controller(answer: 
					new JSONResponse(['errorCode' => 'forbidden'], Http::STATUS_FORBIDDEN)
				),
			]
		)->answers();

		$this->assertSame(expected: ['/apps/dossiq/api/settings'], actual: array_keys($answers));
	}//end testARefusedReadIsLeftOut()

	/**
	 * An action that throws, a controller that cannot be built and an answer that is no JSON response are left out.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLeftOutAndTheOthersStillAnswer(): void {
		$answers = $this->reads(
			controllers: [
				SettingsController::class => $this->controller(answer: new RuntimeException('OpenRegister service is not available.')),
				WidgetAudienceController::class => $this->controller(answer: 'not a response'),
				StoreController::class => $this->controller(answer: new JSONResponse(['sources' => ['a']])),
			]
		)->answers();

		$this->assertSame(expected: ['/apps/dossiq/api/store/settings' => ['sources' => ['a']]], actual: $answers);
	}//end testAFailingReadIsLeftOutAndTheOthersStillAnswer()

	/**
	 * Every path is a GET route of this app, answered by the action it names.
	 *
	 * @return void
	 */
	public function testEveryPathIsTheGetRouteOfItsAction(): void {
		$routes = (new \OCA\Dossiq\Middleware\Support\ApiPathAliases())->expanded(routes: require __DIR__.'/../../../appinfo/routes.php');
		$gets   = [];
		foreach ($routes['routes'] as $route) {
			if (($route['verb'] ?? 'GET') === 'GET') {
				$gets['/apps/dossiq'.$route['url']] = $route['name'];
			}
		}

		foreach (AdminSettingsReads::READS as $path => [$controller, $action]) {
			$short = lcfirst(substr(strrchr($controller, '\\'), 1, -strlen('Controller')));
			$this->assertSame(expected: $short.'#'.$action, actual: $gets[$path] ?? null, message: $path);
		}
	}//end testEveryPathIsTheGetRouteOfItsAction()
}//end class
