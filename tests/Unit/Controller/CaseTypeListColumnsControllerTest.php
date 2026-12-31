<?php

/**
 * CaseTypeListColumnsController Unit Tests.
 *
 * Pins the "In the list" switch: an unknown field is refused when shown,
 * hiding is always allowed, and an unreadable case type is a 404.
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

use OCA\Dossiq\Controller\CaseTypeListColumnsController;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\CaseType\CaseTypeListColumns;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CaseTypeListColumnsController.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseTypeListColumnsController::class)]
class CaseTypeListColumnsControllerTest extends TestCase {

	/**
	 * Writes the list columns.
	 *
	 * @var CaseTypeListColumns&MockObject
	 */
	private CaseTypeListColumns $columns;

	/**
	 * Answers the case type's blueprint.
	 *
	 * @var CaseTypeResolverInterface&MockObject
	 */
	private CaseTypeResolverInterface $caseTypes;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->columns   = $this->createMock(CaseTypeListColumns::class);
		$this->caseTypes = $this->createMock(CaseTypeResolverInterface::class);
	}//end setUp()

	/**
	 * A controller whose request answers the given `shown` param.
	 *
	 * @param mixed $shown The body's `shown` value.
	 *
	 * @return CaseTypeListColumnsController
	 */
	private function controller(mixed $shown): CaseTypeListColumnsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key): mixed => ($key === 'shown' ? $shown : null)
		);

		return new CaseTypeListColumnsController('dossiq', $request, $this->columns, $this->caseTypes);
	}//end controller()

	/**
	 * A blueprint with one own field, a malformed field, and two existing columns.
	 *
	 * @return array<string, mixed>
	 */
	private static function blueprint(): array {
		return [
			'caseType'            => [
				'id'      => 'ct-1',
				'x-index' => ['columns' => [['key' => 'kenmerk'], 'locatie', ['label' => 'no key'], 7]],
			],
			'propertyDefinitions' => [['name' => 'bedrag'], ['name' => 12], 'not-a-field'],
		];
	}//end blueprint()

	/**
	 * Showing a field, a shared column or an existing column is written and answered.
	 *
	 * @return void
	 */
	public function testShowingAKnownNameWritesIt(): void {
		$this->caseTypes->method('blueprintFor')->with('ct-1')->willReturn(self::blueprint());
		$this->columns->expects($this->exactly(4))->method('setShown')
			->willReturnCallback(
				static fn (string $caseTypeId, string $name, bool $shown): array => ['id' => $caseTypeId, 'shown' => [$name => $shown]]
			);

		foreach (['bedrag', 'status', 'kenmerk', 'locatie'] as $name) {
			$response = $this->controller(shown: true)->update('ct-1', $name);
			$this->assertSame(Http::STATUS_OK, $response->getStatus());
			$this->assertSame(['id' => 'ct-1', 'shown' => [$name => true]], $response->getData());
		}
	}//end testShowingAKnownNameWritesIt()

	/**
	 * Showing a name nothing on the case type answers to is a 422 and writes nothing.
	 *
	 * @return void
	 */
	public function testShowingAnUnknownNameIsRefused(): void {
		$this->caseTypes->method('blueprintFor')->willReturn(self::blueprint());
		$this->columns->expects($this->never())->method('setShown');

		foreach (['spook', '12', 'no key', 'not-a-field'] as $name) {
			$response = $this->controller(shown: true)->update('ct-1', $name);
			$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
			$this->assertSame(['error' => $name . ' is not a field of this case type'], $response->getData());
		}
	}//end testShowingAnUnknownNameIsRefused()

	/**
	 * Hiding skips the field check; anything but boolean true hides.
	 *
	 * @return void
	 */
	public function testHidingIsAlwaysAllowed(): void {
		$this->caseTypes->expects($this->never())->method('blueprintFor');
		$this->columns->expects($this->exactly(2))->method('setShown')
			->with('ct-1', 'spook', false)
			->willReturn(['id' => 'ct-1']);

		$this->assertSame(Http::STATUS_OK, $this->controller(shown: false)->update('ct-1', 'spook')->getStatus());
		$this->assertSame(Http::STATUS_OK, $this->controller(shown: 'true')->update('ct-1', 'spook')->getStatus());
	}//end testHidingIsAlwaysAllowed()

	/**
	 * An unreadable case type passes the check and answers the write's own 404.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeIsA404(): void {
		$this->caseTypes->method('blueprintFor')->willReturnOnConsecutiveCalls([], ['caseType' => 'not-an-array']);
		$this->columns->expects($this->exactly(2))->method('setShown')->with('ct-x', 'spook', true)->willReturn(null);

		foreach ([1, 2] as $_) {
			$response = $this->controller(shown: true)->update('ct-x', 'spook');
			$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
			$this->assertSame(['error' => 'The case type could not be read or saved'], $response->getData());
		}
	}//end testAnUnreadableCaseTypeIsA404()
}//end class
