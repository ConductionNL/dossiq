<?php

/**
 * A refused step answers its rule and sentence; with the bad-request variant any other failure is a 400.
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
 * @spec openspec/specs/accruing-amount/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\AnswersRefusedSteps;
use OCA\Dossiq\Exception\RefusedException;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversTrait(\OCA\Dossiq\Controller\Support\AnswersRefusedSteps::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class AnswersRefusedStepsTest extends TestCase {

	/**
	 * A controller exposing both wrappers.
	 *
	 * @return object
	 */
	private static function controller(): object {
		return new class () {
			use AnswersRefusedSteps;

			public function plain(callable $step): JSONResponse {
				return $this->refusable(step: $step);
			}

			public function orBadRequest(callable $step): JSONResponse {
				return $this->refusableOrBadRequest(step: $step);
			}
		};
	}

	/**
	 * A step that throws the refusal.
	 *
	 * @return callable
	 */
	private static function refused(): callable {
		return static function (): JSONResponse {
			throw new RefusedException(rule: 'amount-closed', sentence: 'This amount is closed.', status: RefusedException::STATUS_UNPROCESSABLE);
		};
	}

	/**
	 * A step that succeeds passes its own response through, in both wrappers.
	 *
	 * @return void
	 */
	public function testASucceedingStepIsPassedThrough(): void {
		$ok = new JSONResponse(['ok' => true], 201);
		$this->assertSame($ok, self::controller()->plain(static fn (): JSONResponse => $ok));
		$this->assertSame($ok, self::controller()->orBadRequest(static fn (): JSONResponse => $ok));
	}

	/**
	 * A refusal answers its rule, its sentence and its status, in both wrappers.
	 *
	 * @return void
	 */
	public function testARefusalAnswersItsRuleAndStatus(): void {
		foreach ([self::controller()->plain(self::refused()), self::controller()->orBadRequest(self::refused())] as $response) {
			$this->assertSame(422, $response->getStatus());
			$this->assertSame(['error' => 'amount-closed', 'message' => 'This amount is closed.'], $response->getData());
		}
	}

	/**
	 * Any other failure is a 400 with its message in the bad-request variant, and is not swallowed by the plain one.
	 *
	 * @return void
	 */
	public function testAnyOtherFailure(): void {
		$broken = static function (): JSONResponse {
			throw new RuntimeException('amount must be positive');
		};

		$response = self::controller()->orBadRequest($broken);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'amount must be positive'], $response->getData());

		$this->expectException(RuntimeException::class);
		self::controller()->plain($broken);
	}
}
