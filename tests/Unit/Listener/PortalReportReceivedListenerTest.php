<?php

/**
 * A report the portal stores opens its case; any other object opens nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Listener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\PortalReportReceivedListener;
use OCA\Dossiq\Service\Intake\PortalReportCase;
use OCA\Dossiq\Service\ObjectSchemaSlugResolver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\PortalReportReceivedListener::class)]
class PortalReportReceivedListenerTest extends TestCase {

	/**
	 * The opener, to see which reports reach it.
	 * @var PortalReportCase&MockObject
	 */
	private PortalReportCase&MockObject $opener;

	/**
	 * The logger, to see a failure told.
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The listener under test.
	 * @var PortalReportReceivedListener
	 */
	private PortalReportReceivedListener $listener;

	/**
	 * A listener whose resolver reads the schema slug from `@self`.
	 * @return void
	 */
	protected function setUp(): void {
		$this->opener = $this->createMock(originalClassName: PortalReportCase::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$resolver = $this->createMock(originalClassName: ObjectSchemaSlugResolver::class);
		$resolver->method('resolveFromPayload')->willReturnCallback(
			static fn (array $payload): string => (string)($payload['@self']['schema'] ?? '')
		);

		$this->listener = new PortalReportReceivedListener(reportCase: $this->opener, slugResolver: $resolver, logger: $this->logger);
	}//end setUp()

	/**
	 * A created report reaches the opener with its id.
	 * @return void
	 */
	public function testACreatedReportOpensItsCase(): void {
		$this->opener->expects(self::once())->method('open')->with(
			self::callback(callback: static fn (array $report): bool => $report['id'] === 'report-1' && $report['caseType'] === 'type-report')
		)->willReturn('case-1');

		$this->listener->handle(new ObjectCreatedEvent($this->entity(record: ['caseType' => 'type-report'], schema: 'portalReport')));
	}//end testACreatedReportOpensItsCase()

	/**
	 * Any other object, or another event, opens nothing.
	 * @return void
	 */
	public function testAnyOtherObjectOpensNothing(): void {
		$this->opener->expects(self::never())->method('open');

		$this->listener->handle(new ObjectCreatedEvent($this->entity(record: ['caseType' => 'type-report'], schema: 'case')));
		$this->listener->handle(new Event());
	}//end testAnyOtherObjectOpensNothing()

	/**
	 * A failure to open is logged and never thrown into the portal's request.
	 * @return void
	 */
	public function testAFailureIsLoggedNotThrown(): void {
		$this->opener->method('open')->willThrowException(new RuntimeException('down'));
		$this->logger->expects(self::once())->method('error');

		$this->listener->handle(new ObjectCreatedEvent($this->entity(record: ['caseType' => 'type-report'], schema: 'portalReport')));
	}//end testAFailureIsLoggedNotThrown()

	/**
	 * An entity whose payload is this record in this schema.
	 * @param array<string, mixed> $record The fields.
	 * @param string               $schema The schema slug.
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $record, string $schema): ObjectEntity {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(array_merge(['@self' => ['id' => 'report-1', 'schema' => $schema]], $record));

		return $entity;
	}//end entity()
}//end class
