<?php

/**
 * SettingsController write-path unit tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\SettingsController;
use OCA\Dossiq\Controller\Support\AdminCaller;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The canonical AppHost route table routes BOTH `PUT /api/settings`
 * (`settings#update`) and `POST /api/settings` (`settings#create`) into this
 * controller, and because this app ships the class itself no generic is
 * aliased in to cover either.
 *
 * These tests assert the ITEM — that the write actually reaches
 * `SettingsService::updateSettings()` with the request's own parameters, and
 * that the returned payload carries the service's result. A test that only
 * checked for a 200, or only that the response was a JSONResponse, would pass
 * against a controller that silently wrote nothing.
 */
#[CoversClass(\OCA\Dossiq\Controller\SettingsController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\AdminCaller::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\SettingValueRules::class)]
class SettingsControllerWriteTest extends TestCase {

	/**
	 * The mocked request.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * The mocked settings service.
	 *
	 * @var SettingsService|MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * Build the controller under test with the collaborators mocked.
	 *
	 * @return SettingsController The controller under test.
	 */
	private function controller(): SettingsController {
		return new SettingsController(
			request: $this->request,
			container: $this->createMock(originalClassName: ContainerInterface::class),
			appManager: $this->createMock(originalClassName: IAppManager::class),
			settingsService: $this->settingsService,
			adminCaller: new AdminCaller(
				userSession: $this->createMock(originalClassName: IUserSession::class),
				groupManager: $this->createMock(originalClassName: IGroupManager::class)
			),
			l10n: $this->createMock(originalClassName: IL10N::class)
		);
	}//end controller()

	/**
	 * Set up the mocks shared by every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->settingsService = $this->createMock(originalClassName: SettingsService::class);
	}//end setUp()

	/**
	 * PUT /api/settings must persist the request parameters and return them.
	 *
	 * @return void
	 */
	public function testUpdatePersistsTheRequestParametersAndReturnsTheStoredConfig(): void {
		$submitted = ['lhsMatrix' => '{"a":1}'];
		$stored = ['lhsMatrix' => '{"a":1}', 'other' => 'untouched'];

		$this->request->method('getParams')->willReturn($submitted);

		// The ITEM: the write reaches the service, with the submitted params.
		$this->settingsService->expects($this->once())
			->method('updateSettings')
			->with($submitted)
			->willReturn($stored);

		$response = $this->controller()->update();

		$this->assertSame(
			expected: Http::STATUS_OK,
			actual: $response->getStatus(),
			message: 'A write that landed answers 200 (REQ-QG-CRN-2).'
		);
		$this->assertSame(
			expected: ['success' => true, 'config' => $stored],
			actual: $response->getData(),
			message: 'update() must return the config the service actually stored, not the submission'
		);
	}//end testUpdatePersistsTheRequestParametersAndReturnsTheStoredConfig()

	/**
	 * POST /api/settings is a legacy alias and must write identically.
	 *
	 * Three dossiq views still POST to this route, so the alias staying a
	 * real write — not an empty success — is load-bearing.
	 *
	 * @return void
	 */
	public function testCreateDelegatesToUpdateAndStillWrites(): void {
		$submitted = ['kccEnabled' => true];
		$stored = ['kccEnabled' => true];

		$this->request->method('getParams')->willReturn($submitted);

		$this->settingsService->expects($this->once())
			->method('updateSettings')
			->with($submitted)
			->willReturn($stored);

		$response = $this->controller()->create();

		$this->assertSame(
			expected: Http::STATUS_OK,
			actual: $response->getStatus(),
			message: 'The legacy alias answers the same status as the method it delegates to.'
		);
		$this->assertSame(
			expected: ['success' => true, 'config' => $stored],
			actual: $response->getData(),
			message: 'create() must produce the same written result as update()'
		);
	}//end testCreateDelegatesToUpdateAndStillWrites()

