<?php

/**
 * ZtcHelperFactory Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ZgwRuleResults;
use OCA\Dossiq\Service\Zgw\ZtcCrossReferenceEnricher;
use OCA\Dossiq\Service\Zgw\ZtcHelperFactory;
use OCA\Dossiq\Service\Zgw\ZtcTypeNameResolver;
use OCA\Dossiq\Service\Zgw\ZtcUrlValidityFilter;
use OCA\Dossiq\Service\ZgwService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * Each helper the factory builds is the real implementation, wired to the collaborator it was given.
 *
 * Wiring is proven by behaviour: the helper must ask the ZGW service it was handed
 * (or log on the logger it was handed) for the answer it returns.
 *
 * @spec exclude Structural factory, no functional requirement.
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcTypeNameResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcCrossReferenceEnricher::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcRelatedTypeLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcStoredUuidUrls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcUrlValidityFilter::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleResults::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZtcHelperFactory::class)]
final class ZtcHelperFactoryTest extends TestCase {

	use StubsZgwServiceParts;
	/**
	 * A ZGW service whose mappings are never asked for (no store, nothing to look up).
	 *
	 * @return ZgwService
	 */
	private function zgwAskedOnce(): ZgwService {
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$zgw->expects($this->never())->method('loadMappingConfig');

		return $zgw;
	}//end zgwAskedOnce()

	/**
	 * A bridge without OpenRegister, which must be asked exactly once.
	 *
	 * @return OpenRegisterBridge
	 */
	private function bridgeAskedOnce(): OpenRegisterBridge {
		$bridge = $this->createMock(originalClassName: OpenRegisterBridge::class);
		$bridge->expects($this->once())->method('objectService')->willReturn(null);

		return $bridge;
	}//end bridgeAskedOnce()

	/**
	 * The type-name resolver looks an omschrijving up through the given service, and finds no store.
	 *
	 * @return void
	 */
	public function testTheTypeNameResolverAsksTheGivenService(): void {
		$zgw = $this->zgwAskedOnce();
		$this->partsOf($zgw)->expects($this->never())->method('replaceField');

		$resolver = (new ZtcHelperFactory())->ztcTypeNameResolver(zgwService: $zgw, openRegister: $this->bridgeAskedOnce(), logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertInstanceOf(expected: ZtcTypeNameResolver::class, actual: $resolver);
		$resolver->resolveInformatieobjecttype(body: ['informatieobjecttype' => 'Brief']);
	}//end testTheTypeNameResolverAsksTheGivenService()

	/**
	 * The enricher reads through the given service, and without a store returns the object as it is.
	 *
	 * @return void
	 */
	public function testTheEnricherAsksTheGivenService(): void {
		$enricher = (new ZtcHelperFactory())->ztcCrossReferenceEnricher(
			zgwService: $this->zgwAskedOnce(),
			openRegister: $this->bridgeAskedOnce(),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertInstanceOf(expected: ZtcCrossReferenceEnricher::class, actual: $enricher);
		$this->assertSame(
			expected: ['uuid' => 'zt-1'],
			actual: $enricher->enrich(resource: 'zaaktypen', data: ['uuid' => 'zt-1'], baseUrl: 'https://nc/catalogi/v1')
		);
	}//end testTheEnricherAsksTheGivenService()

	/**
	 * The validity filter reads through the given service, and without a store judges nothing.
	 *
	 * @return void
	 */
	public function testTheValidityFilterAsksTheGivenService(): void {
		$filter = (new ZtcHelperFactory())->ztcUrlValidityFilter(zgwService: $this->zgwAskedOnce(), openRegister: $this->bridgeAskedOnce());
		$data = ['informatieobjecttypen' => ['https://nc/catalogi/v1/informatieobjecttypen/x']];

		$this->assertInstanceOf(expected: ZtcUrlValidityFilter::class, actual: $filter);
		$this->assertSame(
			expected: $data,
			actual: $filter->filter(
				fieldConfigs: ['informatieobjecttypen' => ['schemaKey' => 'document_type_schema', 'nested' => false]],
				data: $data,
				today: '2026-06-15'
			)
		);
	}//end testTheValidityFilterAsksTheGivenService()

	/**
	 * The rule-result builder logs on the given logger when a rule could not run.
	 *
	 * @return void
	 */
	public function testTheRuleResultsLogOnTheGivenLogger(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains(string: 'could not be checked'),
			['rule' => 'zrc-007', 'object' => 'zaak z', 'cause' => 'down']
		);

		$results = (new ZtcHelperFactory())->zgwRuleResults(logger: $logger);

		$this->assertInstanceOf(expected: ZgwRuleResults::class, actual: $results);
		$this->assertSame(expected: 503, actual: $results->notVerified(rule: 'zrc-007', object: 'zaak z', cause: 'down')['status']);
	}//end testTheRuleResultsLogOnTheGivenLogger()
}//end class
