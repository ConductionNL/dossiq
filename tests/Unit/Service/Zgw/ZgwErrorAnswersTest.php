<?php

/**
 * Unit tests for ZgwErrorAnswers: the body of a broken business rule, the 503
 * without OpenRegister, the 404 without a mapping, and the store failures it
 * hands to StoreFailureAnswer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwErrorAnswers;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwErrorAnswers::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\StoreFailureAnswer::class)]
class ZgwErrorAnswersTest extends TestCase {

	private LoggerInterface&MockObject $logger;

	private ZgwErrorAnswers $answers;

	protected function setUp(): void {
		parent::setUp();
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->answers = new ZgwErrorAnswers($this->logger);
	}//end setUp()

	public function testARuleResultKeepsItsDetailCodeAndInvalidParams(): void {
		$params = [['name' => 'zaaktype', 'code' => 'required', 'reason' => 'Verplicht.']];

		$data = $this->answers->validationError(
			['valid' => false, 'status' => 400, 'detail' => 'Ongeldig.', 'code' => 'invalid', 'invalidParams' => $params]
		);

		$this->assertSame(['detail' => 'Ongeldig.', 'code' => 'invalid', 'invalidParams' => $params], $data);
	}//end testARuleResultKeepsItsDetailCodeAndInvalidParams()

	public function testARuleResultWithoutCodeOrParamsCarriesOnlyItsDetail(): void {
		$data = $this->answers->validationError(['detail' => 'Ongeldig.', 'invalidParams' => []]);

		$this->assertSame(['detail' => 'Ongeldig.'], $data);
	}//end testARuleResultWithoutCodeOrParamsCarriesOnlyItsDetail()

	public function testWithoutOpenRegisterTheAnswerIs503(): void {
		$response = $this->answers->unavailable();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['detail' => 'OpenRegister is not available'], $response->getData());
	}//end testWithoutOpenRegisterTheAnswerIs503()

	public function testAResourceWithoutMappingIs404NamingIt(): void {
		$response = $this->answers->mappingNotFound('zrc', 'zaken');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['detail' => 'No ZGW mapping configured for zrc/zaken'], $response->getData());
	}//end testAResourceWithoutMappingIs404NamingIt()

	public function testAMissingObjectIsNotFound(): void {
		$this->assertSame(404, $this->answers->notFound()->getStatus());
		$this->assertSame(
			404,
			$this->answers->storeFailure(new DoesNotExistException('gone'), 'ZGW read', 'zaken 1')->getStatus()
		);
	}//end testAMissingObjectIsNotFound()

	public function testAStoreThatWasNotReachedIs503AndLogged(): void {
		$this->logger->expects($this->once())->method('error');

		$response = $this->answers->storeFailure(new RuntimeException('database is locked'), 'ZGW delete', 'zaken 1');

		$this->assertSame(503, $response->getStatus());
	}//end testAStoreThatWasNotReachedIs503AndLogged()
}//end class