	/**
	 * The write must not be skipped when the submission is empty.
	 *
	 * An early return on an empty payload would look identical to a
	 * successful no-op write from the caller's side.
	 *
	 * @return void
	 */
	public function testEmptySubmissionStillReachesTheService(): void {
		$this->request->method('getParams')->willReturn([]);

		$this->settingsService->expects($this->once())
			->method('updateSettings')
			->with([])
			->willReturn(['unchanged' => true]);

		$response = $this->controller()->update();

		$this->assertSame(
			expected: Http::STATUS_OK,
			actual: $response->getStatus()
		);
		$this->assertSame(
			expected: ['success' => true, 'config' => ['unchanged' => true]],
			actual: $response->getData()
		);
	}//end testEmptySubmissionStillReachesTheService()

	/**
	 * The refusal branch of this write is the attribute, and it is asserted.
	 *
	 * `update()` and `create()` carry no in-method authorisation check: the
	 * refusal is `#[AuthorizedAdminSetting]`, enforced by the framework before
	 * the body runs. A suite that asserts the pass status and nothing else
	 * would stay green if the attribute were dropped and the settings write
	 * became open to any signed-in user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testTheSettingsWriteRefusesEveryoneButAnAdmin(): void {
		foreach (['update', 'create'] as $endpoint) {
			$attributes = (new \ReflectionMethod(SettingsController::class, $endpoint))->getAttributes();
			$names = array_map(static fn (\ReflectionAttribute $a): string => $a->getName(), $attributes);

			$this->assertContains(
				needle: AuthorizedAdminSetting::class,
				haystack: $names,
				message: sprintf(
					'%s() writes app config, so its refusal is #[AuthorizedAdminSetting]. '
					. 'Without it the framework lets any signed-in user through.',
					$endpoint
				)
			);
		}//end foreach
	}//end testTheSettingsWriteRefusesEveryoneButAnAdmin()

	/**
	 * A save the service refuses answers its status and the translated sentence, and is no success.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-both-reports-are-opt-in-per-organisation-off-by-default-req-wrr-001
	 */
	public function testARefusedThroughputSwitchAnswers422WithTheSentence(): void {
		$this->request->method('getParams')->willReturn(['reviewerThroughputReport' => 'true']);
		$this->settingsService->method('updateSettings')->willThrowException(
			new \OCA\Dossiq\Exception\RefusedException(
				rule: 'woo-throughput-needs-reader-group',
				sentence: 'Name an existing reader group before switching the throughput report on.',
				status: 422
			)
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL: ' . $text);

		$controller = new SettingsController(
			request: $this->request,
			container: $this->createMock(originalClassName: ContainerInterface::class),
			appManager: $this->createMock(originalClassName: IAppManager::class),
			settingsService: $this->settingsService,
			adminCaller: new AdminCaller(
				userSession: $this->createMock(originalClassName: IUserSession::class),
				groupManager: $this->createMock(originalClassName: IGroupManager::class)
			),
			l10n: $l10n
		);
		$response = $controller->update();

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'success' => false,
				'error' => 'woo-throughput-needs-reader-group',
				'message' => 'NL: Name an existing reader group before switching the throughput report on.',
			],
			actual: $response->getData()
		);
	}//end testARefusedThroughputSwitchAnswers422WithTheSentence()

	/**
	 * A time zone dossiq cannot use is refused with a 400 that names it, and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-configuration/spec.md
	 */
	public function testAnUnknownTimeZoneAnswers400NamingIt(): void {
		$this->request->method('getParams')->willReturn(['timezone' => 'Mars/Olympus']);
		$this->settingsService->method('updateSettings')->willReturnCallback(
			static function (array $data): array {
				(new \OCA\Dossiq\Service\Settings\SettingValueRules())->assertValid(data: $data);
				return [];
			}
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		$controller = new SettingsController(
			request: $this->request,
			container: $this->createMock(originalClassName: ContainerInterface::class),
			appManager: $this->createMock(originalClassName: IAppManager::class),
			settingsService: $this->settingsService,
			adminCaller: new AdminCaller(
				userSession: $this->createMock(originalClassName: IUserSession::class),
				groupManager: $this->createMock(originalClassName: IGroupManager::class)
			),
			l10n: $l10n
		);
		$response = $controller->update();

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertSame(expected: 'unknown-timezone', actual: $response->getData()['error']);
		$this->assertSame(expected: '"Mars/Olympus" is not a time zone dossiq can use.', actual: $response->getData()['message']);
	}//end testAnUnknownTimeZoneAnswers400NamingIt()
}//end class
