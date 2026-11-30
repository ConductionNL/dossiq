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
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The admin form answers the page's settings reads in its own request: an
 * action that answers 200 is passed on with its body, a refused or failing
 * one is left for the page to send.
 *
 * @covers \OCA\Dossiq\Settings\AdminSettingsReads
 *
 * @spec openspec/changes/admin-settings-tabs/tasks.md
 */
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
	 * @param array<class-string, object> $controllers            The controller per class.
	 * @param bool                        $openRegisterInstalled Whether OpenRegister is installed.
	 *
	 * @return AdminSettingsReads
	 */
	private function reads(array $controllers, bool $openRegisterInstalled=true): AdminSettingsReads {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($controllers): object {
				if (isset($controllers[$id]) === false) {
					throw new RuntimeException('not registered: '.$id);
				}

				return $controllers[$id];
			}
		);

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			static fn (string $app): bool => $app === 'openregister' && $openRegisterInstalled
		);

		return new AdminSettingsReads(container: $container, appManager: $appManager);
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
		$routes = require __DIR__.'/../../../appinfo/routes.php';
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
	/**
	 * A fake OpenRegister registers controller that records the schema reads it is asked.
	 *
	 * @param JSONResponse $registers The register list answer.
	 * @param JSONResponse $schemas   The schemas answer.
	 *
	 * @return object
	 */
	private function registersController(JSONResponse $registers, JSONResponse $schemas): object {
		return new class($registers, $schemas) {
			/**
			 * The register ids the schemas were read for.
			 *
			 * @var array<int, int|string>
			 */
			public array $schemaReads = [];

			/**
			 * Constructor.
			 *
			 * @param JSONResponse $registers The register list answer.
			 * @param JSONResponse $schemas   The schemas answer.
			 */
			public function __construct(private JSONResponse $registers, private JSONResponse $schemas) {
			}

			/**
			 * The register list.
			 *
			 * @return JSONResponse
			 */
			public function index(): JSONResponse {
				return $this->registers;
			}

			/**
			 * One register's schemas.
			 *
			 * @param int|string $id The register.
			 *
			 * @return JSONResponse
			 */
			public function schemas(int|string $id): JSONResponse {
				$this->schemaReads[] = $id;
				return $this->schemas;
			}
		};
	}//end registersController()

	/**
	 * The register list and the mapped register's schemas are answered by OpenRegister's own actions, under the paths the mapping requests.
	 *
	 * @return void
	 */
	public function testTheRegisterMappingReadsAreAnsweredForTheMappedRegister(): void {
		$registers = $this->registersController(
			registers: new JSONResponse(['results' => [['id' => 27, 'title' => 'dossiq']]]),
			schemas: new JSONResponse(['results' => [['id' => 172, 'title' => 'Zaak']], 'total' => 1])
		);
		$answers   = $this->reads(
			controllers: [
				SettingsController::class => $this->controller(answer: new JSONResponse(['config' => ['register' => '27']])),
				'OCA\\OpenRegister\\Controller\\RegistersController' => $registers,
			]
		)->answers();

		$this->assertSame(
			expected: ['results' => [['id' => 27, 'title' => 'dossiq']]],
			actual: $answers['/apps/openregister/api/registers']
		);
		$this->assertSame(
			expected: ['results' => [['id' => 172, 'title' => 'Zaak']], 'total' => 1],
			actual: $answers['/apps/openregister/api/registers/27/schemas']
		);
		$this->assertSame(expected: ['27'], actual: $registers->schemaReads);
	}//end testTheRegisterMappingReadsAreAnsweredForTheMappedRegister()

	/**
	 * Without a mapped register only the list is answered; the schemas are not read.
	 *
	 * @return void
	 */
	public function testWithoutAMappedRegisterOnlyTheListIsAnswered(): void {
		$registers = $this->registersController(
			registers: new JSONResponse(['results' => []]),
			schemas: new JSONResponse(['results' => []])
		);
		$answers   = $this->reads(
			controllers: [
				SettingsController::class => $this->controller(answer: new JSONResponse(['config' => ['register' => '']])),
				'OCA\\OpenRegister\\Controller\\RegistersController' => $registers,
			]
		)->answers();

		$this->assertSame(
			expected: ['/apps/dossiq/api/settings', '/apps/openregister/api/registers'],
			actual: array_keys($answers)
		);
		$this->assertSame(expected: [], actual: $registers->schemaReads);
	}//end testWithoutAMappedRegisterOnlyTheListIsAnswered()

	/**
	 * A register that does not exist (404) leaves its schemas for the page, which falls back to the expanded register.
	 *
	 * @return void
	 */
	public function testAMissingRegisterLeavesItsSchemasForThePage(): void {
		$answers = $this->reads(
			controllers: [
				SettingsController::class => $this->controller(answer: new JSONResponse(['config' => ['register' => 'gone']])),
				'OCA\\OpenRegister\\Controller\\RegistersController' => $this->registersController(
					registers: new JSONResponse(['results' => []]),
					schemas: new JSONResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND)
				),
			]
		)->answers();

		$this->assertArrayHasKey(key: '/apps/openregister/api/registers', array: $answers);
		$this->assertArrayNotHasKey(key: '/apps/openregister/api/registers/gone/schemas', array: $answers);
	}//end testAMissingRegisterLeavesItsSchemasForThePage()

	/**
	 * Without OpenRegister (its controller cannot be built) nothing of it is answered and dossiq's own reads still are.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterOnlyDossiqsReadsAreAnswered(): void {
		$answers = $this->reads(
			controllers: [
				SettingsController::class => $this->controller(answer: new JSONResponse(['config' => ['register' => '27']])),
			]
		)->answers();

		$this->assertSame(expected: ['/apps/dossiq/api/settings'], actual: array_keys($answers));
	}//end testWithoutOpenRegisterOnlyDossiqsReadsAreAnswered()

	/**
	 * With OpenRegister not installed its controller is not even asked.
	 *
	 * @return void
	 */
	public function testOpenRegisterNotInstalledIsNotAsked(): void {
		$registers = $this->registersController(
			registers: new JSONResponse(['results' => [['id' => 27]]]),
			schemas: new JSONResponse(['results' => []])
		);
		$answers   = $this->reads(
			controllers: [
				SettingsController::class => $this->controller(answer: new JSONResponse(['config' => ['register' => '27']])),
				'OCA\\OpenRegister\\Controller\\RegistersController' => $registers,
			],
			openRegisterInstalled: false
		)->answers();

		$this->assertSame(expected: ['/apps/dossiq/api/settings'], actual: array_keys($answers));
		$this->assertSame(expected: [], actual: $registers->schemaReads);
	}//end testOpenRegisterNotInstalledIsNotAsked()
}//end class
