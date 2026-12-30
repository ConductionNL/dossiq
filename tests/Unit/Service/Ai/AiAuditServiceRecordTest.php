<?php

/**
 * AiAuditService recording Unit Tests
 *
 * Guards the two write paths onto the Algoritmeregister oversight trail:
 * `recordUserAction()` (builds the entry, stamping the configured model) and
 * `recordAssistantAuditEntry()` (forwards an already-built entry verbatim).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Ai
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Ai;

use OCA\Dossiq\Service\Ai\AiAuditLog;
use OCA\Dossiq\Service\Ai\AiAuditService;
use OCA\Dossiq\Service\Ai\AiModelIdentity;
use OCA\Dossiq\Service\Ai\AiOversightDelegationService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for AiAuditService's write paths.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Ai\AiAuditService::class)]
#[UsesClass(\OCA\Dossiq\Service\Ai\AiModelIdentity::class)]
class AiAuditServiceRecordTest extends TestCase {

	/**
	 * Build a service whose audit sink is the supplied mock and whose model
	 * identity resolves to `openai/gpt-4o`.
	 *
	 * @param AiAuditLog $audit The audit sink mock.
	 *
	 * @return AiAuditService
	 */
	private function service(AiAuditLog $audit): AiAuditService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')
			->willReturnCallback(
				static fn (string $app, string $key, string $default): string => match ($key) {
					'ai_model_type' => 'openai',
					'ai_model_name' => 'gpt-4o',
					default => $default,
				}
			);

		return new AiAuditService(
			audit: $audit,
			modelIdentity: new AiModelIdentity($appConfig),
			// These tests are about what procest WRITES LOCALLY. Delegation to
			// hermiq is covered separately; a stub that records nothing keeps
			// this suite measuring one thing.
			oversight: $this->createMock(AiOversightDelegationService::class),
		);
	}//end service()

	/**
	 * recordUserAction() writes one entry carrying the case, the human
	 * decision, the applied value and the configured model identifier.
	 *
	 * @return void
	 */
	public function testRecordUserActionWritesEntryWithModelAndDecision(): void {
		$captured = null;

		$audit = $this->createMock(AiAuditLog::class);
		$audit->expects($this->once())
			->method('record')
			->willReturnCallback(
				function (array $entry) use (&$captured): void {
					$captured = $entry;
				}
			);

		$result = $this->service($audit)->recordUserAction(
			action: [
				'caseId' => 'case-1',
				'type' => 'classification',
				'userAction' => 'modified',
				'suggestion' => ['documentType' => 'request'],
				'actualValue' => ['documentType' => 'objectionProceeding'],
				'reason' => 'misread the header',
				'userId' => 'alice',
			],
		);

		// The response gained a `delegated` flag: the caller needs to be able to
		// tell "hermiq recorded this centrally" from "only the local copy exists",
		// and those look identical without it. `false` here because this suite
		// stubs the delegation out on purpose.
		$this->assertSame(['success' => true, 'delegated' => false], $result);
		$this->assertSame('classification', $captured['type']);
		$this->assertSame('modified', $captured['action']);
		$this->assertSame('modified', $captured['userAction']);
		$this->assertSame('case-1', $captured['caseId']);
		$this->assertSame('openai/gpt-4o', $captured['model']);
		$this->assertSame(['documentType' => 'request'], $captured['suggestion']);
		$this->assertSame(['documentType' => 'objectionProceeding'], $captured['actualValue']);
		$this->assertSame('misread the header', $captured['reason']);
		$this->assertSame('alice', $captured['userId']);
		$this->assertNotEmpty($captured['timestamp']);
	}//end testRecordUserActionWritesEntryWithModelAndDecision()

	/**
	 * A null actualValue/reason is normalised rather than written as null,
	 * so the schema never receives a null where it expects array/string.
	 *
	 * @return void
	 */
	public function testRecordUserActionNormalisesNullActualValueAndReason(): void {
		$captured = null;

		$audit = $this->createMock(AiAuditLog::class);
		$audit->method('record')->willReturnCallback(
			function (array $entry) use (&$captured): void {
				$captured = $entry;
			}
		);

		$this->service($audit)->recordUserAction(
			action: [
				'caseId' => 'case-2',
				'type' => 'routing',
				'userAction' => 'accepted',
				'suggestion' => [],
				'actualValue' => null,
				'reason' => null,
				'userId' => 'bob',
			],
		);

		$this->assertSame([], $captured['actualValue']);
		$this->assertSame('', $captured['reason']);
	}//end testRecordUserActionNormalisesNullActualValueAndReason()

	/**
	 * recordAssistantAuditEntry() forwards a pre-built entry to the same sink
	 * without rewriting it — the conversational surface owns its own shape.
	 *
	 * @return void
	 */
	public function testRecordAssistantAuditEntryForwardsEntryVerbatim(): void {
		$entry = [
			'type' => 'assistant',
			'caseId' => 'case-3',
			'model' => 'hermiq',
			'userId' => 'carol',
		];

		$audit = $this->createMock(AiAuditLog::class);
		$audit->expects($this->once())->method('record')->with($entry);

		$this->service($audit)->recordAssistantAuditEntry($entry);
	}//end testRecordAssistantAuditEntryForwardsEntryVerbatim()

	/**
	 * An ignored suggestion keeps its cause, prompt and the model the surface
	 * named locally; the suggestion reference goes to hermiq only.
	 *
	 * @return void
	 */
	public function testIgnoredSuggestionCarriesContextAndDelegatesTheReference(): void {
		$captured = null;
		$audit = $this->createMock(AiAuditLog::class);
		$audit->method('record')->willReturnCallback(
			function (array $entry) use (&$captured): void {
				$captured = $entry;
			}
		);

		$delegated = null;
		$oversight = $this->createMock(AiOversightDelegationService::class);
		$oversight->expects($this->once())->method('delegate')->willReturnCallback(
			function (array $entry) use (&$delegated): bool {
				$delegated = $entry;
				return true;
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);
		$service = new AiAuditService(
			audit: $audit,
			modelIdentity: new AiModelIdentity($appConfig),
			oversight: $oversight,
		);

		$result = $service->recordUserAction(
			action: [
				'caseId' => 'case-1',
				'type' => 'qa',
				'userAction' => 'ignored',
				'suggestion' => ['text' => 'Binnen de termijn.'],
				'actualValue' => null,
				'reason' => null,
				'userId' => 'alice',
			],
			context: ['unusedBecause' => 'closed', 'prompt' => 'Termijn?', 'model' => 'hermiq/qwen', 'suggestionId' => 's-9'],
		);

		$this->assertTrue($result['delegated']);
		$this->assertSame('closed', $captured['unusedBecause']);
		$this->assertSame('Termijn?', $captured['prompt']);
		$this->assertSame('hermiq/qwen', $captured['model']);
		$this->assertArrayNotHasKey('suggestionRef', $captured);
		$this->assertSame('qa:case-1:s-9', $delegated['suggestionRef']);
	}//end testIgnoredSuggestionCarriesContextAndDelegatesTheReference()
}//end class
