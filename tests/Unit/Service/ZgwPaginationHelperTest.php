<?php

/**
 * ZgwPaginationHelper Unit Tests
 *
 * Tests for the ZGW pagination wrapping logic.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ZgwPaginationHelper;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for the ZgwPaginationHelper class.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ZgwPaginationHelper::class)]
class ZgwPaginationHelperTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var ZgwPaginationHelper
	 */
	private ZgwPaginationHelper $helper;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->helper = new ZgwPaginationHelper();

	}//end setUp()

	/**
	 * Test single page result has no next or previous links.
	 *
	 * @return void
	 */
	public function testSinglePageHasNoNextOrPrevious(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [['id' => '1'], ['id' => '2']],
			window: ['page' => 1, 'pageSize' => 10, 'totalCount' => 2],
			baseUrl: 'http://example.com/api/zaken',
			queryParams: []
		);

		$this->assertSame(2, $result['count']);
		$this->assertNull($result['next']);
		$this->assertNull($result['previous']);
		$this->assertCount(2, $result['results']);

	}//end testSinglePageHasNoNextOrPrevious()

	/**
	 * Test first page of multiple pages has next but no previous.
	 *
	 * @return void
	 */
	public function testFirstPageHasNextButNoPrevious(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [['id' => '1']],
			window: ['page' => 1, 'pageSize' => 10, 'totalCount' => 25],
			baseUrl: 'http://example.com/api/zaken',
			queryParams: []
		);

		$this->assertSame(25, $result['count']);
		$this->assertNotNull($result['next']);
		$this->assertStringContainsString('page=2', $result['next']);
		$this->assertNull($result['previous']);

	}//end testFirstPageHasNextButNoPrevious()

	/**
	 * Test middle page has both next and previous.
	 *
	 * @return void
	 */
	public function testMiddlePageHasBothNextAndPrevious(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [['id' => '5']],
			window: ['page' => 2, 'pageSize' => 10, 'totalCount' => 30],
			baseUrl: 'http://example.com/api/zaken',
			queryParams: []
		);

		$this->assertSame(30, $result['count']);
		$this->assertNotNull($result['next']);
		$this->assertStringContainsString('page=3', $result['next']);
		$this->assertNotNull($result['previous']);
		$this->assertStringContainsString('page=1', $result['previous']);

	}//end testMiddlePageHasBothNextAndPrevious()

	/**
	 * Test last page has previous but no next.
	 *
	 * @return void
	 */
	public function testLastPageHasPreviousButNoNext(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [['id' => '10']],
			window: ['page' => 3, 'pageSize' => 10, 'totalCount' => 30],
			baseUrl: 'http://example.com/api/zaken',
			queryParams: []
		);

		$this->assertSame(30, $result['count']);
		$this->assertNull($result['next']);
		$this->assertNotNull($result['previous']);
		$this->assertStringContainsString('page=2', $result['previous']);

	}//end testLastPageHasPreviousButNoNext()

	/**
	 * Test that framework params are filtered from query string.
	 *
	 * @return void
	 */
	public function testFrameworkParamsFiltered(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [],
			window: ['page' => 1, 'pageSize' => 10, 'totalCount' => 20],
			baseUrl: 'http://example.com/api/zaken',
			queryParams: [
				'status' => 'open',
				'_route' => 'dossiq.zrc.index',
				'zgwApi' => 'zaken',
				'resource' => 'zaken',
			]
		);

		$this->assertNotNull($result['next']);
		$this->assertStringContainsString('status=open', $result['next']);
		$this->assertStringNotContainsString('_route', $result['next']);
		$this->assertStringNotContainsString('zgwApi', $result['next']);
		$this->assertStringNotContainsString('resource', $result['next']);

	}//end testFrameworkParamsFiltered()

	/**
	 * The spec's example: 50 cases, page 2 of 20, links to page 3 and page 1 on the ZGW base URL.
	 *
	 * @return void
	 */
	public function testTheSpecExampleOfFiftyCasesOnPageTwo(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [['id' => 'a'], ['id' => 'b']],
			window: ['page' => 2, 'pageSize' => 20, 'totalCount' => 50],
			baseUrl: 'https://example.com/api/zgw/zaken/v1/zaken/',
			queryParams: ['page' => '2']
		);

		$this->assertSame(
			expected: [
				'count'    => 50,
				'next'     => 'https://example.com/api/zgw/zaken/v1/zaken/?page=3',
				'previous' => 'https://example.com/api/zgw/zaken/v1/zaken/?page=1',
				'results'  => [['id' => 'a'], ['id' => 'b']],
			],
			actual: $result
		);
	}//end testTheSpecExampleOfFiftyCasesOnPageTwo()

	/**
	 * A custom page size stays in the next and previous links.
	 *
	 * @return void
	 */
	public function testCustomPageSizeStaysInTheLinks(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [],
			window: ['page' => 2, 'pageSize' => 50, 'totalCount' => 120],
			baseUrl: 'https://example.com/api/zgw/zaken/v1/zaken/',
			queryParams: ['page' => '2', 'pageSize' => '50']
		);

		$this->assertSame(expected: 'https://example.com/api/zgw/zaken/v1/zaken/?pageSize=50&page=3', actual: $result['next']);
		$this->assertSame(expected: 'https://example.com/api/zgw/zaken/v1/zaken/?pageSize=50&page=1', actual: $result['previous']);
	}//end testCustomPageSizeStaysInTheLinks()

	/**
	 * Test empty results.
	 *
	 * @return void
	 */
	public function testEmptyResults(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [],
			window: ['page' => 1, 'pageSize' => 10, 'totalCount' => 0],
			baseUrl: 'http://example.com/api/zaken',
			queryParams: []
		);

		$this->assertSame(0, $result['count']);
		$this->assertNull($result['next']);
		$this->assertNull($result['previous']);
		$this->assertCount(0, $result['results']);

	}//end testEmptyResults()

	/**
	 * Test zero page size does not cause division by zero.
	 *
	 * @return void
	 */
	public function testZeroPageSizeNoDivisionByZero(): void {
		$result = $this->helper->wrapResults(
			mappedObjects: [['id' => '1']],
			window: ['page' => 1, 'pageSize' => 0, 'totalCount' => 5],
			baseUrl: 'http://example.com/api/zaken',
			queryParams: []
		);

		$this->assertSame(5, $result['count']);
		$this->assertCount(1, $result['results']);

	}//end testZeroPageSizeNoDivisionByZero()

}//end class
