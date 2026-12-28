<?php

/**
 * CompanyLookupController tests.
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
 *
 * @spec openspec/specs/kvk-register/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CompanyLookupController;
use OCA\Dossiq\Kernel\Contracts\CompanyNumberLookupInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A chamber-of-commerce lookup answers its results with a total, or 503 when it fails.
 */
#[CoversClass(\OCA\Dossiq\Controller\CompanyLookupController::class)]
class CompanyLookupControllerCoverageTest extends TestCase {

	/**
	 * A controller over a lookup, asked for one KvK number.
	 *
	 * @param CompanyNumberLookupInterface $lookup The lookup.
	 *
	 * @return CompanyLookupController The controller.
	 */
	private function controller(CompanyNumberLookupInterface $lookup): CompanyLookupController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->with('term', '')->willReturn('12345678');

		return new CompanyLookupController(appName: 'dossiq', request: $request, lookup: $lookup);
	}//end controller()

	/**
	 * The lookup's answer comes back with the number of results.
	 *
	 * @return void
	 */
	public function testTheAnswerCarriesItsTotal(): void {
		$lookup = $this->createMock(originalClassName: CompanyNumberLookupInterface::class);
		$lookup->expects($this->once())->method('find')->with('12345678')
			->willReturn(['results' => [['kvkNumber' => '12345678', 'name' => 'Bakkerij Jansen']]]);

		$response = $this->controller(lookup: $lookup)->lookup();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(
			expected: ['results' => [['kvkNumber' => '12345678', 'name' => 'Bakkerij Jansen']], 'total' => 1],
			actual: $response->getData()
		);
	}//end testTheAnswerCarriesItsTotal()

	/**
	 * A lookup that fails answers 503 without its message.
	 *
	 * @return void
	 */
	public function testAFailingLookupIs503(): void {
		$lookup = $this->createMock(originalClassName: CompanyNumberLookupInterface::class);
		$lookup->method('find')->willThrowException(new RuntimeException('KvK API key rejected'));

		$response = $this->controller(lookup: $lookup)->lookup();

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: ['message' => 'The lookup could not be completed. Try again later.'], actual: $response->getData());
	}//end testAFailingLookupIs503()
}//end class
