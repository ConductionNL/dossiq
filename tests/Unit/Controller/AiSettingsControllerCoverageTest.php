<?php

/**
 * AiSettingsController update and health tests.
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

use OCA\Dossiq\Controller\AiSettingsController;
use OCA\Dossiq\Kernel\Contracts\AiServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Controller\AiSettingsController::class)]
class AiSettingsControllerCoverageTest extends TestCase {

	/**
	 * The request parameters are saved and the saved settings answered.
	 *
	 * @return void
	 */
	public function testUpdateSavesTheRequestParams(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn(['ai_enabled' => 'true']);
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->expects($this->once())->method('updateSettings')->with(['ai_enabled' => 'true'])
			->willReturn(['ai_enabled' => 'true', 'saved' => true]);

		$response = (new AiSettingsController(
			appName: 'dossiq',
			request: $request,
			aiService: $this->createMock(originalClassName: AiServiceInterface::class),
			settingsService: $settings,
		))->updateSettings();

		$this->assertSame(expected: ['ai_enabled' => 'true', 'saved' => true], actual: $response->getData());
	}//end testUpdateSavesTheRequestParams()

	/**
	 * The health check answers the AI service's report.
	 *
	 * @return void
	 */
	public function testHealthCheckAnswersTheReport(): void {
		$ai = $this->createMock(originalClassName: AiServiceInterface::class);
		$ai->expects($this->once())->method('testHealth')->willReturn(['healthy' => false, 'error' => 'timeout']);

		$response = (new AiSettingsController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			aiService: $ai,
			settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
		))->healthCheck();

		$this->assertSame(expected: ['healthy' => false, 'error' => 'timeout'], actual: $response->getData());
	}//end testHealthCheckAnswersTheReport()
}//end class
