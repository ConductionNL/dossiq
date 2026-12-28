<?php

/**
 * ResidentNoticeTextsController: admin only, refusals as 400, an unconfigured register as 503.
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
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Controller\ResidentNoticeTextsController;
use OCA\Dossiq\Service\Notification\ResidentNoticeTexts;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * The controller's answers and posture.
 */
#[CoversClass(\OCA\Dossiq\Controller\ResidentNoticeTextsController::class)]
class ResidentNoticeTextsControllerTest extends TestCase {

	/**
	 * A controller over a request carrying these parameters.
	 *
	 * @param ResidentNoticeTexts  $texts  The service.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return ResidentNoticeTextsController
	 */
	private function controller(ResidentNoticeTexts $texts, array $params = []): ResidentNoticeTextsController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			callback: static fn (string $name, mixed $default = null): mixed => ($params[$name] ?? $default)
		);

		return new ResidentNoticeTextsController(request: $request, texts: $texts);
	}//end controller()

	/**
	 * Every action is an admin setting: no user without it reads or writes the texts.
	 *
	 * @return void
	 */
	public function testEveryActionIsAdminOnly(): void {
		foreach (['index', 'save', 'restore', 'preview'] as $method) {
			$attributes = (new ReflectionMethod(ResidentNoticeTextsController::class, $method))->getAttributes(AuthorizedAdminSetting::class);
			$this->assertNotEmpty(actual: $attributes, message: $method);
		}
	}//end testEveryActionIsAdminOnly()

	/**
	 * The list, a save with the request's subject and body, and a preview with the case number.
	 *
	 * @return void
	 */
	public function testPassesTheRequestThrough(): void {
		$texts = $this->createMock(originalClassName: ResidentNoticeTexts::class);
		$texts->method('list')->willReturn(value: [['key' => 'status-changed']]);
		$texts->expects($this->once())->method('save')->with('status-changed', 'S', 'B')
			->willReturn(value: ['key' => 'status-changed', 'subject' => 'S']);
		$texts->expects($this->once())->method('preview')->with('status-changed', 'S', 'B', '2026-0110')
			->willReturn(value: ['subject' => 'S', 'body' => 'B']);
		$controller = $this->controller(texts: $texts, params: ['subject' => 'S', 'body' => 'B', 'caseNumber' => '2026-0110']);

		$this->assertSame(expected: ['notices' => [['key' => 'status-changed']]], actual: $controller->index()->getData());
		$this->assertSame(expected: 'S', actual: $controller->save(key: 'status-changed')->getData()['subject']);
		$this->assertSame(expected: 200, actual: $controller->preview(key: 'status-changed')->getStatus());
	}//end testPassesTheRequestThrough()

	/**
	 * A refused text answers 400 with the reason; an unconfigured register 503.
	 *
	 * @return void
	 */
	public function testRefusalsAndAnUnconfiguredRegister(): void {
		$texts = $this->createMock(originalClassName: ResidentNoticeTexts::class);
		$texts->method('save')->willThrowException(exception: new InvalidArgumentException('This notice does not fill: {naam}'));
		$texts->method('restore')->willThrowException(exception: new RuntimeException('not configured'));
		$controller = $this->controller(texts: $texts);

		$refused = $controller->save(key: 'status-changed');
		$this->assertSame(expected: 400, actual: $refused->getStatus());
		$this->assertSame(expected: 'This notice does not fill: {naam}', actual: $refused->getData()['message']);
		$this->assertSame(expected: 503, actual: $controller->restore(key: 'status-changed')->getStatus());
	}//end testRefusalsAndAnUnconfiguredRegister()
}//end class
