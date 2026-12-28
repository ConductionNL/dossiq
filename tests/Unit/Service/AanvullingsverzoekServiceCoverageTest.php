<?php

/**
 * AanvullingsverzoekService coverage tests
 *
 * The reads of the case that give up quietly: no case schema configured, or a
 * store that fails. And the waiting flag, which never undoes the act that
 * set it.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AanvullingsverzoekService;
use OCA\Dossiq\Service\InformationRequestService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for AanvullingsverzoekService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\AanvullingsverzoekService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\AskedItems::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\PortalTaskOfRequest::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class AanvullingsverzoekServiceCoverageTest extends TestCase {

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * A service on the given configuration, with the object reads and the
	 * system patch stubbed.
	 *
	 * @param string $register The configured register.
	 * @param string $schema   The configured case schema.
	 *
	 * @return AanvullingsverzoekService&MockObject
	 */
	private function service(string $register, string $schema): AanvullingsverzoekService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(new stdClass());
		$settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', $register],
				['case_schema', '', $schema],
			]
		);

		return $this->getMockBuilder(className: AanvullingsverzoekService::class)
			->setConstructorArgs(
				[
					'act' => $this->createMock(originalClassName: InformationRequestService::class),
					'settingsService' => $settings,
					'logger' => $this->logger,
				]
			)
			->onlyMethods(['findObjectAsArray', 'patchObjectAsSystem'])
			->getMock();
	}//end service()

	/**
	 * Call a protected method of the service.
	 *
	 * @param AanvullingsverzoekService $service The service.
	 * @param string                    $method  The method.
	 * @param string                    $caseId  The case id.
	 *
	 * @return mixed
	 */
	private function call(AanvullingsverzoekService $service, string $method, string $caseId): mixed {
		$reflection = new ReflectionMethod(objectOrMethod: AanvullingsverzoekService::class, method: $method);
		return $reflection->invoke($service, $caseId);
	}//end call()

	/**
	 * No case schema: the case type is '' and nothing is read.
	 *
	 * @return void
	 */
	public function testCaseTypeIsEmptyWithoutACaseSchema(): void {
		$service = $this->service(register: 'dossiq', schema: '');
		$service->expects($this->never())->method('findObjectAsArray');

		$this->assertSame(expected: '', actual: $this->call(service: $service, method: 'caseTypeOf', caseId: 'case-1'));
	}//end testCaseTypeIsEmptyWithoutACaseSchema()

	/**
	 * A store that fails gives '' and a warning naming the case.
	 *
	 * @return void
	 */
	public function testCaseTypeIsEmptyAndLoggedWhenTheStoreFails(): void {
		$service = $this->service(register: 'dossiq', schema: 'case');
		$service->method('findObjectAsArray')->willThrowException(new RuntimeException('store down'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'Dossiq: the case type could not be read for a request',
				['app' => 'dossiq', 'case' => 'case-1', 'error' => 'store down']
			);

		$this->assertSame(expected: '', actual: $this->call(service: $service, method: 'caseTypeOf', caseId: 'case-1'));
	}//end testCaseTypeIsEmptyAndLoggedWhenTheStoreFails()

	/**
	 * The shared identifier wins over the version's uuid.
	 *
	 * @return void
	 */
	public function testCaseTypePrefersTheSharedIdentifier(): void {
		$service = $this->service(register: 'dossiq', schema: 'case');
		$service->method('findObjectAsArray')->willReturn(['caseType' => 'uuid-v2', 'caseTypeIdentifier' => 'woo']);

		$this->assertSame(expected: 'woo', actual: $this->call(service: $service, method: 'caseTypeOf', caseId: 'case-1'));
	}//end testCaseTypePrefersTheSharedIdentifier()

	/**
	 * No case schema: the portal subject is '' and nothing is read.
	 *
	 * @return void
	 */
	public function testPortalSubjectIsEmptyWithoutACaseSchema(): void {
		$service = $this->service(register: 'dossiq', schema: '');
		$service->expects($this->never())->method('findObjectAsArray');

		$this->assertSame(expected: '', actual: $this->call(service: $service, method: 'portalSubjectOf', caseId: 'case-1'));
	}//end testPortalSubjectIsEmptyWithoutACaseSchema()

	/**
	 * No case schema: the waiting flag is not written.
	 *
	 * @return void
	 */
	public function testMarkCaseWaitingWritesNothingWithoutACaseSchema(): void {
		$service = $this->service(register: 'dossiq', schema: '');
		$service->expects($this->never())->method('patchObjectAsSystem');

		$service->markCaseWaiting(caseId: 'case-1', since: '2026-12-01T00:00:00+00:00');
	}//end testMarkCaseWaitingWritesNothingWithoutACaseSchema()

	/**
	 * A failed flag write is logged and does not throw.
	 *
	 * @return void
	 */
	public function testMarkCaseWaitingLogsAFailedWrite(): void {
		$service = $this->service(register: 'dossiq', schema: 'case');
		$service->expects($this->once())
			->method('patchObjectAsSystem')
			->with(
				$this->anything(),
				'case-1',
				['waitingOnApplicant' => false, 'waitingOnApplicantSince' => null]
			)
			->willThrowException(new RuntimeException('readOnly'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'Dossiq: the waiting-on-applicant flag could not be written; the requests themselves are correct',
				['app' => 'dossiq', 'case' => 'case-1', 'error' => 'readOnly']
			);

		$service->markCaseWaiting(caseId: 'case-1', since: null);
	}//end testMarkCaseWaitingLogsAFailedWrite()
}//end class
