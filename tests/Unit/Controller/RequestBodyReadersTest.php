<?php

/**
 * Tests the request body readers the callback and notice controllers share with php://input.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payout/spec.md#REQ-PAY-003
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AccrualNoticeController;
use OCA\Dossiq\Controller\PayoutCallbackController;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The raw body is read from php://input; a notice body that is a JSON object is its fields.
 */
#[CoversClass(\OCA\Dossiq\Controller\AccrualNoticeController::class)]
#[CoversClass(\OCA\Dossiq\Controller\PayoutCallbackController::class)]
class RequestBodyReadersTest extends TestCase {

	/**
	 * Call a controller's protected body reader with php://input answering the given body.
	 *
	 * @param class-string $class  The controller.
	 * @param string       $method The reader.
	 * @param string       $body   What php://input holds.
	 *
	 * @return mixed What the reader answered.
	 */
	private function read(string $class, string $method, string $body): mixed {
		$controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$reader = (new ReflectionClass($class))->getMethod($method);
		$asked = [];
		try {
			FunctionShadow::override(
				'file_get_contents',
				static function (string $path, mixed ...$rest) use ($body, &$asked): string|false {
					$asked[] = $path;
					return $body;
				}
			);
			$answer = $reader->invoke($controller);
		} finally {
			FunctionShadow::reset();
		}

		self::assertSame(['php://input'], $asked, 'the body is read from php://input, once.');

		return $answer;
	}//end read()

	/**
	 * A payout callback's raw body is passed on byte for byte, for its signature check.
	 *
	 * @return void
	 */
	public function testThePayoutCallbackBodyIsTheRawInput(): void {
		self::assertSame('{"id":"tr_1","status":"paid"} ', $this->read(PayoutCallbackController::class, 'rawBody', '{"id":"tr_1","status":"paid"} '));
	}//end testThePayoutCallbackBodyIsTheRawInput()

	/**
	 * A notice body that is a JSON object is its fields; anything else is no fields.
	 *
	 * @return void
	 */
	public function testANoticeBodyIsItsJsonObject(): void {
		self::assertSame(['caseId' => 'c-1', 'amount' => 25], $this->read(AccrualNoticeController::class, 'jsonBody', '{"caseId":"c-1","amount":25}'));
		self::assertSame([], $this->read(AccrualNoticeController::class, 'jsonBody', '"just a string"'));
	}//end testANoticeBodyIsItsJsonObject()
}//end class
