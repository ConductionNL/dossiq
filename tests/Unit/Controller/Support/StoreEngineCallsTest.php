<?php

/**
 * Unit tests for StoreEngineCalls.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;
use OCA\Dossiq\Controller\Support\StoreEngineCalls;
use OCA\OpenRegister\AppHost\Service\GenericStoreService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests dossiq's calls on the engine's store service.
 */
final class StoreEngineCallsTest extends TestCase {

	/**
	 * The descriptor names dossiq's own template schema in dossiq's register.
	 *
	 * @return void
	 */
	public function testTheDescriptorNamesDossiqsTemplateSchema(): void {
		$engine = new StoreEngineCalls(
			storeService: $this->getMockBuilder(className: GenericStoreService::class)->disableOriginalConstructor()->getMock(),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$listing = $engine->descriptor()->listing;

		self::assertSame(expected: ['dossiq', 'case-type-template', 'dossiq'], actual: [$listing->appId, $listing->schema, $listing->defaultRegister]);
	}//end testTheDescriptorNamesDossiqsTemplateSchema()

	/**
	 * An item the engine fails to resolve is no item, and the failure is logged.
	 *
	 * @return void
	 */
	public function testAFailedResolveIsNoItemAndIsLogged(): void {
		$store = $this->getMockBuilder(className: GenericStoreService::class)
			->disableOriginalConstructor()
			->onlyMethods(methods: ['resolve'])
			->getMock();
		$store->method('resolve')->willThrowException(new RuntimeException('timeout'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq store: resolve failed: timeout');

		self::assertNull(actual: (new StoreEngineCalls(storeService: $store, logger: $logger))->resolve(slug: 'woo-basis'));
	}//end testAFailedResolveIsNoItemAndIsLogged()
}//end class
