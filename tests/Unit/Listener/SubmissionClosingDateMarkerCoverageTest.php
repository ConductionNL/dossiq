<?php

/**
 * SubmissionClosingDateMarker unreadable payload and property tests.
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
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\SubmissionClosingDateMarker;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A payload that cannot be read is let through; properties without the closing day mark nothing.
 */
#[CoversClass(\OCA\Dossiq\Listener\SubmissionClosingDateMarker::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Support\CaseFieldValue::class)]
class SubmissionClosingDateMarkerCoverageTest extends TestCase {

	/**
	 * The case reader.
	 *
	 * @var CaseObjectReaderInterface&MockObject
	 */
	private CaseObjectReaderInterface $cases;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The dates.
	 *
	 * @var CaseDateNormaliserInterface&MockObject
	 */
	private CaseDateNormaliserInterface $dates;

	/**
	 * The marker under test.
	 *
	 * @return SubmissionClosingDateMarker
	 */
	private function marker(): SubmissionClosingDateMarker {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnMap([['bid_schema', 'bid-schema-id']]);

		return new SubmissionClosingDateMarker(settingsService: $settings, cases: $this->cases, dates: $this->dates, logger: $this->logger);
	}//end marker()

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cases = $this->createMock(originalClassName: CaseObjectReaderInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->dates = $this->createMock(originalClassName: CaseDateNormaliserInterface::class);
	}//end setUp()

	/**
	 * An unreadable payload is logged at debug level and no case is read.
	 *
	 * @return void
	 */
	public function testAnUnreadablePayloadIsLetThrough(): void {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willThrowException(new RuntimeException('corrupt bid'));
		$this->cases->expects($this->never())->method('fetchCaseById');
		$this->logger->expects($this->once())
			->method('debug')
			->with('Dossiq: submission closing date check could not read the payload: corrupt bid');

		$event = new ObjectCreatingEvent($entity);
		$this->marker()->handle(event: $event);

		$this->assertFalse(condition: $event->isPropagationStopped());
	}//end testAnUnreadablePayloadIsLetThrough()

	/**
	 * A tender whose properties do not name the closing day has none, and the bid is not marked.
	 *
	 * @return void
	 */
	public function testPropertiesWithoutTheClosingDayMarkNothing(): void {
		$tender = ['id' => 'tender-1', 'properties' => ['stray', ['name' => 'other', 'value' => 'x']]];
		$this->cases->method('fetchCaseById')->with('tender-1')->willReturn($tender);
		$this->dates->expects($this->once())->method('toCalendarDateOrNull')->with(null)->willReturn(null);
		$bid = new ObjectEntity();
		$bid->setObject(['tender' => 'tender-1', 'submittedAt' => '2030-01-01']);
		$bid->setSchema('bid-schema-id');

		$this->marker()->handle(event: new ObjectCreatingEvent($bid));

		$this->assertArrayNotHasKey(key: SubmissionClosingDateMarker::TIMELINESS, array: $bid->getObject());
	}//end testPropertiesWithoutTheClosingDayMarkNothing()
}//end class
