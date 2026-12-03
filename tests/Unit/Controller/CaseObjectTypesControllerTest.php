<?php

/**
 * Dossiq Case Object Types Controller Test
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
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
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseObjectTypesController;
use OCA\Dossiq\Kernel\Contracts\LinkableObjectTypesInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;

/**
 * The Link object form's object types endpoint.
 */
final class CaseObjectTypesControllerTest extends TestCase {
	/**
	 * The options come back under `results`, with their total.
	 *
	 * @return void
	 */
	public function testAnswersTheOptionsUnderResults(): void {
		$rows  = [['value' => 'Tree', 'label' => 'Tree']];
		$types = $this->createMock(LinkableObjectTypesInterface::class);
		$types->method('list')->willReturn($rows);

		$response = (new CaseObjectTypesController($this->createMock(IRequest::class), $types, new NullLogger()))->index();

		$this->assertSame(['results' => $rows, 'total' => 1], $response->getData());
	}

	/**
	 * A failed read answers 503, so the form falls back to a text field.
	 *
	 * @return void
	 */
	public function testAFailedReadIsNotAnEmptyList(): void {
		$types = $this->createMock(LinkableObjectTypesInterface::class);
		$types->method('list')->willThrowException(new RuntimeException('no OpenRegister'));

		$response = (new CaseObjectTypesController($this->createMock(IRequest::class), $types, new NullLogger()))->index();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
	}

	/**
	 * A handler links objects, so a handler reads the types.
	 *
	 * @return void
	 */
	public function testIsOpenToEveryHandler(): void {
		$method = new ReflectionMethod(CaseObjectTypesController::class, 'index');

		$this->assertCount(1, $method->getAttributes(NoAdminRequired::class));
	}
}
