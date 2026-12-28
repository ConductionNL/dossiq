<?php

/**
 * CaseAssistantService Unit Tests.
 *
 * Exercises validation (400s), fail-closed case loading (404 on missing OR /
 * unknown / unreadable case — never distinguished), the bounded case-context
 * summary sent to Hermiq, per-(user,case) session continuity via IConfig, and
 * audit recording through the existing AiAuditService sink.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Assistant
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
 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Assistant;

use Exception;
use OCA\Dossiq\Service\Ai\AiAuditService;
use OCA\Dossiq\Service\Assistant\CaseAssistantService;
use OCA\Dossiq\Service\Assistant\HermiqAssistantClient;
use OCA\Dossiq\Service\SettingsService;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Minimal hand-written ObjectService double with a REAL `find(string $id,
 * string $register, string $schema)` signature.
 *
 * PHPUnit's `addMethods()`-generated mock methods do not support named-
 * argument calls (`find(id: ..., register: ..., schema: ...)`, which is how
 * every OpenRegister ObjectService call in this codebase is written) — a
 * mocking-tool limitation, not a real-code bug. A tiny hand-written double
 * with a concrete signature sidesteps it entirely.
 */
class FakeCaseObjectService {
	/**
	 * @param mixed $returnValue The value `find()` returns, or...
	 * @param \Throwable|null $throws ...an exception `find()` throws instead.
	 */
	public function __construct(
		private readonly mixed $returnValue = null,
		private readonly ?\Throwable $throws = null,
	) {
	}

	/**
	 * @param string $id Object id.
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 *
	 * @return mixed
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
		$register = $options?->register;
		$schema = $options?->schema;
		if ($this->throws !== null) {
			throw $this->throws;
		}

		return $this->returnValue;
	}
}

#[UsesClass(\OCA\Dossiq\Service\Assistant\AssistantTurn::class)]
#[CoversClass(\OCA\Dossiq\Service\Assistant\CaseAssistantService::class)]
class CaseAssistantServiceTest extends TestCase {
	/**
	 * Mock SettingsService.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * Mock HermiqAssistantClient.
	 *
	 * @var HermiqAssistantClient&MockObject
	 */
	private HermiqAssistantClient $hermiqClient;

	/**
	 * Mock AiAuditService.
	 *
	 * @var AiAuditService&MockObject
	 */
	private AiAuditService $auditService;

	/**
	 * Mock IConfig.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig $config;

	/**
	 * Wire fresh mocks before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				default => '',
			}
		);
		$this->hermiqClient = $this->createMock(HermiqAssistantClient::class);
		$this->auditService = $this->createMock(AiAuditService::class);
		$this->config = $this->createMock(IConfig::class);
	}//end setUp()

	/**
	 * Build the service wired to the current mocks.
	 *
	 * @return CaseAssistantService
	 */
	private function service(): CaseAssistantService {
		return new CaseAssistantService(
			$this->settingsService,
			$this->hermiqClient,
			$this->auditService,
			$this->config,
			$this->createMock(LoggerInterface::class)
		);
	}//end service()

	/**
	 * An empty message is rejected before any collaborator is touched.
	 *
	 * @return void
	 */
	public function testEmptyMessageIsRejected(): void {
		$this->settingsService->expects($this->never())->method('getObjectService');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->service()->converse(userId: 'alice', caseId: 'case-1', message: '   ');
	}//end testEmptyMessageIsRejected()

	/**
	 * A message over the length cap is rejected.
	 *
	 * @return void
	 */
	public function testOversizedMessageIsRejected(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->service()->converse(userId: 'alice', caseId: 'case-1', message: str_repeat('a', 4001));
	}//end testOversizedMessageIsRejected()

