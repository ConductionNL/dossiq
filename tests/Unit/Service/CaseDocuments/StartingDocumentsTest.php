<?php

/**
 * Starting Documents Test
 *
 * A document type that names a starting file under the app's shipped settings
 * is offered on its case type's cases; making one files a copy on the case
 * under the type, numbered when the case already holds that name. A path that
 * leaves the settings directory, a missing file or another case type's type is
 * never offered nor filed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\Access\CaseRecordLookup;
use OCA\Dossiq\Service\CaseDocuments\CaseFolderNames;
use OCA\Dossiq\Service\CaseDocuments\HouseStyleSource;
use OCA\Dossiq\Service\CaseDocuments\StartingDocuments;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCP\L10N\IFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\StartingDocuments::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\StartingDocumentStyler::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\HouseStyleColours::class)]
class StartingDocumentsTest extends TestCase {

	private const CASE_ID = 'case-1';

	private const CASE_TYPE = 'type-college';

	private const ADVICE = 'doc-advies';

	private const SHIPPED = 'packages/besluitvorming/documents/Collegeadvies.docx';

	private CaseDocumentsService&MockObject $documents;

	/**
	 * The uploads made, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $uploads = [];

	/**
	 * The documents the case already holds.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $onCase = [];

	/**
	 * The file names in the case's folder, null when the folder cannot be listed.
	 *
	 * @var list<string>|null
	 */
	private ?array $inFolder = [];

	/**
	 * How often the whole dossier was read.
	 *
	 * @var integer
	 */
	private int $dossierReads = 0;

	/**
	 * The house style, null while starting documents do not follow it.
	 *
	 * @var array{name: string, primary: string, logo: string}|null
	 */
	private ?array $house = null;

	/**
	 * The case row the lookup answers.
	 *
	 * @var array<string, mixed>
	 */
	private array $case = ['id' => self::CASE_ID, 'caseType' => self::CASE_TYPE, 'identifier' => '2026-0042'];

	protected function setUp(): void {
		$this->documents = $this->createMock(CaseDocumentsService::class);
		$this->documents->method('getDossierForCase')->willReturnCallback(
			function (): array {
				$this->dossierReads++;
				return ['informatieobjecten' => $this->onCase];
			}
		);
		$this->documents->method('uploadDocument')->willReturnCallback(
			function (string $caseId, string $fileName, string $content, array $metadata): array {
				$this->uploads[] = ['caseId' => $caseId, 'fileName' => $fileName, 'content' => $content, 'metadata' => $metadata];
				return ['id' => 'record-' . count($this->uploads)];
			}
		);
		$this->documents->method('getInformatieobject')->willReturnCallback(
			fn (string $id): array => ['id' => $id, 'fileId' => 700 + (int)substr($id, 7)]
		);
	}//end setUp()

	/**
	 * The service over one case of the College type with these document types.
	 *
	 * @param list<array<string, mixed>> $types The case type's document types.
	 *
	 * @return StartingDocuments
	 */
	private function service(array $types): StartingDocuments {
		$cases = $this->createMock(CaseRecordLookup::class);
		$cases->method('caseRow')->willReturnCallback(fn (): array => $this->case);

		$caseTypes = $this->createMock(CaseTypeStore::class);
		$caseTypes->method('referenceId')->willReturnCallback(fn (mixed $value): string => (string)$value);
		$caseTypes->method('rowId')->willReturnCallback(fn (array $row): string => (string)($row['id'] ?? ''));
		$caseTypes->method('rowsOfType')->willReturnCallback(
			fn (string $schemaKey, string $caseTypeId): array => ($schemaKey === 'document_type_schema' && $caseTypeId === self::CASE_TYPE) ? $types : []
		);

		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('chainFor')->willReturnCallback(
			fn (string $caseTypeId): array => [['id' => $caseTypeId]]
		);

		$l10n = $this->createMock(IFactory::class);
		$l10n->method('findLanguage')->willReturn('nl');

		$folderNames = $this->createMock(CaseFolderNames::class);
		$folderNames->method('namesOf')->willReturnCallback(fn (): ?array => $this->inFolder);

		$houseStyle = $this->createMock(HouseStyleSource::class);
		$houseStyle->method('current')->willReturnCallback(fn (): ?array => $this->house);

		return new StartingDocuments(
			cases: $cases,
			caseTypes: $caseTypes,
			resolver: $resolver,
			documents: $this->documents,
			l10nFactory: $l10n,
			folderNames: $folderNames,
			houseStyle: $houseStyle
		);
	}//end service()

	/**
	 * The College type's advice, with its shipped starting file and a language-map name.
	 *
	 * @param string $startingFile The declared starting file.
	 *
	 * @return array<string, mixed>
	 */
	private static function advice(string $startingFile = self::SHIPPED): array {
		return [
			'id' => self::ADVICE,
			'name' => ['nl' => 'Collegeadvies', 'en' => 'College advice'],
			'description' => ['nl' => 'Het voorstel-/adviesdocument'],
			'startingFile' => $startingFile,
		];
	}//end advice()

	public function testOnlyATypeWithAShippedStartingFileIsOffered(): void {
		$offered = $this->service(types: [
			self::advice(),
			['id' => 'doc-besluit', 'name' => 'Besluitdocument'],
			['id' => 'doc-missing', 'name' => 'Missing', 'startingFile' => 'packages/besluitvorming/documents/none.docx'],
		])->forCase(caseId: self::CASE_ID);

		self::assertSame(
			[['id' => self::ADVICE, 'name' => 'Collegeadvies', 'description' => 'Het voorstel-/adviesdocument']],
			$offered
		);
	}//end testOnlyATypeWithAShippedStartingFileIsOffered()

	public function testAPathOutsideTheShippedSettingsIsNeverOffered(): void {
		$offered = $this->service(types: [
			self::advice(startingFile: '../../appinfo/info.xml'),
			['id' => 'doc-up', 'name' => 'Up', 'startingFile' => '../../../../../../etc/hostname.docx'],
			['id' => 'doc-json', 'name' => 'Json', 'startingFile' => 'packages/besluitvorming/package.json'],
		])->forCase(caseId: self::CASE_ID);

		self::assertSame([], $offered);
	}//end testAPathOutsideTheShippedSettingsIsNeverOffered()

	public function testAnExistingFileOutsideTheShippedSettingsIsNeverOffered(): void {
		$outside = (string)tempnam(sys_get_temp_dir(), 'dq-start');
		rename($outside, $outside . '.docx');
		try {
			$offered = $this->service(types: [
				['id' => 'doc-out', 'name' => 'Out', 'startingFile' => str_repeat('../', 20) . ltrim($outside . '.docx', '/')],
			])->forCase(caseId: self::CASE_ID);
		} finally {
			unlink($outside . '.docx');
		}

		self::assertSame([], $offered);
	}//end testAnExistingFileOutsideTheShippedSettingsIsNeverOffered()

	public function testMakingOneFilesTheStartingFileOnTheCaseUnderItsType(): void {
		$fileId = $this->service(types: [self::advice()])->file(caseId: self::CASE_ID, documentTypeId: self::ADVICE);

		self::assertSame(701, $fileId);
		self::assertCount(1, $this->uploads);
		self::assertSame(self::CASE_ID, $this->uploads[0]['caseId']);
		self::assertSame('Collegeadvies 2026-0042.docx', $this->uploads[0]['fileName']);
		self::assertSame((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/' . self::SHIPPED), $this->uploads[0]['content']);
		self::assertSame(self::ADVICE, $this->uploads[0]['metadata']['informatieobjecttype']);
		self::assertSame('Collegeadvies', $this->uploads[0]['metadata']['title']);
		self::assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $this->uploads[0]['metadata']['format']);
	}//end testMakingOneFilesTheStartingFileOnTheCaseUnderItsType()

	public function testASecondOneIsNumberedRatherThanWrittenOverTheFirst(): void {
		$this->inFolder = ['Collegeadvies 2026-0042.docx', 'collegeadvies 2026-0042 (2).docx'];

		$this->service(types: [self::advice()])->file(caseId: self::CASE_ID, documentTypeId: self::ADVICE);

		self::assertSame('Collegeadvies 2026-0042 (3).docx', $this->uploads[0]['fileName']);
		// The names come from the case's folder; the whole dossier is not read for them.
		self::assertSame(expected: 0, actual: $this->dossierReads);
	}//end testASecondOneIsNumberedRatherThanWrittenOverTheFirst()

	/**
	 * A folder that cannot be listed is not read as an empty one: the dossier's names count.
	 *
	 * @return void
	 */
	public function testAFolderThatCannotBeListedFallsBackToTheDossier(): void {
		$this->inFolder = null;
		$this->onCase = [['fileName' => 'Collegeadvies 2026-0042.docx']];

		$this->service(types: [self::advice()])->file(caseId: self::CASE_ID, documentTypeId: self::ADVICE);

		self::assertSame(expected: 'Collegeadvies 2026-0042 (2).docx', actual: $this->uploads[0]['fileName']);
		self::assertSame(expected: 1, actual: $this->dossierReads);
	}//end testAFolderThatCannotBeListedFallsBackToTheDossier()

	public function testATypeTheCaseTypeDoesNotOfferIsNotFiled(): void {
		$service = $this->service(types: [self::advice()]);

		self::assertSame(0, $service->file(caseId: self::CASE_ID, documentTypeId: 'doc-of-another-type'));
		self::assertSame(0, $service->file(caseId: self::CASE_ID, documentTypeId: ''));
		self::assertSame([], $this->uploads);
	}//end testATypeTheCaseTypeDoesNotOfferIsNotFiled()

	/**
	 * A case without a case type offers no starting document and files none.
	 *
	 * @return void
	 */
	public function testACaseWithoutACaseTypeOffersNothing(): void {
		$this->case = ['id' => self::CASE_ID, 'identifier' => '2026-0042'];
		$service = $this->service(types: [self::advice()]);

		self::assertSame(expected: [], actual: $service->forCase(caseId: self::CASE_ID));
		self::assertSame(expected: 0, actual: $service->file(caseId: self::CASE_ID, documentTypeId: self::ADVICE));
		self::assertSame(expected: [], actual: $this->uploads);
	}//end testACaseWithoutACaseTypeOffersNothing()

	/**
	 * A name of only forbidden characters on a case without a number takes the starting file's own name.
	 *
	 * @return void
	 */
	public function testANameLeftEmptyFallsBackToTheStartingFileName(): void {
		$this->case = ['id' => self::CASE_ID, 'caseType' => self::CASE_TYPE];
		$type = self::advice();
		$type['name'] = '<*>';

		$this->service(types: [$type])->file(caseId: self::CASE_ID, documentTypeId: self::ADVICE);

		self::assertSame(expected: pathinfo(self::SHIPPED, PATHINFO_FILENAME) . '.docx', actual: $this->uploads[0]['fileName']);
		self::assertSame(expected: '<*>', actual: $this->uploads[0]['metadata']['title']);
	}//end testANameLeftEmptyFallsBackToTheStartingFileName()

	public function testTheBesluitvormingPackageOffersTheCollegeadviesOnCollegeBesluit(): void {
		$package = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/packages/besluitvorming/case-type.json'), true);
		$advice = array_values(array_filter($package['documentTypes'], static fn (array $type): bool => $type['name'] === 'Collegeadvies'));

		self::assertCount(1, $advice);
		self::assertSame('b77b9918-c244-5f7e-9de2-6ea34e931fcd', $advice[0]['caseType']);
		self::assertSame(self::SHIPPED, $advice[0]['startingFile']);
		self::assertFileExists(__DIR__ . '/../../../../lib/Settings/' . self::SHIPPED);
	}//end testTheBesluitvormingPackageOffersTheCollegeadviesOnCollegeBesluit()
	public function testASwitchedOnHouseStyleRestylesTheCopyTheTypeDeclares(): void {
		$this->house = ['name' => 'Gemeente Baarn', 'primary' => '1A7ABF', 'logo' => ''];
		$advice = self::advice() + ['startingFileStyle' => ['organisation' => 'Gemeente Zuiddrecht', 'colours' => ['3669A5' => 'primary']]];

		$this->service(types: [$advice])->file(caseId: self::CASE_ID, documentTypeId: self::ADVICE);

		$shipped = (string)file_get_contents(__DIR__ . '/../../../../lib/Settings/' . self::SHIPPED);
		self::assertNotSame($shipped, $this->uploads[0]['content']);
		self::assertSame('PK', substr($this->uploads[0]['content'], 0, 2));
	}//end testASwitchedOnHouseStyleRestylesTheCopyTheTypeDeclares()

	public function testWithoutTheSwitchOrADeclarationTheCopyIsTheShippedFile(): void {
		$shipped = (string)file_get_contents(__DIR__ . '/../../../../lib/Settings/' . self::SHIPPED);
		$declared = self::advice() + ['startingFileStyle' => ['organisation' => 'Gemeente Zuiddrecht']];

		$this->service(types: [$declared])->file(caseId: self::CASE_ID, documentTypeId: self::ADVICE);
		$this->house = ['name' => 'Gemeente Baarn', 'primary' => '1A7ABF', 'logo' => ''];
		$this->service(types: [self::advice()])->file(caseId: self::CASE_ID, documentTypeId: self::ADVICE);

		self::assertSame($shipped, $this->uploads[0]['content']);
		self::assertSame($shipped, $this->uploads[1]['content']);
	}//end testWithoutTheSwitchOrADeclarationTheCopyIsTheShippedFile()
}//end class
