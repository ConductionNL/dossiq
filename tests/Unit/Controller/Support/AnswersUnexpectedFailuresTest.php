<?php

/**
 * An unexpected failure is logged and answered with a generic 500 that leaks nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\AnswersUnexpectedFailures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Controller\Support\AnswersUnexpectedFailures::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\AnswersOpenRegisterRefusals::class)]
class AnswersUnexpectedFailuresTest extends TestCase {

	/**
	 * A failure that is no OpenRegister refusal is logged with its context and answered 500 without its message.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsLoggedAndAnsweredGenerically(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Generating the decision failed',
			['exception' => 'database password is hunter2']
		);

		$controller = new class () {
			use AnswersUnexpectedFailures;

			public function answer(RuntimeException $failure, LoggerInterface $logger): \OCP\AppFramework\Http\JSONResponse {
				return $this->unexpectedFailure(context: 'Generating the decision', failure: $failure, logger: $logger);
			}
		};

		$response = $controller->answer(new RuntimeException('database password is hunter2'), $logger);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Could not complete the request'], $response->getData());
	}
}
