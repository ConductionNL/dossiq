<?php

/**
 * PublishedTenderFactsRecorder edge-event tests.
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
 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\PublishedTenderFactsRecorder;
use OCA\Dossiq\Service\Publication\MaterialChangeRules;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\PublishedTenderFactsRecorder::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
class PublishedTenderFactsRecorderCoverageTest extends TestCase {

	/**
	 * The case reader.
	 *
	 * @var CaseObjectReaderInterface&MockObject
	 */
	private CaseObjectReaderInterface&MockObject $cases;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The recorder under test.
	 *
	 * @var PublishedTenderFactsRecorder
	 */
	private PublishedTenderFactsRecorder $recorder;

	/**
	 * Builds the recorder with the notice schema configured and one rule active.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnMap([['publication_notice_schema', '', 'notice-schema-id']]);
		$rules = $this->createMock(originalClassName: MaterialChangeRules::class);
		$rules->method('activeFields')->willReturn(['cpvCodes' => 'CPV-code']);
		$this->cases    = $this->createMock(originalClassName: CaseObjectReaderInterface::class);
		$this->logger   = $this->createMock(originalClassName: LoggerInterface::class);
		$this->recorder = new PublishedTenderFactsRecorder(settingsService: $settings, cases: $this->cases, rules: $rules, logger: $this->logger);
	}//end setUp()

	/**
	 * An event that carries no object is ignored.
	 *
	 * @return void
	 */
	public function testOtherEventIsIgnored(): void {
		$this->cases->expects($this->never())->method('fetchCaseById');
		$this->logger->expects($this->never())->method('debug');

		$this->recorder->handle(event: new Event());
	}//end testOtherEventIsIgnored()

	/**
	 * A notice whose payload cannot be read is left alone, with a debug line.
	 *
	 * @return void
	 */
	public function testUnreadableNoticeIsLeftAlone(): void {
		$entity = new class extends ObjectEntity {
			/**
			 * Fails.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function jsonSerialize(): array {
				throw new RuntimeException('corrupt');
			}//end jsonSerialize()
		};
		$entity->setSchema('notice-schema-id');
		$this->cases->expects($this->never())->method('fetchCaseById');
		$this->logger->expects($this->once())->method('debug')
			->with('Dossiq: published tender facts could not read the notice: corrupt');

		$this->recorder->handle(event: new ObjectUpdatingEvent($entity));
	}//end testUnreadableNoticeIsLeftAlone()

	/**
	 * An update without the stored notice is read as a first save, so a confirmed notice records the facts.
	 *
	 * @return void
	 */
	public function testUpdateWithoutOldObjectRecords(): void {
		$entity = new ObjectEntity();
		$entity->setSchema('notice-schema-id');
		$entity->setObject(['tender' => 'tender-1', 'noticeType' => 'aankondiging', 'state' => 'confirmed']);
		$this->cases->expects($this->once())->method('fetchCaseById')->with('tender-1')->willReturn(['cpvCodes' => ['45000000']]);

		$this->recorder->handle(event: new ObjectUpdatingEvent($entity));

		$this->assertSame(
			expected: ['cpvCodes' => ['label' => 'CPV-code', 'value' => ['45000000']]],
			actual: $entity->getObject()[PublishedTenderFactsRecorder::PUBLISHED_VALUES]
		);
	}//end testUpdateWithoutOldObjectRecords()
}//end class
