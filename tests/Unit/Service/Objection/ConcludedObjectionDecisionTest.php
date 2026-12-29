<?php

/**
 * The decision app's conclusion moves a raised decision on an objection on the decision-document core.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Objection;

use OCA\Dossiq\Service\Objection\ConcludedObjectionDecision;
use OCA\Dossiq\Service\Objection\DecisionStatusMoves;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Adopted publishes, rejected or withdrawn goes back to draft, anything else is left alone.
 */
final class ConcludedObjectionDecisionTest extends TestCase {

	/**
	 * The writes the recorder made.
	 *
	 * @var array<int, array{target: array<int, string>, id: string, changes: array<string, mixed>}>
	 */
	public array $writes = [];

	/**
	 * Whether a write fails.
	 *
	 * @var bool
	 */
	public bool $writeFails = false;

	/**
	 * The stored decision the recorder finds.
	 *
	 * @var array<string, mixed>|null
	 */
	public ?array $stored = null;

	/**
	 * The recorder, writing into this test.
	 *
	 * @param array<string, string> $config        The app config.
	 * @param object|null           $objectService The object service the settings answer.
	 *
	 * @return ConcludedObjectionDecision
	 */
	private function recorder(array $config = ['register' => 'reg', 'objection_decision_schema' => 'dec'], ?object $objectService = new \stdClass()): ConcludedObjectionDecision {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));
		$settings->method('getObjectService')->willReturn($objectService);
		$test = $this;

		return new class($settings, new DecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make()), new NullLogger(), $test) extends ConcludedObjectionDecision {
			/**
			 * Constructor.
			 *
			 * @param SettingsService                 $settings The settings.
			 * @param DecisionStatusMoves             $moves    The moves.
			 * @param NullLogger                      $logger   The logger.
			 * @param ConcludedObjectionDecisionTest $test     Where the writes go.
			 */
			public function __construct(SettingsService $settings, DecisionStatusMoves $moves, NullLogger $logger, private readonly ConcludedObjectionDecisionTest $test) {
				parent::__construct(settingsService: $settings, moves: $moves, logger: $logger);
			}

			/**
			 * The stored decision.
			 *
			 * @param object     $objectService Unused.
			 * @param int|string $register      Unused.
			 * @param int|string $schema        Unused.
			 * @param string     $id            Unused.
			 *
			 * @return array<string, mixed>|null The decision.
			 */
			protected function findObjectAsArrayUnscoped(object $objectService, int|string $register, int|string $schema, string $id): ?array {
				return $this->test->stored;
			}

			/**
			 * Record the write.
			 *
			 * @param object               $objectService Unused.
			 * @param array<int, string>   $target        Register and schema.
			 * @param string               $id            The decision.
			 * @param array<string, mixed> $changes       The patch.
			 *
			 * @return array<string, mixed>|null The patch.
			 */
			protected function patchObjectAsArrayUnscoped(object $objectService, array $target, string $id, array $changes): ?array {
				if ($this->test->writeFails === true) {
					throw new RuntimeException('down');
				}

				$this->test->writes[] = ['target' => $target, 'id' => $id, 'changes' => $changes];
				return $changes;
			}
		};
	}//end recorder()

	/**
	 * The conclusion of the decision app.
	 *
	 * @param string $status The terminal status.
	 * @param string $schema The subject schema.
	 *
	 * @return array{schema: string, subjectId: string, decisionId: string, status: string}
	 */
	private static function conclusion(string $status, string $schema = 'dec'): array {
		return ['schema' => $schema, 'subjectId' => 'dec-1', 'decisionId' => 'ref-1', 'status' => $status];
	}//end conclusion()

	/**
	 * A raised decision, as publish() leaves it.
	 *
	 * @return array<string, mixed>
	 */
	private static function raised(): array {
		return ['id' => 'dec-1', 'status' => 'awaiting-decidesk', 'currentStatus' => 'awaiting-decidesk', 'decisionRef' => 'ref-1', 'approvedBy' => 'jurist-1'];
	}//end raised()

	/**
	 * Adopted: signed and sent on the core, stored as published, with publishedAt.
	 *
	 * @return void
	 */
	public function testAnAdoptedDecisionIsPublished(): void {
		$this->stored = self::raised();
		$this->recorder()->record(conclusion: self::conclusion('approved'));

		$this->assertCount(1, $this->writes);
		$written = $this->writes[0]['changes'];
		$this->assertSame(['reg', 'dec'], $this->writes[0]['target']);
		$this->assertSame('dec-1', $this->writes[0]['id']);
		$this->assertSame('published', $written['currentStatus']);
		$this->assertSame('published', $written['status']);
		$this->assertSame($written['sentAt'], $written['publishedAt']);
		$this->assertArrayHasKey('signedAt', $written);
		$this->assertArrayNotHasKey('decisionRef', $written);
	}//end testAnAdoptedDecisionIsPublished()

	/**
	 * A decision stored before currentStatus existed reads its older status.
	 *
	 * @return void
	 */
	public function testAnOlderRaisedDecisionIsPublishedToo(): void {
		$this->stored = ['status' => 'awaiting-decidesk', 'decisionRef' => 'ref-1'];
		$this->recorder()->record(conclusion: self::conclusion('approved'));
		$written = $this->writes[0]['changes'];

		$this->assertSame('published', $written['currentStatus']);
	}//end testAnOlderRaisedDecisionIsPublishedToo()

	/**
	 * Rejected or withdrawn: back to draft, without its reference, so the objection guard no longer counts it.
	 *
	 * @return void
	 */
	public function testARejectedOrWithdrawnDecisionGoesBackToDraft(): void {
		foreach (['rejected', 'withdrawn'] as $status) {
			$this->stored = self::raised();
			$this->recorder()->record(conclusion: self::conclusion($status));
			$written = $this->writes[array_key_last($this->writes)]['changes'];

			$this->assertSame('draft', $written['currentStatus'], $status);
			$this->assertSame('draft', $written['status'], $status);
			$this->assertNull($written['decisionRef'], $status);
			$this->assertNull($written['approvedBy'], $status);
		}
	}//end testARejectedOrWithdrawnDecisionGoesBackToDraft()

	/**
	 * Nothing moves for another schema, no record, a decision not awaiting, another decision, or no configuration.
	 *
	 * @return void
	 */
	public function testNothingElseMoves(): void {
		$this->stored = self::raised();
		$this->recorder()->record(conclusion: self::conclusion('approved', 'caseDecision'));
		$this->stored = null;
		$this->recorder()->record(conclusion: self::conclusion('approved'));
		$this->stored = ['currentStatus' => 'published', 'decisionRef' => 'ref-1'];
		$this->recorder()->record(conclusion: self::conclusion('approved'));
		$this->stored = ['status' => 'draft', 'decisionRef' => 'ref-1'];
		$this->recorder()->record(conclusion: self::conclusion('approved'));
		$this->stored = ['decisionRef' => 'ref-2', 'currentStatus' => 'awaiting-decidesk'];
		$this->recorder()->record(conclusion: self::conclusion('approved'));
		$this->stored = self::raised();
		$this->recorder(config: [])->record(conclusion: self::conclusion('approved', ''));
		$this->assertSame([], $this->writes);
	}//end testNothingElseMoves()

	/**
	 * Nothing moves without the object service, the register or the schema, or for a conclusion without its ids.
	 *
	 * @return void
	 */
	public function testNothingMovesWithAPartOfTheSetUpOrTheConclusionMissing(): void {
		$this->stored = self::raised();
		$this->recorder(objectService: null)->record(conclusion: self::conclusion('approved'));
		$this->recorder(config: ['objection_decision_schema' => 'dec'])->record(conclusion: self::conclusion('approved'));
		$this->recorder(config: ['register' => 'reg'])->record(conclusion: self::conclusion('approved', ''));
		$this->recorder()->record(conclusion: array_merge(self::conclusion('approved'), ['subjectId' => '']));
		$this->recorder()->record(conclusion: array_merge(self::conclusion('approved'), ['decisionId' => '']));
		$this->assertSame([], $this->writes);

		$this->recorder()->record(conclusion: self::conclusion('approved'));
		$this->assertCount(1, $this->writes, 'The full set-up does move it.');
	}//end testNothingMovesWithAPartOfTheSetUpOrTheConclusionMissing()

	/**
	 * A failed write is logged and does not throw; the listener goes on.
	 *
	 * @return void
	 */
	public function testAFailedWriteDoesNotThrow(): void {
		$this->writeFails = true;

		$this->stored = self::raised();
		$this->recorder()->record(conclusion: self::conclusion('approved'));
		$this->assertSame([], $this->writes);
	}//end testAFailedWriteDoesNotThrow()
}//end class
