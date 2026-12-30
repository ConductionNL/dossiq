<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Ai
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Ai;

use OCA\Dossiq\Service\Ai\AiOversightDelegationService;
use OCA\Hermiq\Event\AiOversightRecordedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\FunctionShadow;

/**
 * Covers the translation from procest's audit entry to hermiq's oversight record.
 *
 * This is the seam where two vocabularies meet — procest says `modified`, hermiq
 * says `overridden` — so it is worth pinning in both directions.
 *
 * @spec openspec/specs/ai-oversight-surface/spec.md
 */
class AiOversightDelegationServiceTest extends TestCase {

	/**
	 * The last event the dispatcher saw.
	 *
	 * @var AiOversightRecordedEvent|null
	 */
	private ?AiOversightRecordedEvent $dispatched = null;

	/**
	 * Build the service with a dispatcher that captures, and optionally handles.
	 *
	 * @param boolean $handled Whether the stub hermiq records the decision.
	 *
	 * @return AiOversightDelegationService The service.
	 */
	private function service(bool $handled = true): AiOversightDelegationService {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use ($handled): void {
				if ($event instanceof AiOversightRecordedEvent) {
					$this->dispatched = $event;
					if ($handled === true) {
						$event->setApprovalId('approval-uuid');
					}
				}
			}
		);

		return new AiOversightDelegationService($dispatcher, $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * A complete decision entry in procest's own shape.
	 *
	 * @param array<string, mixed> $overrides Keys to replace.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function entry(array $overrides = []): array {
		return array_merge(
			[
				'type' => 'classification',
				'action' => 'modified',
				'caseId' => 'case-1',
				'model' => 'openai/gpt-4o',
				'suggestion' => ['documentType' => 'request'],
				'userAction' => 'modified',
				'actualValue' => ['documentType' => 'objectionProceeding'],
				'reason' => 'misread the header',
				'userId' => 'alice',
				'timestamp' => '2026-08-22T10:25:00+00:00',
			],
			$overrides
		);

	}//end entry()

	/**
	 * The whole record hermiq is handed, in its key order, and the two log
	 * lines of a refused delegation.
	 *
	 * @return void
	 */
	public function testTheRecordAndTheLogLinesKeepTheirShape(): void {
		$this->service()->delegate($this->entry(['confidence' => 0.8, 'responseTimeMs' => 12, 'unusedBecause' => 'late', 'prompt' => 'p', 'suggestionRef' => 's-1']));

		self::assertSame(
			[
				'originApp' => 'dossiq',
				'subjectType' => 'case',
				'subjectId' => 'case-1',
				'humanAction' => 'overridden',
				'userId' => 'alice',
				'decidedAt' => '2026-08-22T10:25:00+00:00',
				'suggestionType' => 'classification',
				'action' => 'modified',
				'model' => 'openai/gpt-4o',
				'prompt' => 'p',
				'suggestion' => $this->dispatched->getRecord()['suggestion'],
				'confidence' => 0.8,
				'actualValue' => $this->dispatched->getRecord()['actualValue'],
				'reason' => 'misread the header',
				'responseTimeMs' => 12,
				'unusedBecause' => 'late',
				'externalRef' => 'dossiq:suggestion:s-1',
			],
			$this->dispatched->getRecord()
		);

		$lines = [];
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				static function (string $message, array $context = []) use (&$lines, $level): void {
					$lines[] = [$level, $message, $context];
				}
			);
		}

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willThrowException(new \RuntimeException('bus unavailable'));
		$service = new AiOversightDelegationService($dispatcher, $logger);
		$service->delegate($this->entry(['caseId' => '', 'documentId' => '']));
		$service->delegate($this->entry());

