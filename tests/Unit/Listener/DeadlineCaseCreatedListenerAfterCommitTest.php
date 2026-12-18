<?php

/**
 * Tests that a new case's terms are bound once the case's own write has committed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Listener\DeadlineCaseCreatedListener;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\CaseTypeSlugResolver;
use OCA\Dossiq\Service\ObjectSchemaSlugResolver;
use OCA\Dossiq\Service\Support\AfterCommit;
use OCA\Dossiq\Service\TermService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The binding writes the term instance and its start event; it waits for the case's commit.
 */
class DeadlineCaseCreatedListenerAfterCommitTest extends TestCase {

	/**
	 * The cases a term instance was created for.
	 *
	 * @var array<int, string>
	 */
	private array $bound = [];

	/**
	 * An after-commit runner that holds the work until the test commits.
	 *
	 * @return AfterCommit&object{held: array<int, callable>}
	 */
	private static function holding(): AfterCommit {
		return new class extends AfterCommit {
			/**
			 * The work waiting for the commit.
			 *
			 * @var array<int, callable>
			 */
			public array $held = [];

			/**
			 * Hold the work.
			 *
			 * @param callable $work The work.
			 *
			 * @return void
			 */
			public function run(callable $work): void {
				$this->held[] = $work;
			}

			/**
			 * Run what was held, as the commit does.
			 *
			 * @return void
			 */
			public function commit(): void {
				foreach ($this->held as $work) {
					$work();
				}

				$this->held = [];
			}
		};
	}//end holding()

	/**
	 * The listener over a term service that records what it binds.
	 *
	 * @param AfterCommit                  $afterCommit The after-commit runner.
	 * @param TermResolutionInterface|null $resolution  The term resolution.
	 * @param LoggerInterface|null         $logger      The logger.
	 *
	 * @return DeadlineCaseCreatedListener The subject.
	 */
	private function listener(AfterCommit $afterCommit, ?TermResolutionInterface $resolution = null, ?LoggerInterface $logger = null): DeadlineCaseCreatedListener {
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('createTermijnInstance')->willReturnCallback(
			function (string $caseId, string $caseType, ?DateTimeImmutable $start = null): array {
				$this->bound[] = $caseId;
				return ['id' => 't1'];
			}
		);

		$schemaSlugs = $this->createMock(originalClassName: ObjectSchemaSlugResolver::class);
		$schemaSlugs->method('resolveFromPayload')->willReturn('case');
		$caseTypeSlugs = $this->createMock(originalClassName: CaseTypeSlugResolver::class);
		$caseTypeSlugs->method('toSlug')->willReturn('omgevingsvergunning');

		return new DeadlineCaseCreatedListener(
			termService: $terms,
			slugResolver: $schemaSlugs,
			caseTypeSlugs: $caseTypeSlugs,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			caseTerms: $this->createMock(originalClassName: CaseTermsService::class),
			resolution: $resolution,
			afterCommit: $afterCommit,
		);
	}//end listener()

	/**
	 * A created case event.
	 *
	 * @return ObjectCreatedEvent The event.
	 */
	private static function created(): ObjectCreatedEvent {
		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$entity->setSchema('case');
		$entity->setObject(['caseType' => 'ct-uuid', 'title' => 'A case']);

		return new ObjectCreatedEvent($entity);
	}//end created()

	/**
	 * Nothing is bound inside the case's write; the commit binds it once.
	 *
	 * @return void
	 */
	public function testTheTermIsBoundOnceTheCaseIsCommitted(): void {
		$afterCommit = self::holding();
		$listener    = $this->listener(afterCommit: $afterCommit);

		$listener->handle(self::created());
		$this->assertSame(expected: [], actual: $this->bound);
		$this->assertCount(expectedCount: 1, haystack: $afterCommit->held);

		$afterCommit->commit();
		$this->assertSame(expected: ['case-1'], actual: $this->bound);
	}//end testTheTermIsBoundOnceTheCaseIsCommitted()

	/**
	 * A save that is not a case hands nothing to the commit.
	 *
	 * @return void
	 */
	public function testAnotherObjectHandsNothingOn(): void {
		$afterCommit = self::holding();
		$listener    = $this->listener(afterCommit: $afterCommit);

		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$entity->setSchema('case');
		$entity->setObject(['title' => 'No case type']);
		$listener->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: [], actual: $afterCommit->held);
	}//end testAnotherObjectHandsNothingOn()

	/**
	 * A failure after the commit is logged, not thrown: the case is already stored.
	 *
	 * @return void
	 */
	public function testAFailureAfterTheCommitIsLoggedNotThrown(): void {
		$resolution = $this->createMock(originalClassName: TermResolutionInterface::class);
		$resolution->method('resolve')->willThrowException(new RuntimeException('store down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with($this->stringContains('could not be bound'), $this->callback(static fn (array $context): bool => $context['case'] === 'case-1'));

		$afterCommit = self::holding();
		$this->listener(afterCommit: $afterCommit, resolution: $resolution, logger: $logger)->handle(self::created());
		$afterCommit->commit();

		$this->assertSame(expected: [], actual: $this->bound);
	}//end testAFailureAfterTheCommitIsLoggedNotThrown()

	/**
	 * Outside a write transaction the work runs at once, as before.
	 *
	 * @return void
	 */
	public function testOutsideATransactionTheWorkRunsAtOnce(): void {
		$ran = false;
		(new AfterCommit())->run(
			static function () use (&$ran): void {
				$ran = true;
			}
		);

		$this->assertTrue($ran);
	}//end testOutsideATransactionTheWorkRunsAtOnce()
}//end class
