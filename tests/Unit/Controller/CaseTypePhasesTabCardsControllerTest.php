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
 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseTypeHandlingController;
use OCA\Dossiq\Controller\CaseTypeReusableStepsController;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReusableStepsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCA\Dossiq\Service\CaseType\CaseTypeHandling;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CaseTypeHandlingController and CaseTypeReusableStepsController.
 *
 * @covers \OCA\Dossiq\Controller\CaseTypeHandlingController
 * @covers \OCA\Dossiq\Controller\CaseTypeReusableStepsController
 *
 * @uses \OCA\Dossiq\Service\CaseType\CaseTypeHandling
 */
class CaseTypePhasesTabCardsControllerTest extends TestCase {

	/**
	 * The read guard: a signed-in caller who may read only `ct-1`, or nobody signed in.
	 *
	 * @param bool $signedIn Whether a caller is signed in.
	 *
	 * @return ReadableObjectsInterface
	 */
	private function readable(bool $signedIn = true): ReadableObjectsInterface {
		$readable = $this->createMock(ReadableObjectsInterface::class);
		$readable->method('hasCaller')->willReturn($signedIn);
		$readable->method('findsAsCaller')->willReturnCallback(
			static fn (string $schema, string $id): bool => ($schema === 'caseType' && $id === 'ct-1')
		);

		return $readable;
	}//end readable()

	/**
	 * The handling controller over the real reader and a resolver holding `ct-1`.
	 *
	 * @param array<string, mixed> $caseType The effective case type the resolver answers.
	 * @param bool                 $signedIn Whether a caller is signed in.
	 *
	 * @return CaseTypeHandlingController
	 */
	private function handling(array $caseType, bool $signedIn = true): CaseTypeHandlingController {
		$resolver = $this->createMock(CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->willReturn($caseType);

		return new CaseTypeHandlingController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			resolver: $resolver,
			handling: new CaseTypeHandling(),
			readable: $this->readable(signedIn: $signedIn),
		);
	}//end handling()

	/**
	 * The declared block is answered, and a type that still keeps the legacy
	 * handler answers that handler rather than an empty row.
	 *
	 * @return void
	 */
	public function testTheHandlingBlockIsAnsweredWithItsFallbacks(): void {
		$response = $this->handling(
			caseType: [
				'id'              => 'ct-1',
				'defaultAssignee' => 'pieter',
				'handling'        => ['defaultGroup' => 'toezicht', 'automaticMessages' => ['ontvangstbevestiging', 'extension']],
			]
		)->index(id: 'ct-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$data = $response->getData();
		self::assertSame(expected: 'toezicht', actual: $data['defaultGroup']);
		self::assertSame(expected: 'pieter', actual: $data['defaultHandler']);
		self::assertSame(expected: ['ontvangstbevestiging', 'extension'], actual: $data['automaticMessages']);
		self::assertSame(expected: '', actual: $data['intakeScreen']);
	}//end testTheHandlingBlockIsAnsweredWithItsFallbacks()

	/**
	 * An unreadable case type is 404, nobody signed in is 401, and a readable
	 * id the resolver cannot find is 404 too.
	 *
	 * @return void
	 */
	public function testTheHandlingIsRefusedLikeAMissingCaseType(): void {
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->handling(caseType: ['id' => 'ct-2'])->index(id: 'ct-2')->getStatus());
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->handling(caseType: ['id' => 'ct-1'], signedIn: false)->index(id: 'ct-1')->getStatus());

		$missing = $this->handling(caseType: [])->index(id: 'ct-1');
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $missing->getStatus());
		self::assertSame(expected: ['error' => 'Case type not found'], actual: $missing->getData());
	}//end testTheHandlingIsRefusedLikeAMissingCaseType()

	/**
	 * The steps are answered as the service writes them, an unreadable type
	 * is 404 without reading its steps, and an unreachable register is 503.
	 *
	 * @return void
	 */
	public function testTheReusableStepsAreGuardedAndAnswered(): void {
		$answer = ['items' => [['id' => 'step-1', 'name' => 'Toets', 'summary' => 'Reusable', 'usage' => '1 case type', 'usedByCount' => 1]], 'total' => 1];
		$steps  = $this->createMock(CaseTypeReusableStepsInterface::class);
		$steps->expects($this->once())->method('stepsFor')->with('ct-1')->willReturn($answer);
		$controller = new CaseTypeReusableStepsController(appName: 'dossiq', request: $this->createMock(IRequest::class), steps: $steps, readable: $this->readable());

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $controller->index(id: 'ct-2')->getStatus());
		$response = $controller->index(id: 'ct-1');
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: $answer, actual: $response->getData());

		$unreachable = $this->createMock(CaseTypeReusableStepsInterface::class);
		$unreachable->method('stepsFor')->willReturn(null);
		$down = new CaseTypeReusableStepsController(appName: 'dossiq', request: $this->createMock(IRequest::class), steps: $unreachable, readable: $this->readable());
		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $down->index(id: 'ct-1')->getStatus());
	}//end testTheReusableStepsAreGuardedAndAnswered()
}//end class
