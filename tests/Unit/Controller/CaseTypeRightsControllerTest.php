<?php

/**
 * CaseTypeRightsController Unit Tests.
 *
 * Pins the rights rows returned for a case type and the 404 for an unknown one.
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

use OCA\Dossiq\Controller\CaseTypeRightsController;
use OCA\Dossiq\Service\CaseType\CaseTypeRightsByRole;
use OCP\AppFramework\Http;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CaseTypeRightsController.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseTypeRightsController::class)]
class CaseTypeRightsControllerTest extends TestCase {

	/**
	 * A readable-objects double that lets the caller read every case type.
	 *
	 * @param bool $hasCaller Whether somebody is signed in.
	 * @param bool $readable  Whether the case type is readable by them.
	 *
	 * @return ReadableObjectsInterface
	 */
	private function readable(bool $hasCaller = true, bool $readable = true): ReadableObjectsInterface {
		$mock = $this->createMock(ReadableObjectsInterface::class);
		$mock->method('hasCaller')->willReturn($hasCaller);
		$mock->method('findsAsCaller')->willReturn($readable);
		return $mock;
	}//end readable()

	/**
	 * A caller who is not signed in, or may not read the case type, gets no rows.
	 *
	 * @return void
	 */
	public function testRefusesACallerWhoMayNotReadTheCaseType(): void {
		$rights = $this->createMock(CaseTypeRightsByRole::class);
		$rights->expects($this->never())->method('rowsFor');

		$anonymous = (new CaseTypeRightsController($this->createMock(IRequest::class), $rights, $this->readable(hasCaller: false)))->index('ct-1');
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $anonymous->getStatus());

		$hidden = (new CaseTypeRightsController($this->createMock(IRequest::class), $rights, $this->readable(readable: false)))->index('ct-1');
		$this->assertSame(Http::STATUS_NOT_FOUND, $hidden->getStatus());
	}//end testRefusesACallerWhoMayNotReadTheCaseType()

	/**
	 * The rows of a known case type are wrapped in a rows member.
	 *
	 * @return void
	 */
	public function testWrapsTheRowsOfTheCaseType(): void {
		$rights = $this->createMock(CaseTypeRightsByRole::class);
		$rights->expects($this->once())->method('rowsFor')->with('ct-1')->willReturn([['role' => 'behandelaar', 'rights' => ['read']]]);

		$response = (new CaseTypeRightsController($this->createMock(IRequest::class), $rights, $this->readable()))->index('ct-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['rows' => [['role' => 'behandelaar', 'rights' => ['read']]]], $response->getData());
	}//end testWrapsTheRowsOfTheCaseType()

	/**
	 * An unknown case type is a 404; a known type without rows is an empty list.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseTypeIs404ButNoRowsIsEmpty(): void {
		$rights = $this->createMock(CaseTypeRightsByRole::class);
		$rights->method('rowsFor')->willReturnCallback(static fn (string $id): ?array => ($id === 'empty' ? [] : null));
		$controller = new CaseTypeRightsController($this->createMock(IRequest::class), $rights, $this->readable());

		$missing = $controller->index('nope');
		$this->assertSame(Http::STATUS_NOT_FOUND, $missing->getStatus());
		$this->assertSame(['error' => 'Case type not found'], $missing->getData());

		$this->assertSame(['rows' => []], $controller->index('empty')->getData());
	}//end testAnUnknownCaseTypeIs404ButNoRowsIsEmpty()
}//end class
