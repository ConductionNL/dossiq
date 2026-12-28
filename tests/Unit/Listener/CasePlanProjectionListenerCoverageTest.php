<?php

/**
 * CasePlanProjectionListener unplanned-case warning test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CasePlanProjectionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\CasePlanProjectionListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A CMMN case that started without a plan is reported.
 */
#[CoversClass(\OCA\Dossiq\Listener\CasePlanProjectionListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\ReceiptMoment::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class CasePlanProjectionListenerCoverageTest extends TestCase {

	/**
	 * An unplanned case for any reason but BPMN management is warned about with that reason.
	 *
	 * @return void
	 */
	public function testAnUnplannedCaseIsWarnedAbout(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('c1');
		$entity->setObject(['id' => 'c1', 'caseType' => 'ct-1']);
		$projection = $this->createMock(originalClassName: CasePlanProjectionServiceInterface::class);
		$projection->method('projectForCase')->with('c1', 'ct-1')->willReturn(['projected' => false, 'reason' => 'case_model_missing']);
		$resolver = $this->createMock(originalClassName: ObjectSchemaSlugResolverInterface::class);
		$resolver->method('resolveFromPayload')->willReturn('case');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq case plan: a new case started without an OpenRegister case plan',
			['case' => 'c1', 'caseType' => 'ct-1', 'reason' => 'case_model_missing']
		);

		$listener = new CasePlanProjectionListener(projection: $projection, slugResolver: $resolver, logger: $logger);
		$listener->handle(event: new ObjectCreatedEvent($entity));
	}//end testAnUnplannedCaseIsWarnedAbout()
}//end class
