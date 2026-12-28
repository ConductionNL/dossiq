<?php

/**
 * ZRC case body checks test.
 *
 * The zrc-010 communicatiekanaal check and the best-effort fallback of the
 * body checks, built straight on the class rather than through ZrcController
 * (ZrcCreateGuardsTest, ZrcWritePathTest and ZrcControllerCoverageTest cover
 * that path, the zrc-015 product check included).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\Support\ZrcCaseBodyChecks;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcCaseBodyChecks::class)]
class ZrcCaseBodyChecksTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The checks over a body, or over a body read that fails.
	 *
	 * @param array<string, mixed>|null $body  The request body, null to make reading it fail.
	 * @param LoggerInterface|null      $logger The logger, a fresh mock when null.
	 *
	 * @return ZrcCaseBodyChecks
	 */
	private function checks(?array $body, ?LoggerInterface $logger = null): ZrcCaseBodyChecks {
		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		if ($body === null) {
			$this->partsOf($zgw)->method('body')->willThrowException(new \RuntimeException('no body'));
		} else {
			$this->partsOf($zgw)->method('body')->willReturn($body);
		}

		$this->bridgeOf($zgw)->method('objectService')->willReturn(null);

		return new ZrcCaseBodyChecks(
			zgwService: $zgw,
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
			logger: $logger ?? $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);
	}//end checks()

	/**
	 * A channel that is no URL, or a URL ending in a garbled UUID, is a bad-url; a collection endpoint is an invalid-resource.
	 *
	 * @return void
	 */
	public function testAChannelThatIsNoResourceUrlIsRefused(): void {
		$cases = [
			'not a url' => ['kanaal', 'bad-url'],
			'garbled uuid' => ['https://x/api/v1/kanalen/1234abcd-12', 'bad-url'],
			'collection' => ['https://x/api/v1/kanalen/', 'invalid-resource'],
		];

		foreach ($cases as $name => [$channel, $code]) {
			$refusal = $this->checks(body: ['communicatiekanaal' => $channel])->bodyRefusal();

			$this->assertNotNull(actual: $refusal, message: $name);
			$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refusal->getStatus(), message: $name);
			$this->assertSame(
				expected: [['name' => 'communicatiekanaal', 'code' => $code, 'reason' => 'De communicatiekanaal URL is ongeldig.']],
				actual: $refusal->getData()['invalidParams'],
				message: $name
			);
		}
	}//end testAChannelThatIsNoResourceUrlIsRefused()

	/**
	 * A resource URL, an absent channel and products without a store to check them in all pass.
	 *
	 * @return void
	 */
	public function testAResourceUrlOrNothingToCheckPasses(): void {
		$resource = 'https://x/api/v1/kanalen/0a1b2c3d-1111-2222-3333-444455556666/';

		$this->assertNull(actual: $this->checks(body: ['communicatiekanaal' => $resource])->bodyRefusal());
		$this->assertNull(actual: $this->checks(body: ['communicatiekanaal' => ''])->bodyRefusal());
		$this->assertNull(
			actual: $this->checks(body: ['productenOfDiensten' => ['https://p/1'], 'caseType' => 'https://zt/1'])->bodyRefusal()
		);
	}//end testAResourceUrlOrNothingToCheckPasses()

	/**
	 * A body that cannot be read lets the write go on, and says why at debug.
	 *
	 * @return void
	 */
	public function testAnUnreadableBodyLetsTheWriteGoOn(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('preValidateZaakBody: no body');

		$this->assertNull(actual: $this->checks(body: null, logger: $logger)->bodyRefusal());
	}//end testAnUnreadableBodyLetsTheWriteGoOn()

	/**
	 * Products with a case type and a store are checked against the case type the body names under `caseType`.
	 *
	 * @return void
	 */
	public function testProductsAreCheckedAgainstTheNamedCaseType(): void {
		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->partsOf($zgw)->method('body')->willReturn(
			['productenOfDiensten' => ['https://p/1'], 'caseType' => 'https://zt/zaaktypen/0b1c2d3e-4f50-4a6b-8c9d-0e1f2a3b4c5d']
		);
		$this->bridgeOf($zgw)->method('objectService')->willReturn(new \stdClass());
		$mappings = $this->createMock(originalClassName: ZgwMappingServiceInterface::class);
		$mappings->expects($this->once())->method('getMapping')->with('caseType')->willReturn(null);

		$checks = new ZrcCaseBodyChecks(
			zgwService: $zgw,
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			mappings: $mappings,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);

		$this->assertNull(actual: $checks->bodyRefusal());
	}//end testProductsAreCheckedAgainstTheNamedCaseType()
}//end class
