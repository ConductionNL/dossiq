<?php

/**
 * Dossiq ConsultationRecordsTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Obligations\ObligationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The consultation records hand out exactly the collaborators they were given.
 */
#[CoversClass(ConsultationRecords::class)]
final class ConsultationRecordsTest extends TestCase {

	/**
	 * Every collaborator is the instance passed in, the task store included.
	 *
	 * @return void
	 */
	public function testItHoldsTheCollaboratorsItWasGiven(): void {
		$repository  = $this->createMock(originalClassName: ConsultationRepository::class);
		$graph       = $this->createMock(originalClassName: ConsultationDependencyGraph::class);
		$obligations = $this->createMock(originalClassName: ObligationService::class);
		$taskStore   = $this->createMock(originalClassName: AdviceTaskStore::class);

		$records = new ConsultationRecords(
			repository: $repository,
			dependencyGraph: $graph,
			obligations: $obligations,
			taskStore: $taskStore
		);

		$this->assertSame(expected: $repository, actual: $records->repository);
		$this->assertSame(expected: $graph, actual: $records->dependencyGraph);
		$this->assertSame(expected: $obligations, actual: $records->obligations);
		$this->assertSame(expected: $taskStore, actual: $records->taskStore);
	}//end testItHoldsTheCollaboratorsItWasGiven()

	/**
	 * Without the advice task store the records still build, with no store to write tasks to.
	 *
	 * @return void
	 */
	public function testTheTaskStoreIsOptional(): void {
		$records = new ConsultationRecords(
			repository: $this->createMock(originalClassName: ConsultationRepository::class),
			dependencyGraph: $this->createMock(originalClassName: ConsultationDependencyGraph::class),
			obligations: $this->createMock(originalClassName: ObligationService::class)
		);

		$this->assertNull(actual: $records->taskStore);
	}//end testTheTaskStoreIsOptional()
}//end class
