<?php

/**
 * Unit tests for DossierRecords: the joins and informatieobject records of a case dossier.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use InvalidArgumentException;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\CaseDocuments\DossierRecords;
use OCA\Dossiq\Tests\Support\FloorAskingRegister;
use OCA\Dossiq\Tests\Support\LifecycleRegister;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The dossier of a case in the register, through DossierRecords.
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DossierRecordsTest extends TestCase {

	private const CONFIG = [
		'register' => 'dossiq',
		'dossier_zaakinformatieobject_schema' => 'zio',
		'dossier_informatieobject_schema' => 'io',
		'dossier_informatieobjecttype_schema' => 'iot',
	];

	/**
	 * The register the dossier is stored in.
	 *
	 * @var LifecycleRegister
	 */
	private LifecycleRegister $register;

	/**
	 * A fresh register per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->register = new LifecycleRegister();
	}//end setUp()

	/**
	 * Records over the register.
	 *
	 * @param array<string, string> $config        The configuration values.
	 * @param bool                  $withOr        Whether OpenRegister is available.
	 * @param object|null           $objectService The object service, the register when left out.
	 *
	 * @return DossierRecords The records.
	 */
	private function records(array $config = self::CONFIG, bool $withOr = true, ?object $objectService = null): DossierRecords {
		if ($objectService === null && $withOr === true) {
			$objectService = $this->register;
		}

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new DossierRecords(settingsService: $settings);
	}//end records()

	/**
	 * Linking twice creates one join; the second answers the first.
	 *
	 * @return void
	 */
	public function testLinkingTwiceCreatesOneJoin(): void {
		$first = $this->records()->link(caseId: 'case-1', infoObjectId: 'doc-1');
		$second = $this->records()->link(caseId: 'case-1', infoObjectId: 'doc-1');

		$this->assertFalse(condition: $first['duplicated']);
		$this->assertNotSame(expected: '', actual: $first['id']);
		$this->assertTrue(condition: $second['duplicated']);
		$this->assertSame(expected: $first['id'], actual: $second['id']);
		$this->assertCount(expectedCount: 1, haystack: $this->register->all('zio'));
		$this->assertSame(expected: 'doc-1', actual: array_values($this->register->all('zio'))[0]['informatieobject']);
	}//end testLinkingTwiceCreatesOneJoin()

	/**
	 * Unlinking removes the joins and keeps the document.
	 *
	 * @return void
	 */
	public function testUnlinkingRemovesTheJoinsOnly(): void {
		$this->register->seed(schema: 'zio', uuid: 'j-1', row: ['case' => 'case-1', 'informatieobject' => 'doc-1']);
		$this->register->seed(schema: 'io', uuid: 'doc-1', row: ['title' => 'Brief']);

		$this->assertTrue(condition: $this->records()->unlink(caseId: 'case-1', infoObjectId: 'doc-1'));
		$this->assertSame(expected: [], actual: $this->register->all('zio'));
		$this->assertSame(expected: 'Brief', actual: $this->register->row('io', 'doc-1')['title']);
		$this->assertFalse(condition: $this->records()->unlink(caseId: 'case-1', infoObjectId: 'doc-1'));
	}//end testUnlinkingRemovesTheJoinsOnly()

	/**
	 * Unlinking reads every join of the pair, not only the first one found.
	 *
	 * @return void
	 */
	public function testUnlinkingRemovesEveryJoinOfThePair(): void {
		$this->register->seed(schema: 'zio', uuid: 'j-1', row: ['case' => 'case-1', 'informatieobject' => 'doc-1']);
		$this->register->seed(schema: 'zio', uuid: 'j-2', row: ['case' => 'case-1', 'informatieobject' => 'doc-1']);
		$this->register->seed(schema: 'zio', uuid: 'j-3', row: ['case' => 'case-1', 'informatieobject' => 'doc-1']);

		$this->assertTrue(condition: $this->records()->unlink(caseId: 'case-1', infoObjectId: 'doc-1'));
		$this->assertSame(expected: [], actual: $this->register->all('zio'));
	}//end testUnlinkingRemovesEveryJoinOfThePair()

	/**
	 * A document joined to two cases loses only the join to the case it is unlinked from.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#req-zak-001c-unlink-preserves-informatieobject
	 *
	 * @return void
	 */
	public function testUnlinkingFromOneCaseKeepsTheDocumentAndTheOtherJoin(): void {
		$this->register->seed(schema: 'zio', uuid: 'j-a', row: ['case' => 'case-a', 'informatieobject' => 'doc-1']);
		$this->register->seed(schema: 'zio', uuid: 'j-b', row: ['case' => 'case-b', 'informatieobject' => 'doc-1']);
		$document = ['title' => 'Besluit', 'fileId' => 42, 'folder' => 'case-a'];
		$this->register->seed(schema: 'io', uuid: 'doc-1', row: $document);

		$this->assertTrue(condition: $this->records()->unlink(caseId: 'case-b', infoObjectId: 'doc-1'));

		$joins = array_values($this->register->all('zio'));
		$this->assertCount(expectedCount: 1, haystack: $joins);
		$this->assertSame(expected: 'case-a', actual: $joins[0]['case']);
		$this->assertSame(expected: 'doc-1', actual: $joins[0]['informatieobject']);
		foreach ($document as $key => $value) {
			$this->assertSame(expected: $value, actual: $this->register->row('io', 'doc-1')[$key], message: $key);
		}
	}//end testUnlinkingFromOneCaseKeepsTheDocumentAndTheOtherJoin()

	/**
	 * A join row without an id cannot be deleted, so unlinking it removes nothing.
	 *
	 * @return void
	 */
	public function testAJoinWithoutAnIdIsNotUnlinked(): void {
		$this->register->seed(schema: 'zio', uuid: '', row: ['case' => 'case-1', 'informatieobject' => 'doc-1']);

		$this->assertFalse(condition: $this->records()->unlink(caseId: 'case-1', infoObjectId: 'doc-1'));
		$this->assertSame(expected: [], actual: $this->register->deletes);
		$this->assertCount(expectedCount: 1, haystack: $this->register->all('zio'));
	}//end testAJoinWithoutAnIdIsNotUnlinked()

	/**
	 * A case whose joins name no document has no documents, not every document in the register.
	 *
	 * @return void
	 */
	public function testJoinsWithoutADocumentReadNoDocuments(): void {
		$this->register->seed(schema: 'zio', uuid: 'j-1', row: ['case' => 'case-1']);
		$this->register->seed(schema: 'io', uuid: 'doc-1', row: ['title' => 'Brief']);

		$this->assertSame(expected: [], actual: $this->records()->documentsOf(caseId: 'case-1'));
		$this->assertSame(expected: [], actual: $this->records()->documentsOf(caseId: 'case-without-joins'));
	}//end testJoinsWithoutADocumentReadNoDocuments()

	/**
	 * The documents of a case are the ones its joins point at that resolve.
	 *
	 * @return void
	 */
	public function testTheDocumentsOfACaseAreItsResolvedJoins(): void {
		$this->register->seed(schema: 'zio', uuid: 'j-1', row: ['case' => 'case-1', 'informatieobject' => 'doc-1']);
		$this->register->seed(schema: 'zio', uuid: 'j-2', row: ['case' => 'case-1', 'informatieobject' => 'doc-gone']);
		$this->register->seed(schema: 'zio', uuid: 'j-3', row: ['case' => 'case-1']);
		$this->register->seed(schema: 'zio', uuid: 'j-4', row: ['case' => 'case-2', 'informatieobject' => 'doc-2']);
		$this->register->seed(schema: 'io', uuid: 'doc-1', row: ['title' => 'Brief']);
		$this->register->seed(schema: 'io', uuid: 'doc-2', row: ['title' => 'Ander']);

		$documents = $this->records()->documentsOf(caseId: 'case-1');

		$this->assertSame(expected: ['Brief'], actual: array_column($documents, 'title'));
	}//end testTheDocumentsOfACaseAreItsResolvedJoins()

	/**
	 * A case with forty joins, twelve of them to documents the caller cannot read, lists twenty-eight.
	 *
	 * The register answers only what the caller may read, so the twelve joins resolve to
	 * nothing; the dossier holds the other twenty-eight in one read, with no page of twenty
	 * cutting it short and the total counting what is listed.
	 *
	 * @return void
	 */
	public function testTwelveHiddenDocumentsLeaveTwentyEightNotAPageOfTwenty(): void {
		$this->register->pages = true;
		for ($i = 1; $i <= 40; $i++) {
			$this->register->seed(schema: 'zio', uuid: 'j-'.$i, row: ['case' => 'case-1', 'informatieobject' => 'doc-'.$i]);
			if ($i > 12) {
				$this->register->seed(schema: 'io', uuid: 'doc-'.$i, row: ['title' => 'Stuk '.$i]);
			}
		}

		$documents = $this->records()->documentsOf(caseId: 'case-1');

		$this->assertCount(28, $documents);
		$this->assertSame(expected: 'Stuk 13', actual: $documents[0]['title']);
		$this->assertSame(expected: 'Stuk 40', actual: $documents[27]['title']);
	}//end testTwelveHiddenDocumentsLeaveTwentyEightNotAPageOfTwenty()

	/**
	 * The documents are read in one search and come back in the order of the joins.
	 *
	 * @return void
	 */
	public function testTheDocumentsFollowTheJoinsOrder(): void {
		$this->register->seed(schema: 'zio', uuid: 'j-1', row: ['case' => 'case-1', 'informatieobject' => 'doc-2']);
		$this->register->seed(schema: 'zio', uuid: 'j-2', row: ['case' => 'case-1', 'informatieobject' => 'doc-1']);
		$this->register->seed(schema: 'io', uuid: 'doc-1', row: ['title' => 'Brief']);
		$this->register->seed(schema: 'io', uuid: 'doc-2', row: ['title' => 'Besluit']);
		$this->register->seed(schema: 'io', uuid: 'doc-3', row: ['title' => 'Van een andere zaak']);

		$documents = $this->records()->documentsOf(caseId: 'case-1');

		$this->assertSame(expected: ['Besluit', 'Brief'], actual: array_column($documents, 'title'));
	}//end testTheDocumentsFollowTheJoinsOrder()

	/**
	 * Find and patch read and change one record; both need OpenRegister.
	 *
	 * @return void
	 */
	public function testFindAndPatchOneRecord(): void {
		$this->register->seed(schema: 'io', uuid: 'doc-1', row: ['title' => 'Brief', 'status' => 'draft']);

		$this->records()->patch(infoObjectId: 'doc-1', changes: ['title' => 'Besluit']);

		$this->assertSame(expected: 'Besluit', actual: $this->records()->find(infoObjectId: 'doc-1')['title']);
		$this->assertSame(expected: 'draft', actual: $this->register->row('io', 'doc-1')['status']);
		$this->expectException(exception: RuntimeException::class);
		$this->records(withOr: false)->find(infoObjectId: 'doc-1');
	}//end testFindAndPatchOneRecord()

	/**
	 * A type's default classification is its own valid level, else `intern`.
	 *
	 * @return void
	 */
	public function testTheDefaultClassificationIsTheTypesLevel(): void {
		$this->register->seed(schema: 'iot', uuid: 'type-1', row: ['vertrouwelijkheidaanduiding' => 'vertrouwelijk']);
		$this->register->seed(schema: 'iot', uuid: 'type-2', row: ['vertrouwelijkheidaanduiding' => 'nonsense']);

		$this->assertSame(expected: 'vertrouwelijk', actual: $this->records()->defaultClassification(type: 'type-1'));
		$this->assertSame(expected: 'intern', actual: $this->records()->defaultClassification(type: 'type-2'));
		$this->assertSame(expected: 'intern', actual: $this->records(withOr: false)->defaultClassification(type: 'type-1'));
	}//end testTheDefaultClassificationIsTheTypesLevel()

	/**
	 * An upload takes the type default, and a submitted level is asked of
	 * OpenRegister's floor: refused only on a classification-floor verdict.
	 *
	 * @return void
	 */
	public function testAnUploadMayOnlyTightenTheClassification(): void {
		$floor = new FloorAskingRegister();
		$floor->seed(schema: 'iot', uuid: 'type-1', row: ['vertrouwelijkheidaanduiding' => 'vertrouwelijk']);
		$records = $this->records(objectService: $floor);

		$this->assertSame(expected: 'vertrouwelijk', actual: $records->uploadClassification(type: 'type-1', metadata: []));
		$this->assertSame(expected: [], actual: $floor->asked, message: 'the type default is not asked');
		$this->assertSame(
			expected: 'geheim',
			actual: $records->uploadClassification(type: 'type-1', metadata: ['vertrouwelijkheidaanduiding' => 'geheim'])
		);
		$this->assertSame(
			expected: [[['vertrouwelijkheidaanduiding' => 'geheim', 'informatieobjecttype' => 'type-1'], 'dossiq', 'io']],
			actual: $floor->asked
		);
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Classification may not be less restrictive than the document type default');
		$records->uploadClassification(type: 'type-1', metadata: ['vertrouwelijkheidaanduiding' => 'openbaar']);
	}//end testAnUploadMayOnlyTightenTheClassification()

	/**
	 * Another rule's refusal of the partial sample does not refuse the level.
	 *
	 * @return void
	 */
	public function testOnlyTheFloorVerdictRefusesALevel(): void {
		$floor = new FloorAskingRegister(refusals: [['property' => 'titel', 'message' => 'required', 'rule' => 'required']]);

		$this->assertSame(
			expected: 'intern',
			actual: $this->records(objectService: $floor)->uploadClassification(type: 'type-1', metadata: ['vertrouwelijkheidaanduiding' => 'intern'])
		);
	}//end testOnlyTheFloorVerdictRefusesALevel()

	/**
	 * An OpenRegister without a validate call refuses nothing before the write.
	 *
	 * @return void
	 */
	public function testWithoutAValidateCallNothingIsRefusedBeforeTheWrite(): void {
		$this->assertSame(
			expected: 'openbaar',
			actual: $this->records()->uploadClassification(type: 'type-1', metadata: ['vertrouwelijkheidaanduiding' => 'openbaar'])
		);
	}//end testWithoutAValidateCallNothingIsRefusedBeforeTheWrite()

	/**
	 * The saved uuid is read from an entity, an array id or its `@self`.
	 *
	 * @return void
	 */
	public function testTheSavedUuidIsReadFromEveryShape(): void {
		$entity = new class {
			/**
			 * The entity's uuid.
			 *
			 * @return string The uuid.
			 */
			public function getUuid(): string {
				return 'uuid-entity';
			}
		};

		$this->assertSame(expected: 'uuid-entity', actual: $this->records()->savedUuid(saved: $entity));
		$this->assertSame(expected: 'uuid-row', actual: $this->records()->savedUuid(saved: ['id' => 'uuid-row']));
		$this->assertSame(expected: 'uuid-self', actual: $this->records()->savedUuid(saved: ['@self' => ['id' => 'uuid-self']]));
		$this->assertSame(expected: '', actual: $this->records()->savedUuid(saved: []));
	}//end testTheSavedUuidIsReadFromEveryShape()
}//end class