	/**
	 * OpenRegister being unavailable fails closed to 404 — never a raw 500,
	 * and never distinguished from "case not found".
	 *
	 * @return void
	 */
	public function testOpenRegisterUnavailableReturns404(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);
		$this->hermiqClient->expects($this->never())->method('converse');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);

		$this->service()->converse(userId: 'alice', caseId: 'case-1', message: 'hello');
	}//end testOpenRegisterUnavailableReturns404()

	/**
	 * An unknown/unreadable case (ObjectService returns null — the SAME
	 * shape a permission-denied read returns, per ObjectService
	 * multitenancy) fails closed to 404 without ever calling Hermiq.
	 *
	 * @return void
	 */
	public function testUnreadableCaseReturns404WithoutCallingHermiq(): void {
		$objectService = new FakeCaseObjectService(returnValue: null);
		$this->settingsService->method('getObjectService')->willReturn($objectService);
		$this->hermiqClient->expects($this->never())->method('converse');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);

		$this->service()->converse(userId: 'alice', caseId: 'case-1', message: 'hello');
	}//end testUnreadableCaseReturns404WithoutCallingHermiq()

	/**
	 * A case find() that throws also fails closed to 404 (never a raw 500).
	 *
	 * @return void
	 */
	public function testCaseLoadThrowingReturns404(): void {
		$objectService = new FakeCaseObjectService(throws: new \RuntimeException('db down'));
		$this->settingsService->method('getObjectService')->willReturn($objectService);
		$this->hermiqClient->expects($this->never())->method('converse');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);

		$this->service()->converse(userId: 'alice', caseId: 'case-1', message: 'hello');
	}//end testCaseLoadThrowingReturns404()

	/**
	 * Happy path: builds a bounded summary from only the safe fields, sends
	 * the prior Hermiq session for continuity, persists the new session, and
	 * records an audit entry via AiAuditService.
	 *
	 * @return void
	 */
	public function testHappyPathBuildsSummarySendsSessionAndRecordsAudit(): void {
		$caseObject = $this->getMockBuilder(\stdClass::class)->addMethods(['jsonSerialize'])->getMock();
		$caseObject->method('jsonSerialize')->willReturn([
			'title' => 'Vergunning kappen boom',
			'identifier' => '2026-0042',
			'description' => 'Some description',
			'caseType' => 'omgevingsvergunning',
			'status' => 'status-uuid',
			'confidentiality' => 'openbaar',
			'startDate' => '2026-01-01',
			'deadline' => '2026-03-01',
			'isFinalStatus' => false,
			// Deliberately NOT in the summary — must never reach Hermiq.
			'initiatorDisplayName' => 'Jan Jansen',
			'documents' => [['id' => 'doc-1', 'content' => 'secret']],
		]);

		$objectService = new FakeCaseObjectService(returnValue: $caseObject);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$this->config->method('getUserValue')->with('alice', 'dossiq', 'assistant_session_case-1', '')
			->willReturn('prior-session');

		$capturedContext = null;
		$this->hermiqClient->method('converse')
			->with(
				$this->equalTo('prior-session'),
				$this->equalTo('What is the status?'),
				$this->callback(function (array $context) use (&$capturedContext) {
					$capturedContext = $context;
					return true;
				})
			)
			->willReturn(['sessionId' => 'new-session', 'reply' => 'It is in review.', 'usage' => ['promptTokens' => 5]]);

		$this->config->expects($this->once())
			->method('setUserValue')
			->with('alice', 'dossiq', 'assistant_session_case-1', 'new-session');

		$this->auditService->expects($this->once())
			->method('recordAssistantAuditEntry')
			->with($this->callback(function (array $entry) {
				return $entry['type'] === 'assistant'
					&& $entry['caseId'] === 'case-1'
					&& $entry['userId'] === 'alice'
					&& $entry['model'] === 'hermiq';
			}));

		$result = $this->service()->converse(userId: 'alice', caseId: 'case-1', message: 'What is the status?');

		$this->assertSame('It is in review.', $result['reply']);
		$this->assertSame(['promptTokens' => 5], $result['usage']);

		$summary = $capturedContext['contextData'];
		$this->assertSame('Vergunning kappen boom', $summary['title']);
		$this->assertSame('2026-0042', $summary['identifier']);
		$this->assertArrayNotHasKey('initiatorDisplayName', $summary);
		$this->assertArrayNotHasKey('documents', $summary);
		// FROZEN: the `app` this app announces in the hermiq converse() payload
		// stays `procest` (CaseAssistantService). hermiq is not being renamed
		// and matches on the value it already knows.
		$this->assertSame('procest', $capturedContext['app']);
		$this->assertSame('case', $capturedContext['objectType']);
		$this->assertSame('case-1', $capturedContext['objectRef']);
	}//end testHappyPathBuildsSummarySendsSessionAndRecordsAudit()

	/**
	 * A long description is truncated in the summary sent to Hermiq.
	 *
	 * @return void
	 */
	public function testLongDescriptionIsTruncated(): void {
		$caseObject = $this->getMockBuilder(\stdClass::class)->addMethods(['jsonSerialize'])->getMock();
		$caseObject->method('jsonSerialize')->willReturn([
			'title' => 'Case',
			'description' => str_repeat('x', 1000),
		]);

		$objectService = new FakeCaseObjectService(returnValue: $caseObject);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$this->config->method('getUserValue')->willReturn('');

		$capturedContext = null;
		$this->hermiqClient->method('converse')
			->with($this->anything(), $this->anything(), $this->callback(function (array $context) use (&$capturedContext) {
				$capturedContext = $context;
				return true;
			}))
			->willReturn(['sessionId' => 'new-session', 'reply' => 'ok', 'usage' => []]);

		$this->service()->converse(userId: 'alice', caseId: 'case-1', message: 'hi');

		// 500 chars + the 3-byte UTF-8 ellipsis ('…' = U+2026).
		$this->assertLessThanOrEqual(503, strlen($capturedContext['contextData']['description']));
		$this->assertStringEndsWith('…', $capturedContext['contextData']['description']);
	}//end testLongDescriptionIsTruncated()

	/**
	 * A case the object service answers as a plain array is summarised as it is.
	 *
	 * @return void
	 */
	public function testAPlainArrayCaseIsSummarised(): void {
		$this->settingsService->method('getObjectService')->willReturn(new FakeCaseObjectService(returnValue: ['title' => 'Kapvergunning', 'identifier' => '2026-0043', 'initiatorDisplayName' => 'Jan Jansen']));
		$capturedContext = null;
		$this->hermiqClient->method('converse')->willReturnCallback(
			static function (?string $sessionId, string $message, array $context) use (&$capturedContext): array {
				$capturedContext = $context;
				return ['sessionId' => 's-1', 'reply' => 'ok', 'usage' => []];
			}
		);

		$result = $this->service()->converse(userId: 'alice', caseId: 'case-2', message: 'Status?');

		$this->assertSame('ok', $result['reply']);
		$this->assertSame('Kapvergunning', $capturedContext['contextData']['title']);
		$this->assertSame('2026-0043', $capturedContext['contextData']['identifier']);
		$this->assertArrayNotHasKey('initiatorDisplayName', $capturedContext['contextData']);
	}//end testAPlainArrayCaseIsSummarised()
}//end class