		self::assertSame(
			[
				['warning', 'AI oversight: entry has neither caseId nor documentId; not delegated', ['type' => 'classification']],
				['error', 'AI oversight: delegation to hermiq failed', ['error' => 'bus unavailable', 'subjectId' => 'case-1']],
			],
			$lines
		);
	}//end testTheRecordAndTheLogLinesKeepTheirShape()

	/**
	 * procest's `modified` becomes hermiq's `overridden`.
	 *
	 * The two vocabularies disagree and hermiq's wins, because the record lives
	 * there. Getting this backwards would file every correction as a rejection.
	 *
	 * @return void
	 */
	public function testModifiedBecomesOverridden(): void {
		$this->assertTrue($this->service()->delegate($this->entry()));

		$record = $this->dispatched->getRecord();
		$this->assertSame('overridden', $record['humanAction']);
		$this->assertSame('dossiq', $record['originApp']);
		$this->assertSame('case', $record['subjectType']);
		$this->assertSame('case-1', $record['subjectId']);
		$this->assertSame('alice', $record['userId']);

	}//end testModifiedBecomesOverridden()

	/**
	 * The other two actions pass through unchanged.
	 *
	 * @param string $procest The procest userAction.
	 * @param string $hermiq The hermiq humanAction.
	 *
	 * @return void
	 */
	#[DataProvider('actionProvider')]
	public function testActionsMap(string $procest, string $hermiq): void {
		$this->service()->delegate($this->entry(['userAction' => $procest]));

		$this->assertSame($hermiq, $this->dispatched->getRecord()['humanAction']);

	}//end testActionsMap()

	/**
	 * The action vocabulary map.
	 *
	 * @return array<string, string[]> The data set.
	 */
	public static function actionProvider(): array {
		return [
			'accepted' => ['accepted', 'accepted'],
			'rejected' => ['rejected', 'rejected'],
			'modified' => ['modified', 'overridden'],
			'ignored' => ['ignored', 'ignored'],
		];

	}//end actionProvider()

	/**
	 * A suggestion nobody acted on carries why it went unused.
	 *
	 * @return void
	 */
	public function testIgnoredCarriesUnusedBecause(): void {
		$this->service()->delegate($this->entry(['userAction' => 'ignored', 'unusedBecause' => 'expired']));

		$record = $this->dispatched->getRecord();
		$this->assertSame('ignored', $record['humanAction']);
		$this->assertSame('expired', $record['unusedBecause']);

	}//end testIgnoredCarriesUnusedBecause()

	/**
	 * A suggestion reference from the surface becomes the hermiq reference.
	 *
	 * @return void
	 */
	public function testSuggestionRefIsUsedAsTheReference(): void {
		$this->service()->delegate($this->entry(['suggestionRef' => 'qa:case-1:s-9']));

		$this->assertSame('dossiq:suggestion:qa:case-1:s-9', $this->dispatched->getRecord()['externalRef']);

	}//end testSuggestionRefIsUsedAsTheReference()

	/**
	 * A suggestion-only entry is NOT an oversight decision.
	 *
	 * procest's log holds both "the model ran" and "a human judged it". Only the
	 * second is Art. 14 evidence; sending the first would put rows in hermiq's
	 * oversight log that nobody decided.
	 *
	 * @return void
	 */
	public function testSuggestionOnlyEntryIsNotDelegated(): void {
		$entry = $this->entry(['action' => 'suggestion']);
		unset($entry['userAction']);

		$this->assertFalse($this->service()->delegate($entry));
		$this->assertNull($this->dispatched);

	}//end testSuggestionOnlyEntryIsNotDelegated()

	/**
	 * A document-scoped entry reports the document as its subject.
	 *
	 * @return void
	 */
	public function testDocumentSubjectIsUsedWhenThereIsNoCase(): void {
		$entry = $this->entry(['documentId' => 'doc-9']);
		unset($entry['caseId']);

		$this->assertTrue($this->service()->delegate($entry));
		$record = $this->dispatched->getRecord();
		$this->assertSame('document', $record['subjectType']);
		$this->assertSame('doc-9', $record['subjectId']);

	}//end testDocumentSubjectIsUsedWhenThereIsNoCase()

	/**
	 * An entry with no subject at all is not delegated.
	 *
	 * @return void
	 */
	public function testEntryWithoutASubjectIsNotDelegated(): void {
		$entry = $this->entry();
		unset($entry['caseId']);

		$this->assertFalse($this->service()->delegate($entry));
		$this->assertNull($this->dispatched);

	}//end testEntryWithoutASubjectIsNotDelegated()

	/**
	 * Map-shaped suggestions and applied values are rendered, not dropped.
	 *
	 * procest stores these as `array|string`; hermiq's advisory context holds
	 * what the human SAW, which is a rendered value either way.
	 *
	 * @return void
	 */
	public function testMapValuesAreRendered(): void {
		$this->service()->delegate($this->entry());

		$record = $this->dispatched->getRecord();
		$this->assertStringContainsString('request', $record['suggestion']);
		$this->assertStringContainsString('objectionProceeding', $record['actualValue']);

	}//end testMapValuesAreRendered()

	/**
	 * A string value is passed as it is, a scalar is cast, and an empty map is nothing.
	 *
	 * @return void
	 */
	public function testScalarAndEmptyValuesAreRenderedAsStrings(): void {
		$this->service()->delegate($this->entry(['suggestion' => 'objectionProceeding', 'actualValue' => 42]));
		$record = $this->dispatched->getRecord();
		$this->assertSame('objectionProceeding', $record['suggestion']);
		$this->assertSame('42', $record['actualValue']);

		$this->service()->delegate($this->entry(['suggestion' => [], 'actualValue' => null]));
		$record = $this->dispatched->getRecord();
		$this->assertSame('', $record['suggestion']);
		$this->assertSame('', $record['actualValue']);
	}//end testScalarAndEmptyValuesAreRenderedAsStrings()

	/**
	 * The same entry always produces the same reference, so a repair replay is
	 * idempotent rather than duplicating the trail.
	 *
	 * @return void
	 */
	public function testReferenceIsStableAcrossReplays(): void {
		$this->service()->delegate($this->entry());
		$first = $this->dispatched->getRecord()['externalRef'];

		$this->dispatched = null;
		$this->service()->delegate($this->entry());
		$second = $this->dispatched->getRecord()['externalRef'];

		$this->assertSame($first, $second);
		$this->assertNotSame('', $first);

	}//end testReferenceIsStableAcrossReplays()

	/**
	 * When hermiq does not record it, the caller is told so.
	 *
	 * That is what lets procest keep its local copy as the only one rather than
	 * believing a central record exists.
	 *
	 * @return void
	 */
	public function testUnhandledEventReportsFalse(): void {
		$this->assertFalse($this->service(handled: false)->delegate($this->entry()));

	}//end testUnhandledEventReportsFalse()

	/**
	 * A scalar (non-string) value is rendered rather than dropped.
	 *
	 * `confidence`-shaped fields arrive as numbers; flatten() has a branch for
	 * them that nothing exercised.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-oversight-surface/spec.md
	 */
	public function testScalarValuesAreRendered(): void {
		$this->service()->delegate($this->entry(['suggestion' => 42, 'actualValue' => 7.5]));

		$record = $this->dispatched->getRecord();
		$this->assertSame('42', $record['suggestion']);
		$this->assertSame('7.5', $record['actualValue']);

	}//end testScalarValuesAreRendered()

	/**
	 * An empty array renders as an empty string, not as "[]".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-oversight-surface/spec.md
	 */
	public function testEmptyArrayRendersEmpty(): void {
		$this->service()->delegate($this->entry(['actualValue' => []]));

		$this->assertSame('', $this->dispatched->getRecord()['actualValue']);

	}//end testEmptyArrayRendersEmpty()

	/**
	 * An entry that carries its own id uses it as the reference.
	 *
	 * That is the stable half of idempotency: a stored entry has an id, and the
	 * sha1 fallback is only for entries that do not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-oversight-surface/spec.md
	 */
	public function testEntryIdIsUsedAsTheReference(): void {
		$this->service()->delegate($this->entry(['id' => 'entry-uuid-1']));

		$this->assertSame(
			'procest:aiAuditEntry:entry-uuid-1',
			$this->dispatched->getRecord()['externalRef']
		);

	}//end testEntryIdIsUsedAsTheReference()

	/**
	 * A dispatcher that throws is reported as not-delegated, never re-raised.
	 *
	 * The handler has already acted by this point; an audit failure must not
	 * become a functional one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-oversight-surface/spec.md
	 */
	public function testDispatchFailureIsSwallowed(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')
			->willThrowException(new \RuntimeException('bus unavailable'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$service = new AiOversightDelegationService($dispatcher, $logger);

		$this->assertFalse($service->delegate($this->entry()));

	}//end testDispatchFailureIsSwallowed()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without hermiq's oversight event no decision is delegated.
	 *
	 * @return void
	 */
	public function testNoHermiqEventDelegatesNothing(): void {
		$asked = [];
		FunctionShadow::override('class_exists', static function (...$args) use (&$asked): bool {
			$asked[] = $args;
			return false;
		});

		self::assertFalse($this->service()->delegate($this->entry()));
		self::assertSame([['\\OCA\\Hermiq\\Event\\AiOversightRecordedEvent']], $asked);
		self::assertNull($this->dispatched);
	}//end testNoHermiqEventDelegatesNothing()

	/**
	 * The event class vanishing between the guard and the dispatch sends nothing.
	 *
	 * @return void
	 */
	public function testTheDispatchRestatesTheEventGuard(): void {
		$calls = 0;
		FunctionShadow::override('class_exists', static function () use (&$calls): bool {
			$calls++;
			return $calls === 1;
		});

		self::assertFalse($this->service()->delegate($this->entry()));
		self::assertSame(2, $calls);
		self::assertNull($this->dispatched);
	}//end testTheDispatchRestatesTheEventGuard()
}//end class
