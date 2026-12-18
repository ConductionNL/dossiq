<?php

/**
 * Tests that a new case's custody chain starts once the case's own write has committed.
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseCustodyChainInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\CustodyCaseCreatedListener;
use OCA\Dossiq\Service\Support\AfterCommit;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The opening holding is a write of its own; it waits for the case's commit.
 */
class CustodyCaseCreatedListenerAfterCommitTest extends TestCase {

	/**
	 * Nothing is written inside the case's write; the commit starts the chain once.
	 *
	 * @return void
	 */
	public function testTheChainStartsOnceTheCaseIsCommitted(): void {
		$begun   = [];
		$custody = $this->createMock(originalClassName: CaseCustodyChainInterface::class);
		$custody->method('begin')->willReturnCallback(
			static function (string $caseId, string $organisationUnit, string $handler, string $from, string $reason, string $movedBy) use (&$begun): ?array {
				$begun[] = [$caseId, $handler, $reason];
				return [];
			}
		);
		$slugs = $this->createMock(originalClassName: ObjectSchemaSlugResolverInterface::class);
		$slugs->method('resolveFromPayload')->willReturn('case');

		$afterCommit = new class extends AfterCommit {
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
		};

		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$entity->setSchema('case');
		$entity->setObject(['title' => 'A case', 'assignee' => 'alice']);

		$listener = new CustodyCaseCreatedListener(
			custody: $custody,
			slugResolver: $slugs,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			afterCommit: $afterCommit,
		);
		$listener->handle(new ObjectCreatedEvent($entity));

		$this->assertSame(expected: [], actual: $begun);
		$this->assertCount(expectedCount: 1, haystack: $afterCommit->held);

		($afterCommit->held[0])();
		$this->assertSame(expected: [['case-1', 'alice', CustodyCaseCreatedListener::REASON]], actual: $begun);
	}//end testTheChainStartsOnceTheCaseIsCommitted()
}//end class
