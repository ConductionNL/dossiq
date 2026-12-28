<?php

/**
 * The Handling and Reusable steps endpoints of the case type page.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseTypePhaseCardsController;
use OCA\Dossiq\Kernel\Contracts\CaseTypePhaseCardsInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CaseTypePhaseCardsController.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseTypePhaseCardsController::class)]
class CaseTypePhaseCardsControllerTest extends TestCase {

	/**
	 * The controller over a card service that knows only `ct-1`, for a caller
	 * who may read only `ct-1`, or for nobody signed in.
	 *
	 * @param CaseTypePhaseCardsInterface $cards    The card service.
	 * @param bool                        $signedIn Whether a caller is signed in.
	 *
	 * @return CaseTypePhaseCardsController
	 */
	private function controller(CaseTypePhaseCardsInterface $cards, bool $signedIn = true): CaseTypePhaseCardsController {
		$readable = $this->createMock(originalClassName: ReadableObjectsInterface::class);
		$readable->method('hasCaller')->willReturn($signedIn);
		$readable->method('findsAsCaller')->willReturnCallback(
			static fn (string $schema, string $id): bool => ($schema === 'caseType' && $id === 'ct-1')
		);

		return new CaseTypePhaseCardsController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			cards: $cards,
			readable: $readable,
		);
	}//end controller()

	/**
	 * Both cards answer what the service reads for a readable case type.
	 *
	 * @return void
	 */
	public function testAReadableCaseTypeIsAnswered(): void {
		$block = ['defaultGroup' => 'toezicht', 'teams' => [], 'defaultHandler' => '', 'automaticMessages' => [], 'intakeScreen' => ''];
		$steps = ['items' => [['id' => 'step-1', 'name' => 'Toets', 'summary' => 'Reusable', 'usage' => '1 case type', 'usedByCount' => 1]], 'total' => 1];
		$cards = $this->createMock(originalClassName: CaseTypePhaseCardsInterface::class);
		$cards->expects($this->once())->method('handlingFor')->with('ct-1')->willReturn($block);
		$cards->expects($this->once())->method('reusableStepsFor')->with('ct-1')->willReturn($steps);
		$controller = $this->controller(cards: $cards);

		$handling = $controller->handling(id: 'ct-1');
		self::assertSame(expected: Http::STATUS_OK, actual: $handling->getStatus());
		self::assertSame(expected: $block, actual: $handling->getData());

		$reusable = $controller->reusableSteps(id: 'ct-1');
		self::assertSame(expected: Http::STATUS_OK, actual: $reusable->getStatus());
		self::assertSame(expected: $steps, actual: $reusable->getData());
	}//end testAReadableCaseTypeIsAnswered()

	/**
	 * An unreadable case type is 404 and nobody signed in is 401, and neither reads the cards.
	 *
	 * @return void
	 */
	public function testTheReadGuardRefusesBeforeReading(): void {
		$cards = $this->createMock(originalClassName: CaseTypePhaseCardsInterface::class);
		$cards->expects($this->never())->method('handlingFor');
		$cards->expects($this->never())->method('reusableStepsFor');

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller(cards: $cards)->handling(id: 'ct-2')->getStatus());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller(cards: $cards)->reusableSteps(id: 'ct-2')->getStatus());
		self::assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $this->controller(cards: $cards, signedIn: false)->handling(id: 'ct-1')->getStatus()
		);
	}//end testTheReadGuardRefusesBeforeReading()

	/**
	 * A case type the service cannot find is 404; steps it cannot read are 503.
	 *
	 * @return void
	 */
	public function testNothingReadIsMissingOrUnavailable(): void {
		$cards = $this->createMock(originalClassName: CaseTypePhaseCardsInterface::class);
		$cards->method('handlingFor')->willReturn(null);
		$cards->method('reusableStepsFor')->willReturn(null);
		$controller = $this->controller(cards: $cards);

		$missing = $controller->handling(id: 'ct-1');
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $missing->getStatus());
		self::assertSame(expected: ['error' => 'Case type not found'], actual: $missing->getData());
		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $controller->reusableSteps(id: 'ct-1')->getStatus());

		$cards->method('boundFormsFor')->willReturn(null);
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $controller->boundForms(id: 'ct-1')->getStatus());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $controller->boundForms(id: 'ct-2')->getStatus());
	}//end testNothingReadIsMissingOrUnavailable()
}//end class
