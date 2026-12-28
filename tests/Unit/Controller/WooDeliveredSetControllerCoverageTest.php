<?php

/**
 * WooDeliveredSetController unavailable-store tests.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\WooDeliveredSetController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureDeliveredSetVerifierInterface;
use OCA\Dossiq\Kernel\Contracts\FileSetItemFilesInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Controller\WooDeliveredSetController::class)]
class WooDeliveredSetControllerCoverageTest extends TestCase {

	/**
	 * The verifier.
	 *
	 * @var DisclosureDeliveredSetVerifierInterface&MockObject
	 */
	private DisclosureDeliveredSetVerifierInterface&MockObject $verifier;

	/**
	 * The set's files.
	 *
	 * @var FileSetItemFilesInterface&MockObject
	 */
	private FileSetItemFilesInterface&MockObject $files;

	/**
	 * The controller under test, with a reader allowed to read case c-1 and its set s-1.
	 *
	 * @var WooDeliveredSetController
	 */
	private WooDeliveredSetController $controller;

	/**
	 * Builds the controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->verifier = $this->createMock(originalClassName: DisclosureDeliveredSetVerifierInterface::class);
		$this->verifier->method('find')->with('s-1')->willReturn(['id' => 's-1', 'case' => 'c-1']);
		$this->files = $this->createMock(originalClassName: FileSetItemFilesInterface::class);
		$guard       = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn(true);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->controller = new WooDeliveredSetController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			verifier: $this->verifier,
			guard: $guard,
			userSession: $session,
			files: $this->files,
		);
	}//end setUp()

	/**
	 * The verifier's answer is the response.
	 *
	 * @return void
	 */
	public function testVerifyAnswersTheReport(): void {
		$this->verifier->expects($this->once())->method('verify')->with(['id' => 's-1', 'case' => 'c-1'])->willReturn(['verified' => true]);

		$response = $this->controller->verify(id: 'c-1', setId: 's-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['verified' => true], actual: $response->getData());
	}//end testVerifyAnswersTheReport()

	/**
	 * A verifier that cannot read the store answers 503, never verified.
	 *
	 * @return void
	 */
	public function testVerifyUnavailable(): void {
		$this->verifier->method('verify')->willThrowException(new RuntimeException('store down'));

		$response = $this->controller->verify(id: 'c-1', setId: 's-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'unavailable'], actual: $response->getData());
	}//end testVerifyUnavailable()

	/**
	 * An item that cannot be described answers 503.
	 *
	 * @return void
	 */
	public function testItemUnavailable(): void {
		$this->files->expects($this->once())->method('describe')->with(['id' => 's-1', 'case' => 'c-1'], 2)
			->willThrowException(new RuntimeException('store down'));

		$response = $this->controller->item(id: 'c-1', setId: 's-1', index: 2);

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
	}//end testItemUnavailable()

	/**
	 * A file that cannot be read answers 503.
	 *
	 * @return void
	 */
	public function testFileUnavailable(): void {
		$this->files->expects($this->once())->method('read')->with(['id' => 's-1', 'case' => 'c-1'], 1, 'redacted')
			->willThrowException(new RuntimeException('store down'));

		$response = $this->controller->file(id: 'c-1', setId: 's-1', index: 1, side: 'redacted');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'unavailable'], actual: $response->getData());
	}//end testFileUnavailable()
}//end class
