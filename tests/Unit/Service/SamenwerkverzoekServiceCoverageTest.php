<?php

/**
 * SamenwerkverzoekService missing-object and wrong-status tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SamenwerkverzoekService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Service\Support\SavedObjectArray::class)]
#[CoversClass(\OCA\Dossiq\Service\SamenwerkverzoekService::class)]
class SamenwerkverzoekServiceCoverageTest extends TestCase {

	/**
	 * The service over an object service whose find() answers or throws as given.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 *
	 * @return SamenwerkverzoekService The service.
	 */
	private function service(ObjectServiceInterface $objects): SamenwerkverzoekService {
		$objects->expects($this->never())->method('saveObject');
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default)
		);
		$events = $this->createMock(originalClassName: IEventDispatcher::class);
		$events->expects($this->never())->method('dispatch');

		return new SamenwerkverzoekService(
			appConfig: $config,
			container: $this->createMock(originalClassName: ContainerInterface::class),
			eventDispatcher: $events,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $objects,
		);
	}//end service()

	/**
	 * An object service that finds nothing.
	 *
	 * @return ObjectServiceInterface The object service.
	 */
	private function findingNothing(): ObjectServiceInterface {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		return $objects;
	}//end findingNothing()

	/**
	 * Initiating on a case that does not exist is refused.
	 *
	 * @return void
	 */
	public function testInitiateOnAMissingCaseIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Zaak not found: z-1');

		$this->service(objects: $this->findingNothing())->initiateSamenwerking(caseId: 'z-1', aangezochtGezag: 'haarlem', rationale: 'r');
	}//end testInitiateOnAMissingCaseIsRefused()

	/**
	 * Responding to a request that does not exist is refused.
	 *
	 * @return void
	 */
	public function testRespondToAMissingRequestIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Samenwerkverzoek not found: s-1');

		$this->service(objects: $this->findingNothing())->respondToSamenwerking(samenwerkId: 's-1', accept: true, advies: '');
	}//end testRespondToAMissingRequestIsRefused()

	/**
	 * Responding to a request that was already answered is refused with its status.
	 *
	 * @return void
	 */
	public function testRespondToAnAnsweredRequestIsRefused(): void {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 's-1', 'status' => 'accepted']);
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Samenwerkverzoek is not in aangevraagd status; current status: accepted');

		$this->service(objects: $objects)->respondToSamenwerking(samenwerkId: 's-1', accept: false, advies: 'nee');
	}//end testRespondToAnAnsweredRequestIsRefused()
}//end class
