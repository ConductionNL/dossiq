<?php

/**
 * A confirmed contract notice keeps the tender's watched facts as published
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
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
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Listener\PublishedTenderFactsRecorder::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
class PublishedTenderFactsRecorderTest extends TestCase {

	/**
	 * The tender case.
	 */
	private const TENDER = 'd3d3ce16-beec-55ad-a111-8b354098add2';

	/**
	 * The tender as published: CPV code and procedure answered, no threshold.
	 *
	 * @var array<string, mixed>
	 */
	private const TENDER_CASE = [
		'id' => self::TENDER,
		'properties' => [
			['name' => 'cpvCodes', 'value' => '72200000'],
			['name' => 'procedureSoort', 'value' => 'Europees openbaar, diensten'],
			['name' => 'sluiting', 'value' => '2026-10-13'],
		],
	];

	/**
	 * Reads the tender.
	 *
	 * @var CaseObjectReaderInterface&MockObject
	 */
	private CaseObjectReaderInterface&MockObject $cases;

	/**
	 * Set up the case reader.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->cases = $this->createMock(CaseObjectReaderInterface::class);
	}//end setUp()

	/**
	 * The recorder, with the notice schema configured and three rules active.
	 *
	 * @return PublishedTenderFactsRecorder
	 */
	private function recorder(): PublishedTenderFactsRecorder {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'publication_notice_schema' ? 'notice-schema-id' : '')
		);

		$rules = $this->createMock(MaterialChangeRules::class);
		$rules->method('activeFields')->willReturn(['cpvCodes' => 'CPV-code', 'procedureSoort' => 'Procedure', 'drempel' => 'Drempel']);

		return new PublishedTenderFactsRecorder(
			settingsService: $settings,
			cases: $this->cases,
			rules: $rules,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end recorder()

	/**
	 * A notice of the tender.
	 *
	 * @param array<string, mixed> $fields   Its fields.
	 * @param string               $schemaId The schema it is saved in.
	 *
	 * @return ObjectEntity
	 */
	private function notice(array $fields, string $schemaId = 'notice-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject(array_merge(['tender' => self::TENDER, 'noticeType' => 'aankondiging', 'targetPlatform' => 'ted-ojeu'], $fields));
		$entity->setSchema($schemaId);

		return $entity;
	}//end notice()

	/**
	 * The values written on the notice after an update from one state to another.
	 *
	 * @param array<string, mixed> $before The notice before the save.
	 * @param array<string, mixed> $after  The notice as it is saved.
	 *
	 * @return mixed The publishedValues field, or null.
	 */
	private function update(array $before, array $after): mixed {
		$new = $this->notice(fields: $after);
		$this->recorder()->handle(new ObjectUpdatingEvent($new, $this->notice(fields: $before)));

		return ($new->getObject()[PublishedTenderFactsRecorder::PUBLISHED_VALUES] ?? null);
	}//end update()

	/**
	 * Confirming a contract notice records each watched field with its label; an unanswered one as null.
	 *
	 * @return void
	 */
	public function testConfirmingRecordsTheWatchedFields(): void {
		$this->cases->method('fetchCaseById')->with(self::TENDER)->willReturn(self::TENDER_CASE);

		$this->assertSame(
			[
				'cpvCodes' => ['label' => 'CPV-code', 'value' => '72200000'],
				'procedureSoort' => ['label' => 'Procedure', 'value' => 'Europees openbaar, diensten'],
				'drempel' => ['label' => 'Drempel', 'value' => null],
			],
			$this->update(before: ['state' => 'submitted'], after: ['state' => 'confirmed'])
		);
	}//end testConfirmingRecordsTheWatchedFields()

	/**
	 * A corrigendum created as confirmed records them too.
	 *
	 * @return void
	 */
	public function testACorrigendumCreatedConfirmedRecordsThem(): void {
		$this->cases->method('fetchCaseById')->willReturn(self::TENDER_CASE);
		$notice = $this->notice(fields: ['noticeType' => 'rectificatie', 'state' => 'confirmed']);
		$this->recorder()->handle(new ObjectCreatingEvent($notice));

		$this->assertSame('72200000', $notice->getObject()['publishedValues']['cpvCodes']['value']);
	}//end testACorrigendumCreatedConfirmedRecordsThem()

	/**
	 * A re-save of a confirmed notice, another notice type, another state or another schema records nothing.
	 *
	 * @return void
	 */
	public function testOnlyTheMomentOfConfirmingCounts(): void {
		$this->cases->expects($this->never())->method('fetchCaseById');

		$this->assertNull($this->update(before: ['state' => 'confirmed'], after: ['state' => 'confirmed']));
		$this->assertNull($this->update(before: ['state' => 'draft'], after: ['state' => 'submitted']));
		$this->assertNull($this->update(before: ['state' => 'submitted', 'noticeType' => 'gunningsbericht'], after: ['state' => 'confirmed', 'noticeType' => 'gunningsbericht']));

		$bid = $this->notice(fields: ['state' => 'confirmed'], schemaId: 'bid-schema-id');
		$this->recorder()->handle(new ObjectCreatingEvent($bid));
		$this->assertArrayNotHasKey('publishedValues', $bid->getObject());
	}//end testOnlyTheMomentOfConfirmingCounts()

	/**
	 * Values a notice already carries are kept.
	 *
	 * @return void
	 */
	public function testValuesTheNoticeCarriesAreKept(): void {
		$this->cases->expects($this->never())->method('fetchCaseById');
		$given = ['cpvCodes' => ['label' => 'CPV-code', 'value' => '77310000']];

		$this->assertSame($given, $this->update(before: ['state' => 'submitted'], after: ['state' => 'confirmed', 'publishedValues' => $given]));
	}//end testValuesTheNoticeCarriesAreKept()

	/**
	 * A tender that cannot be read leaves the notice as it is: the confirmation is not refused.
	 *
	 * @return void
	 */
	public function testAnUnreadableTenderLeavesTheNoticeAlone(): void {
		$this->cases->method('fetchCaseById')->willReturn(null);

		$this->assertNull($this->update(before: ['state' => 'submitted'], after: ['state' => 'confirmed']));
	}//end testAnUnreadableTenderLeavesTheNoticeAlone()

	/**
	 * A field the case holds at the top level is read when it is no answered property.
	 *
	 * @return void
	 */
	public function testSnapshotFallsBackToTopLevelFields(): void {
		$this->assertSame(
			['title' => ['label' => 'Titel', 'value' => 'Groenonderhoud']],
			PublishedTenderFactsRecorder::snapshot(tender: ['title' => 'Groenonderhoud', 'properties' => []], fields: ['title' => 'Titel'])
		);
	}//end testSnapshotFallsBackToTopLevelFields()
}//end class
