<?php

/**
 * Wires the concern mocks (request parts, error answers) onto a ZgwService mock, one each per service mock.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Service\Zgw\ZgwTrailReader;
use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwErrorAnswers;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwNotifications;
use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use OCA\Dossiq\Service\Zgw\ZgwResourceOperations;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Callers read the request through `ZgwServiceInterface::requestParts()` and answer errors through
 * `errorAnswers()` check the caller through `callerAuth()`, build mappings
 * through `fieldMapping()`, read audit trails through `auditTrail()` and
 * publish through `notifications()` and run the five resource operations through
 * `resources()`; a test stubs the methods on the mocks this trait hands out.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
trait StubsZgwServiceParts {

	/**
	 * The concern mocks per service mock, keyed by the accessor that answers them.
	 *
	 * @var \WeakMap<object, array<string, MockObject>>|null
	 */
	private ?\WeakMap $zgwPartMocks = null;

	/**
	 * The ZgwRequestParts mock the given ZgwService mock answers from requestParts().
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock
	 *
	 * @return ZgwRequestParts&MockObject
	 */
	protected function partsOf(MockObject $zgw): ZgwRequestParts&MockObject {
		return $this->zgwPart(zgw: $zgw, accessor: 'requestParts', class: ZgwRequestParts::class);
	}//end partsOf()

	/**
	 * The ZgwErrorAnswers mock the given ZgwService mock answers from errorAnswers().
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock
	 *
	 * @return ZgwErrorAnswers&MockObject
	 */
	protected function answersOf(MockObject $zgw): ZgwErrorAnswers&MockObject {
		return $this->zgwPart(zgw: $zgw, accessor: 'errorAnswers', class: ZgwErrorAnswers::class);
	}//end answersOf()

	/**
	 * The ZgwCallerAuth mock the given ZgwService mock answers from callerAuth().
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock
	 *
	 * @return ZgwCallerAuth&MockObject
	 */
	protected function authOf(MockObject $zgw): ZgwCallerAuth&MockObject {
		return $this->zgwPart(zgw: $zgw, accessor: 'callerAuth', class: ZgwCallerAuth::class);
	}//end authOf()

	/**
	 * The ZgwFieldMapping mock the given ZgwService mock answers from fieldMapping().
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock
	 *
	 * @return ZgwFieldMapping&MockObject
	 */
	protected function mappingOf(MockObject $zgw): ZgwFieldMapping&MockObject {
		return $this->zgwPart(zgw: $zgw, accessor: 'fieldMapping', class: ZgwFieldMapping::class);
	}//end mappingOf()

	/**
	 * A ZgwFieldMapping mock whose `inboundFor` and `outboundFor` run for real, so a test stubs
	 * the entity and the run they combine (`inboundEntity` and `inbound`, `outboundEntity` and `outbound`).
	 *
	 * @return ZgwFieldMapping&MockObject
	 */
	private function fieldMappingMock(): ZgwFieldMapping&MockObject {
		$stubbed = array_values(
			array_diff(
				array_map(
					static fn (\ReflectionMethod $method): string => $method->getName(),
					(new \ReflectionClass(objectOrClass: ZgwFieldMapping::class))->getMethods(filter: \ReflectionMethod::IS_PUBLIC)
				),
				['__construct', 'inboundFor', 'outboundFor']
			)
		);

		return $this->getMockBuilder(className: ZgwFieldMapping::class)->disableOriginalConstructor()->onlyMethods(methods: $stubbed)->getMock();
	}//end fieldMappingMock()

	/**
	 * The ZgwTrailReader mock the given ZgwService mock answers from auditTrail().
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock
	 *
	 * @return ZgwTrailReader&MockObject
	 */
	protected function auditOf(MockObject $zgw): ZgwTrailReader&MockObject {
		return $this->zgwPart(zgw: $zgw, accessor: 'auditTrail', class: ZgwTrailReader::class);
	}//end auditOf()

	/**
	 * The ZgwNotifications mock the given ZgwService mock answers from notifications().
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock
	 *
	 * @return ZgwNotifications&MockObject
	 */
	protected function notificationsOf(MockObject $zgw): ZgwNotifications&MockObject {
		return $this->zgwPart(zgw: $zgw, accessor: 'notifications', class: ZgwNotifications::class);
	}//end notificationsOf()

	/**
	 * The ZgwResourceOperations mock the given ZgwService mock answers from resources().
	 *
	 * @param MockObject $zgw The ZgwService (or interface) mock
	 *
	 * @return ZgwResourceOperations&MockObject
	 */
	protected function resourcesOf(MockObject $zgw): ZgwResourceOperations&MockObject {
		return $this->zgwPart(zgw: $zgw, accessor: 'resources', class: ZgwResourceOperations::class);
	}//end resourcesOf()

	/**
	 * The mock of a class the service mock answers from an accessor, created and wired on first use.
	 *
	 * @param MockObject $zgw      The ZgwService (or interface) mock
	 * @param string     $accessor The accessor method on the service
	 * @param string     $class    The class the accessor answers
	 *
	 * @return MockObject
	 */
	private function zgwPart(MockObject $zgw, string $accessor, string $class): MockObject {
		$this->zgwPartMocks ??= new \WeakMap();
		$mocks = $this->zgwPartMocks[$zgw] ?? [];
		if (isset($mocks[$accessor]) === false) {
			$mocks[$accessor] = match ($class) {
				ZgwFieldMapping::class => $this->fieldMappingMock(),
				default => $this->createMock(originalClassName: $class),
			};
			$zgw->method($accessor)->willReturn($mocks[$accessor]);
			$this->zgwPartMocks[$zgw] = $mocks;
		}

		return $mocks[$accessor];
	}//end zgwPart()
}//end trait
