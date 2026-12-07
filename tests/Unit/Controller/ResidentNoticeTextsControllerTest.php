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
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Controller\ResidentNoticeTextsController;
use OCA\Dossiq\Service\Notification\ResidentNoticeTexts;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * The controller's answers and posture.
 *
 * @covers \OCA\Dossiq\Controller\ResidentNoticeTextsController
 */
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
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default = null): mixed => ($params[$name] ?? $default));

		return new ResidentNoticeTextsController(request: $request, texts: $texts);
	}//end controller()

	/**
	 * Every action is an admin setting: no user without it reads or writes the texts.
	 *
	 * @return void
	 */
	public function testEveryActionIsAdminOnly(): void {
		foreach (['index', 'save', 'restore', 'preview'] as $method) {
			$this->assertNotEmpty((new ReflectionMethod(ResidentNoticeTextsController::class, $method))->getAttributes(AuthorizedAdminSetting::class), $method);
		}
	}//end testEveryActionIsAdminOnly()

	/**
	 * The list, a save with the request's subject and body, and a preview with the case number.
	 *
	 * @return void
	 */
	public function testPassesTheRequestThrough(): void {
		$texts = $this->createMock(ResidentNoticeTexts::class);
		$texts->method('list')->willReturn([['key' => 'status-changed']]);
		$texts->expects($this->once())->method('save')->with('status-changed', 'S', 'B')->willReturn(['key' => 'status-changed', 'subject' => 'S']);
		$texts->expects($this->once())->method('preview')->with('status-changed', 'S', 'B', '2026-0110')->willReturn(['subject' => 'S', 'body' => 'B']);
		$controller = $this->controller(texts: $texts, params: ['subject' => 'S', 'body' => 'B', 'caseNumber' => '2026-0110']);

		$this->assertSame(['notices' => [['key' => 'status-changed']]], $controller->index()->getData());
		$this->assertSame('S', $controller->save(key: 'status-changed')->getData()['subject']);
		$this->assertSame(200, $controller->preview(key: 'status-changed')->getStatus());
	}//end testPassesTheRequestThrough()

	/**
	 * A refused text answers 400 with the reason; an unconfigured register 503.
	 *
	 * @return void
	 */
	public function testRefusalsAndAnUnconfiguredRegister(): void {
		$texts = $this->createMock(ResidentNoticeTexts::class);
		$texts->method('save')->willThrowException(new InvalidArgumentException('This notice does not fill: {naam}'));
		$texts->method('restore')->willThrowException(new RuntimeException('not configured'));
		$controller = $this->controller(texts: $texts);

		$refused = $controller->save(key: 'status-changed');
		$this->assertSame(400, $refused->getStatus());
		$this->assertSame('This notice does not fill: {naam}', $refused->getData()['message']);
		$this->assertSame(503, $controller->restore(key: 'status-changed')->getStatus());
	}//end testRefusalsAndAnUnconfiguredRegister()
}//end class
