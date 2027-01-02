<?php

/**
 * Woo Gather Add Test
 *
 * Picked results from Gather documents become documents on a Woo case. The
 * test runs the real record store, the real document projection and the real
 * outstanding count over one in-memory register, so a file added here is
 * checked where the assessment reads it, and every written row is validated
 * against the real merged register schema.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-picked-results-become-documents-on-the-case-req-woo-013
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\RecordTemplate\RecordTemplateReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Review\DocumentAssessments;
use OCA\Dossiq\Service\CaseDocuments\DocumentDefaults;
use OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService;
use OCA\Dossiq\Service\CaseDocuments\ExecutableDropRefusal;
use OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance;
use OCA\Dossiq\Service\CaseDocuments\CaseFileCollector;
use OCA\Dossiq\Service\Email\CompoundFileStreams;
use OCA\Dossiq\Service\Email\MessageThreadReader;
use OCA\Dossiq\Service\CaseDocuments\CaseMailThreads;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\CaseDocuments\MailHeaderReader;
use OCA\Dossiq\Tests\Support\CompoundFileBuilder;
use OCA\Dossiq\Tests\Support\HeaderParsingTextExtraction;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\MakesCaseReviewerAccess;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use OCA\Dossiq\Kernel\Contracts\ReviewWritesInterface;
use OCA\Dossiq\Review\DocumentRelevance;
use OCA\Dossiq\Review\ReviewConfiguration;
use OCA\Dossiq\Review\ReviewWrites;
use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCA\Dossiq\Disclosure\DisclosureCollection;
use OCA\Dossiq\Service\Documents\CallerReadable;
use OCA\Dossiq\Disclosure\DisclosureGatherAdd;
use OCA\Dossiq\Disclosure\DisclosureSearchPlans;
use OCA\Dossiq\Disclosure\DisclosureSources;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[UsesClass(\OCA\Dossiq\Service\Access\CaseReviewerAccess::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseRecordLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseRecordReaders::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosureGatherAdd::class)]
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosurePickRefused::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentAssessments::class)]
#[UsesClass(\OCA\Dossiq\Service\AssessmentBatchTarget::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\PartlyPublicRows::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentDefaults::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCaseDocuments::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRefusalGrounds::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCollection::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureSearchPlans::class)]
#[UsesClass(\OCA\Dossiq\Review\DisclosureAssessmentValidator::class)]
#[UsesClass(\OCA\Dossiq\Review\OutstandingDocuments::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\MailHeaderReader::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CaseFileCollector::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosurePickRun::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosurePickedFile::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CaseMailThreads::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MessageThreadHeaders::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MessageThreadReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CompoundFileStreams::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewConfiguration::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewWrites::class)]
#[UsesClass(\OCA\Dossiq\Review\CaseDocumentScope::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentBatchWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Documents\CallerReadable::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\DisclosureAssessmentLocation::class)]
class DisclosureGatherAddTest extends TestCase {

	use MakesCaseReviewerAccess;

	private const CASE_ID = '11111111-1111-4111-8111-111111111111';
	private const OTHER_CASE_ID = '22222222-2222-4222-8222-222222222222';
	private const LINKED_DOC = '33333333-3333-4333-8333-333333333333';
	private const TYPE_ID = '44444444-4444-4444-8444-444444444444';
	public const CASE_DIR = '/admin/files/Open Registers/Dossiq/' . self::CASE_ID;

	/**
	 * The schema slugs per configuration key.
	 */
	private const CONFIG = [
		'register' => 'dossiq',
		'case_schema' => 'case',
		'dossier_informatieobject_schema' => 'informatieobject',
		'dossier_zaakinformatieobject_schema' => 'zaakinformatieobject',
		'dossier_informatieobjecttype_schema' => 'informatieobjecttype',
		'woo_assessment_schema' => 'wooDocumentAssessment',
		'woo_exclusion_schema' => 'wooExclusion',
		'woo_search_plan_schema' => 'wooSearchPlan',
		'woo_request_configuration_schema' => 'wooRequestConfiguration',
	];

	/**
	 * The recorded plan's custodians.
	 */
	private const CUSTODIANS = ['Wethouder Ruimte', 'Afdeling Vergunningen'];

	private InMemoryRegister $register;

	private SettingsService&MockObject $settings;

	/**
	 * The files the handler can read, by file id.
	 *
	 * @var array<int, File>
	 */
	private array $userFiles = [];

	/**
	 * The files stored in the case folder, by file id.
	 *
	 * @var array<int, File>
	 */
	private array $caseFiles = [];

	/**
	 * Whether the caller may read the other case.
	 */
	private bool $readsOtherCase = true;

	/**
	 * What integriq hands over per handle.
	 *
	 * @var array<string, array{fileName: string, mimeType: string, content: string}>
	 */
	private array $fetchable = [];

	private IUser&MockObject $user;

	/**
	 * The configuration the settings answer; a test adds the review schemas to it.
	 *
	 * @var array<string, string>
	 */
	private array $config = self::CONFIG;

	/**
	 * The review writes the add opens reviews through, when a test sets them.
	 */
	private ?ReviewWritesInterface $reviews = null;

	/**
	 * Parses the headers of the mail files the add hands it, from their real bytes.
	 */
	private HeaderParsingTextExtraction $extraction;

	protected function setUp(): void {
		$this->extraction = new HeaderParsingTextExtraction();
		$this->register = new InMemoryRegister();
		$this->register->seed('case', self::CASE_ID, ['title' => 'Woo-verzoek Stationsweg', 'caseType' => '']);
		$this->register->seed('case', self::OTHER_CASE_ID, ['title' => 'Omgevingsvergunning Stationsweg', 'caseType' => '']);
		$this->register->seed('informatieobjecttype', self::TYPE_ID, ['title' => 'Overig', 'vertrouwelijkheidaanduiding' => 'openbaar']);
		$this->register->seed('informatieobject', self::LINKED_DOC, ['title' => 'Advies welstand', 'fileName' => 'advies.pdf']);
		$this->register->seed('zaakinformatieobject', 'join-other', ['case' => self::OTHER_CASE_ID, 'informatieobject' => self::LINKED_DOC]);

		$caseFiles = &$this->caseFiles;
		$test = $this;
		$fileService = new class ($caseFiles, $test) {
			/**
			 * @param array<int, File> $caseFiles The case folder's files.
			 * @param DisclosureGatherAddTest $test      Builds the file doubles.
			 */
			public function __construct(private array &$caseFiles, private DisclosureGatherAddTest $test) {
			}

			public function addFile(FileTarget $target, FileUpload $upload): object {
				$objectEntity = $target->object;
				$fileName = $upload->fileName;
				$content = (string)$upload->content;
				$share = $upload->share;
				$tags = $upload->tags;
				$registerId = $target->registerId;
				$fileId = 900 + count($this->caseFiles);
				$this->caseFiles[$fileId] = $this->test->fileDouble(
					path: DisclosureGatherAddTest::CASE_DIR . '/' . $fileName,
					fileId: $fileId,
					content: $content
				);
				return $this->caseFiles[$fileId];
			}

			public function getObjectFolder(mixed $objectEntity, mixed $registerId = null): ?Folder {
				return $this->test->folderOver(files: $this->caseFiles);
			}
		};

		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getObjectService')->willReturn($this->register);
		$this->settings->method('getFileService')->willReturn($fileService);
		$this->settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);

		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('pjansen');
		$this->user->method('getDisplayName')->willReturn('P. Jansen');
	}//end setUp()

	/**
	 * A file double with a path, an id and content.
	 *
	 * @param string $path     The node path.
	 * @param int    $fileId   The file id.
	 * @param string $content  The bytes.
	 * @param bool   $readable Whether the caller may read it.
	 *
	 * @return File&MockObject The file.
	 */
	public function fileDouble(string $path, int $fileId, string $content, bool $readable = true): File&MockObject {
		$node = $this->createMock(File::class);
		$node->method('getPath')->willReturn($path);
		$node->method('getId')->willReturn($fileId);
		$node->method('getName')->willReturn(basename($path));
		$node->method('getSize')->willReturn(strlen($content));
		$node->method('getMimeType')->willReturn('application/pdf');
		$node->method('getContent')->willReturn($content);
		$node->method('isReadable')->willReturn($readable);
		$node->method('fopen')->willReturnCallback(
			static function () use ($content) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, $content);
				rewind($stream);
				return $stream;
			}
		);

		return $node;
	}//end fileDouble()

	/**
	 * A folder double that finds the given files by id.
	 *
	 * @param array<int, File> $files The files.
	 *
	 * @return Folder&MockObject The folder.
	 */
	public function folderOver(array $files): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturnCallback(
			static fn (int $id): array => (isset($files[$id]) === true) ? [$files[$id]] : []
		);

		return $folder;
	}//end folderOver()

	/**
	 * The service under test over the real store, projection and defaults.
	 *
	 * @return DisclosureGatherAdd The service.
	 */
	private function service(): DisclosureGatherAdd {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->user);

		$store = new DocumentRecordStore(settingsService: $this->settings);
		$caseTypes = $this->createMock(CaseTypeResolver::class);
		$caseTypes->method('effectiveCaseType')->willReturn([]);
		$projection = new DocumentProjectionService(
			store: $store,
			defaults: new DocumentDefaults(store: $store, caseTypes: $caseTypes, userSession: $session),
			settingsService: $this->settings,
			logger: $this->createMock(LoggerInterface::class),
			refusal: $this->createMock(ExecutableDropRefusal::class),
		);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturnCallback(
			fn (int $id): array => (isset($this->userFiles[$id]) === true) ? [$this->userFiles[$id]] : []
		);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->with('pjansen')->willReturn($userFolder);

		$sources = $this->createMock(DisclosureSources::class);
		$sources->method('fetchMicrosoft365')->willReturnCallback(
			fn (string $handle, string $userId): ?array => ($this->fetchable[$handle] ?? null)
		);

		$guard = $this->createMock(CaseAccessQuestion::class);
		$guard->method('allowsRead')->willReturnCallback(
			fn (string $caseId, IUser $user): bool => ($caseId === self::OTHER_CASE_ID && $this->readsOtherCase)
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		$caseDocuments = new DisclosureCaseDocuments(
			settingsService: $this->settings,
			rootFolder: $this->createMock(IRootFolder::class),
			logger: $this->createMock(LoggerInterface::class)
		);
		$access = $this->caseReviewerAccessOver($this->settings);
		$collection = new DisclosureCollection(
			settingsService: $this->settings,
			caseDocuments: $caseDocuments,
			store: $store,
			assessments: new DocumentAssessments(
				settingsService: $this->settings,
				userSession: $session,
				logger: $this->createMock(LoggerInterface::class),
				caseDocuments: $caseDocuments
			),
			plans: new DisclosureSearchPlans(
				settingsService: $this->settings,
				templates: $this->createMock(RecordTemplateReader::class),
				access: $access
			),
			provenance: new CaseDocumentProvenance(store: $store, caseDocuments: $caseDocuments),
			access: $access,
		);

		return new DisclosureGatherAdd(
			readable: new CallerReadable(rootFolder: $rootFolder, accessGuard: $guard),
			store: $store,
			collector: new CaseFileCollector(store: $store, projection: $projection, mailHeaders: $this->mailHeaders(), mailThreads: $this->mailThreads(store: $store)),
			sources: $sources,
			l10n: $l10n,
			logger: $this->createMock(LoggerInterface::class),
			collection: $collection,
			reviews: $this->reviews,
		);
	}//end service()

	/**
	 * The real conversation placement over the same register.
	 *
	 * @param DocumentRecordStore $store The record store.
	 *
	 * @return CaseMailThreads The placement.
	 */
	private function mailThreads(DocumentRecordStore $store): CaseMailThreads {
		$caseDocuments = new DisclosureCaseDocuments(
			settingsService: $this->settings,
			rootFolder: $this->createMock(IRootFolder::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		return new CaseMailThreads(
			provenance: new CaseDocumentProvenance(store: $store, caseDocuments: $caseDocuments),
			store: $store,
			reader: new MessageThreadReader(compoundFile: new CompoundFileStreams()),
		);
	}//end mailThreads()

	/**
	 * The real mail header reader over the header-parsing extraction fake.
	 *
	 * @return MailHeaderReader The reader.
	 */
	private function mailHeaders(): MailHeaderReader {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($this->extraction);

		return new MailHeaderReader(container: $container, logger: $this->createMock(LoggerInterface::class));
	}//end mailHeaders()

	/**
	 * REQ-WRR-003 "An eml keeps its sender and recipients": a real `.eml` added to a case
	 * keeps its sender, recipients, cc, date and message id, addresses lower-cased, in a
	 * shape the real document schema declares.
	 *
	 * @return void
	 */
	public function testAnEmlKeepsItsSenderAndRecipients(): void {
		$bytes = (string)file_get_contents(dirname(__DIR__, 2) . '/Fixtures/mail/planning-stationsweg.eml');
		$this->userFiles[21] = $this->fileDouble(path: '/pjansen/files/Postvak/planning-stationsweg.eml', fileId: 21, content: $bytes);

		$results = $this->service()->addPicks(
			picks: [['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '21', 'location' => 'Postvak']],
			plan: ['caseId' => self::CASE_ID, 'terms' => 'Stationsweg', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		self::assertSame('added', $results[0]['status']);
		$record = $this->register->row('informatieobject', $results[0]['documentId']);
		self::assertSame(
			[
				'from' => 'a.jansen@gemeente.nl',
				'to' => ['b@aannemer.nl'],
				'cc' => ['c@gemeente.nl'],
				'messageId' => '20240312091500.4711@mail.gemeente.nl',
				'date' => '2024-03-12T09:15:00+01:00',
			],
			$record['provenance']['mail']
		);
		self::assertSame(['planning-stationsweg.eml'], $this->extraction->parsed);

		// The reader reads it back the way a report does.
		$caseDocuments = new DisclosureCaseDocuments(
			settingsService: $this->settings,
			rootFolder: $this->createMock(IRootFolder::class),
			logger: $this->createMock(LoggerInterface::class)
		);
		$mail = (new CaseDocumentProvenance(store: new DocumentRecordStore(settingsService: $this->settings), caseDocuments: $caseDocuments))
			->mailOf(caseId: self::CASE_ID, documentId: $results[0]['documentId'], record: $record);
		self::assertTrue($mail['known']);
		self::assertSame('gemeente.nl', $mail['senderDomain']);

		// OpenRegister drops an undeclared property in silence, and the validator allows one.
		$real = new RealSchemaValidator();
		self::assertArrayHasKey('mail', $real->schemas['informatieobject']['properties']['provenance']['properties']);
		self::assertSame([], $real->errors(slug: 'informatieobject', payload: ['provenance' => $record['provenance']], creating: false));
	}//end testAnEmlKeepsItsSenderAndRecipients()

	/**
	 * REQ-WRR-003: a mail whose headers cannot be read is still added, marked unreadable,
	 * and a document that is no mail carries no mail fields at all.
	 *
	 * @return void
	 */
	public function testUnreadableHeadersAreMarked(): void {
		$bytes = (string)file_get_contents(dirname(__DIR__, 2) . '/Fixtures/mail/headerless.eml');
		$this->userFiles[22] = $this->fileDouble(path: '/pjansen/files/Postvak/headerless.eml', fileId: 22, content: $bytes);
		$this->userFiles[23] = $this->fileDouble(path: '/pjansen/files/Postvak/export.msg', fileId: 23, content: 'binary outlook');
		$this->userFiles[24] = $this->fileDouble(path: '/pjansen/files/Team Ruimte/notulen.pdf', fileId: 24, content: 'notulen');

		$results = $this->service()->addPicks(
			picks: [
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '22', 'location' => 'Postvak'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '23', 'location' => 'Postvak'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '24', 'location' => 'Team Ruimte'],
			],
			plan: ['caseId' => self::CASE_ID, 'terms' => 'Stationsweg', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		self::assertSame(['added', 'added', 'added'], array_column($results, 'status'));
		$real = new RealSchemaValidator();
		foreach ([0, 1] as $index) {
			$record = $this->register->row('informatieobject', $results[$index]['documentId']);
			self::assertSame(['unreadable' => true], $record['provenance']['mail']);
			self::assertSame([], $real->errors(slug: 'informatieobject', payload: ['provenance' => $record['provenance']], creating: false));
		}

		self::assertArrayNotHasKey('mail', $this->register->row('informatieobject', $results[2]['documentId'])['provenance']);
		// The .msg never reaches the parser; the headerless .eml does and yields no sender.
		self::assertSame(['headerless.eml'], $this->extraction->parsed);
	}//end testUnreadableHeadersAreMarked()

	/**
	 * REQ-WRC-006: a three-mail reply chain collected from two custodians shares one
	 * conversation, the third naming only the mail it answers; a headerless `.msg`
	 * stands alone. The report counts two conversations and lists the chain in date
	 * order, and every written provenance fits the real document schema.
	 *
	 * @return void
	 */
	public function testAReplyChainFromTwoCustodiansIsOneConversation(): void {
		$mails = [
			31 => ['planning.eml', "Message-ID: <a1@mail.gemeente.nl>\r\nDate: Tue, 12 Mar 2024 09:15:00 +0100\r\nFrom: a.jansen@gemeente.nl\r\n\r\nPlanning"],
			32 => ['re-planning.eml', "Message-ID: <b2@aannemer.nl>\r\nIn-Reply-To: <a1@mail.gemeente.nl>\r\nReferences: <a1@mail.gemeente.nl>\r\nDate: Wed, 13 Mar 2024 10:00:00 +0100\r\nFrom: b@aannemer.nl\r\n\r\nAkkoord"],
			33 => ['re-re-planning.eml', "Message-ID: <c3@mail.gemeente.nl>\r\nIn-Reply-To: <b2@aannemer.nl>\r\nDate: Thu, 14 Mar 2024 11:00:00 +0100\r\nFrom: c@gemeente.nl\r\n\r\nDank"],
			34 => ['losse-notitie.msg', CompoundFileBuilder::msg(properties: ['0037' => 'Notitie'])],
		];
		foreach ($mails as $fileId => [$name, $bytes]) {
			$this->userFiles[$fileId] = $this->fileDouble(path: '/pjansen/files/Postvak/' . $name, fileId: $fileId, content: $bytes);
		}

		// The reply comes in first, from the second custodian; the chain still closes.
		$results = $this->service()->addPicks(
			picks: [
				['source' => 'files', 'custodian' => 'Afdeling Vergunningen', 'key' => '33', 'location' => 'Postvak'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '31', 'location' => 'Postvak'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '32', 'location' => 'Postvak'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '34', 'location' => 'Postvak'],
			],
			plan: ['caseId' => self::CASE_ID, 'terms' => 'Stationsweg', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		self::assertSame(['added', 'added', 'added', 'added'], array_column($results, 'status'));
		$provenance = [];
		$real = new RealSchemaValidator();
		foreach ($results as $index => $result) {
			$provenance[$index] = $this->register->row('informatieobject', $result['documentId'])['provenance'];
			self::assertSame([], $real->errors(slug: 'informatieobject', payload: ['provenance' => $provenance[$index]], creating: false));
		}

		[$third, $first, $second, $note] = $provenance;
		self::assertSame($first['threadId'], $second['threadId']);
		self::assertSame($first['threadId'], $third['threadId']);
		self::assertNotSame($first['threadId'], $note['threadId']);
		self::assertSame('Afdeling Vergunningen', $third['custodian']);
		self::assertSame(['b2@aannemer.nl'], $third['parentIds']);
		self::assertSame('2024-03-13T09:00:00+00:00', $second['sentAt']);
		self::assertArrayNotHasKey('sentAt', $note);
		self::assertArrayHasKey('threadId', $real->schemas['zaakinformatieobject']['properties']['provenance']['properties']);

		$report = $this->collection()->report(caseId: self::CASE_ID);
		self::assertSame(4, $report['documents']);
		self::assertSame(2, $report['conversations']);
		self::assertSame(
			[
				['threadId' => $first['threadId'], 'messages' => [
					['documentId' => $results[1]['documentId'], 'sentAt' => '2024-03-12T08:15:00+00:00'],
					['documentId' => $results[2]['documentId'], 'sentAt' => '2024-03-13T09:00:00+00:00'],
					['documentId' => $results[0]['documentId'], 'sentAt' => '2024-03-14T10:00:00+00:00'],
				]],
				['threadId' => $note['threadId'], 'messages' => [
					['documentId' => $results[3]['documentId'], 'sentAt' => ''],
				]],
			],
			$report['threads']
		);
	}//end testAReplyChainFromTwoCustodiansIsOneConversation()

	/**
	 * The collection report over the same register.
	 *
	 * @return DisclosureCollection The collection.
	 */
	private function collection(): DisclosureCollection {
		$session = $this->createMock(IUserSession::class);
		$store = new DocumentRecordStore(settingsService: $this->settings);
		$caseDocuments = new DisclosureCaseDocuments(
			settingsService: $this->settings,
			rootFolder: $this->createMock(IRootFolder::class),
			logger: $this->createMock(LoggerInterface::class)
		);
		$access = $this->caseReviewerAccessOver($this->settings);

		return new DisclosureCollection(
			settingsService: $this->settings,
			caseDocuments: $caseDocuments,
			store: $store,
			assessments: new DocumentAssessments(
				settingsService: $this->settings,
				userSession: $session,
				logger: $this->createMock(LoggerInterface::class),
				caseDocuments: $caseDocuments
			),
			plans: new DisclosureSearchPlans(
				settingsService: $this->settings,
				templates: $this->createMock(RecordTemplateReader::class),
				access: $access
			),
			provenance: new CaseDocumentProvenance(store: $store, caseDocuments: $caseDocuments),
			access: $access,
		);
	}//end collection()

	/**
	 * The outstanding count the assessment reads, over the same register.
	 *
	 * @return array<string, mixed> `{count, documents}`.
	 */
	private function outstanding(): array {
		$session = $this->createMock(IUserSession::class);
		$assessment = new DocumentAssessments(
			settingsService: $this->settings,
			userSession: $session,
			logger: $this->createMock(LoggerInterface::class),
			caseDocuments: new DisclosureCaseDocuments(
				settingsService: $this->settings,
				rootFolder: $this->createMock(IRootFolder::class),
				logger: $this->createMock(LoggerInterface::class),
			),
		);

		return $assessment->getOutstanding(caseId: self::CASE_ID);
	}//end outstanding()

	/**
	 * REQ-WOO-013 "Two files added, one refused".
	 *
	 * @return void
	 */
	public function testTwoFilesAreAddedAndAFileTheCallerCannotReadIsRefused(): void {
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/Team Ruimte/notulen.pdf', fileId: 11, content: 'notulen');
		$this->userFiles[12] = $this->fileDouble(path: '/pjansen/files/Team Verkeer/memo.pdf', fileId: 12, content: 'memo');
		$this->userFiles[13] = $this->fileDouble(path: '/pjansen/files/Directie/geheim.pdf', fileId: 13, content: 'geheim', readable: false);

		$results = $this->service()->addPicks(
			picks: [
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '11', 'location' => 'Team Ruimte'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '12', 'location' => 'Team Verkeer'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '13', 'location' => 'Directie'],
			],
			plan: ['caseId' => self::CASE_ID, 'terms' => 'Stationsweg', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		self::assertSame(['added', 'added', 'refused'], array_column($results, 'status'));
		self::assertSame('not-readable', $results[2]['reason']);
		self::assertSame('You cannot read this document, so it cannot be added.', $results[2]['message']);

		$outstanding = $this->outstanding();
		self::assertSame(2, $outstanding['count']);
		self::assertEqualsCanonicalizing([$results[0]['documentId'], $results[1]['documentId']], $outstanding['documents']);
	}//end testTwoFilesAreAddedAndAFileTheCallerCannotReadIsRefused()

	/**
	 * A file id the caller's own folder does not hold is refused, not looked up elsewhere.
	 *
	 * @return void
	 */
	public function testAFileOutsideTheCallersFolderIsRefused(): void {
		$results = $this->service()->addPicks(picks: [['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '77']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 'x', 'custodians' => self::CUSTODIANS]);

		self::assertSame('refused', $results[0]['status']);
		self::assertSame('not-readable', $results[0]['reason']);
		self::assertSame([], $this->caseFiles);
	}//end testAFileOutsideTheCallersFolderIsRefused()

	/**
	 * REQ-WOO-014: the projection carries source, location, terms, searchedAt and searchedBy.
	 *
	 * @return void
	 */
	public function testTheAddedDocumentRecordsWhereItWasFound(): void {
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/Team Ruimte/notulen.pdf', fileId: 11, content: 'notulen');

		$results = $this->service()->addPicks(
			picks: [['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '11', 'location' => 'Team Ruimte/notulen.pdf']],
			plan: ['caseId' => self::CASE_ID, 'terms' => 'bouwvergunning 2024', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		$record = $this->register->row('informatieobject', $results[0]['documentId']);
		self::assertSame('files', $record['provenance']['source']);
		self::assertSame('Team Ruimte/notulen.pdf', $record['provenance']['location']);
		self::assertSame('bouwvergunning 2024', $record['provenance']['terms']);
		self::assertSame('pjansen', $record['provenance']['searchedBy']);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $record['provenance']['searchedAt']);
		self::assertSame('notulen.pdf', $record['fileName']);

		// OpenRegister drops an undeclared property in silence, and the validator allows one.
		$real = new RealSchemaValidator();
		self::assertArrayHasKey('provenance', $real->schemas['informatieobject']['properties']);
		self::assertSame([], $real->errors(slug: 'informatieobject', payload: ['provenance' => $record['provenance']], creating: false));
	}//end testTheAddedDocumentRecordsWhereItWasFound()

	/**
	 * A document of another case is linked, not copied, and the provenance sits on this case's join.
	 *
	 * @return void
	 */
	public function testADocumentOfAnotherCaseIsLinkedNotCopied(): void {
		$results = $this->service()->addPicks(
			picks: [['source' => 'cases', 'custodian' => 'Wethouder Ruimte', 'key' => self::LINKED_DOC, 'location' => 'Omgevingsvergunning Stationsweg']],
			plan: ['caseId' => self::CASE_ID, 'terms' => 'Stationsweg', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		self::assertSame('added', $results[0]['status']);
		self::assertSame(self::LINKED_DOC, $results[0]['documentId']);
		self::assertSame([], $this->caseFiles, 'a linked document is not copied');
		self::assertArrayNotHasKey('provenance', $this->register->row('informatieobject', self::LINKED_DOC), 'the other case\'s record is not rewritten');

		$joins = array_values(array_filter($this->register->all('zaakinformatieobject'), static fn (array $join): bool => $join['case'] === self::CASE_ID));
		self::assertCount(1, $joins);
		self::assertSame('cases', $joins[0]['provenance']['source']);

		$real = new RealSchemaValidator();
		self::assertArrayHasKey('provenance', $real->schemas['zaakinformatieobject']['properties']);
		self::assertSame([], $real->errors(slug: 'zaakinformatieobject', payload: ['provenance' => $joins[0]['provenance']], creating: false));
		self::assertSame([self::LINKED_DOC], $this->outstanding()['documents']);
	}//end testADocumentOfAnotherCaseIsLinkedNotCopied()

	/**
	 * A document of a case the caller may not read is refused, and linking it twice is refused too.
	 *
	 * @return void
	 */
	public function testALinkTheCallerMayNotReadOrAlreadyHasIsRefused(): void {
		$this->readsOtherCase = false;
		$refused = $this->service()->addPicks(picks: [['source' => 'cases', 'custodian' => 'Wethouder Ruimte', 'key' => self::LINKED_DOC]], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 'x', 'custodians' => self::CUSTODIANS]);
		self::assertSame('not-readable', $refused[0]['reason']);

		$this->readsOtherCase = true;
		$service = $this->service();
		$service->addPicks(picks: [['source' => 'cases', 'custodian' => 'Wethouder Ruimte', 'key' => self::LINKED_DOC]], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 'x', 'custodians' => self::CUSTODIANS]);
		$again = $service->addPicks(picks: [['source' => 'cases', 'custodian' => 'Wethouder Ruimte', 'key' => self::LINKED_DOC]], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 'x', 'custodians' => self::CUSTODIANS]);
		self::assertSame('already-on-case', $again[0]['reason']);

		$missing = $service->addPicks(picks: [['source' => 'cases', 'custodian' => 'Wethouder Ruimte', 'key' => 'no-such-document']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 'x', 'custodians' => self::CUSTODIANS]);
		self::assertSame('not-found', $missing[0]['reason']);
	}//end testALinkTheCallerMayNotReadOrAlreadyHasIsRefused()

	/**
	 * An integriq hit is fetched and stored like a file; one integriq will not hand over is refused.
	 *
	 * @return void
	 */
	public function testAnIntegriqHitIsFetchedIntoTheCaseFolder(): void {
		$this->fetchable['driveItem:d1:i1'] = ['fileName' => 'raadsvoorstel.docx', 'mimeType' => 'application/msword', 'content' => 'voorstel'];

		$results = $this->service()->addPicks(
			picks: [
				['source' => 'microsoft365', 'custodian' => 'Wethouder Ruimte', 'key' => 'driveItem:d1:i1', 'location' => 'Ruimte / Gedeelde documenten'],
				['source' => 'microsoft365', 'custodian' => 'Wethouder Ruimte', 'key' => 'message:m9'],
				['source' => 'elsewhere', 'custodian' => 'Wethouder Ruimte', 'key' => 'x'],
			],
			plan: ['caseId' => self::CASE_ID, 'terms' => 'Stationsweg', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		self::assertSame(['added', 'refused', 'refused'], array_column($results, 'status'));
		self::assertSame(['', 'not-fetched', 'unknown-source'], array_column($results, 'reason'));
		self::assertSame('microsoft365', $this->register->row('informatieobject', $results[0]['documentId'])['provenance']['source']);
		self::assertCount(1, $this->caseFiles);
	}//end testAnIntegriqHitIsFetchedIntoTheCaseFolder()

	/**
	 * A record the node listener already projected is reused, not duplicated.
	 *
	 * @return void
	 */
	public function testARecordTheListenerAlreadyMadeIsReused(): void {
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/a.pdf', fileId: 11, content: 'a');
		$this->register->seed('informatieobject', 'listener-made', ['fileId' => 900, 'fileName' => 'a.pdf', 'title' => 'a']);

		$results = $this->service()->addPicks(picks: [['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '11']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 't', 'custodians' => self::CUSTODIANS]);

		self::assertSame('listener-made', $results[0]['documentId']);
		self::assertCount(2, $this->register->all('informatieobject'), 'the seeded linked doc and the listener\'s record, nothing more');
	}//end testARecordTheListenerAlreadyMadeIsReused()
	/**
	 * REQ-WRC-002: a pick without one of the plan's custodians is refused alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-the-collection-is-reported-per-custodian-and-system-req-wrc-002
	 */
	public function testAPickWithoutAPlanCustodianIsRefusedAlone(): void {
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/a.pdf', fileId: 11, content: 'a');
		$this->userFiles[12] = $this->fileDouble(path: '/pjansen/files/b.pdf', fileId: 12, content: 'b');

		$results = $this->service()->addPicks(
			picks: [
				['source' => 'files', 'custodian' => 'Iemand anders', 'key' => '11'],
				['source' => 'files', 'custodian' => 'Afdeling Vergunningen', 'key' => '12'],
			],
			plan: ['caseId' => self::CASE_ID, 'terms' => 't', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		self::assertSame(['refused', 'added'], array_column($results, 'status'));
		self::assertSame('custodian-required', $results[0]['reason']);
		self::assertSame([], $this->register->all('wooExclusion'), 'a pick without a custodian never arrived, so it is no exclusion');
	}//end testAPickWithoutAPlanCustodianIsRefusedAlone()

	/**
	 * REQ-WRC-002: provenance carries the custodian and the system, and validates against the document schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-the-collection-is-reported-per-custodian-and-system-req-wrc-002
	 */
	public function testProvenanceCarriesCustodianAndSystem(): void {
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/a.pdf', fileId: 11, content: 'a');

		$results = $this->service()->addPicks(picks: [['source' => 'files', 'custodian' => 'Afdeling Vergunningen', 'key' => '11']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 't', 'custodians' => self::CUSTODIANS]);

		$provenance = $this->register->row('informatieobject', $results[0]['documentId'])['provenance'];
		self::assertSame('Afdeling Vergunningen', $provenance['custodian']);
		self::assertSame('files', $provenance['sourceSystem']);
		self::assertSame([], (new RealSchemaValidator())->errors(slug: 'informatieobject', payload: ['provenance' => $provenance], creating: false));
	}//end testProvenanceCarriesCustodianAndSystem()

	/**
	 * REQ-WRC-003 "A duplicate is listed, not silently dropped".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
	 */
	public function testADuplicateIsListedNotAdded(): void {
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/Ruimte/notulen.pdf', fileId: 11, content: 'dezelfde bytes');
		$this->userFiles[12] = $this->fileDouble(path: '/pjansen/files/Verkeer/notulen-kopie.pdf', fileId: 12, content: 'dezelfde bytes');
		$service = $this->service();

		$first = $service->addPicks(picks: [['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '11']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 't', 'custodians' => self::CUSTODIANS]);
		$second = $service->addPicks(picks: [['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '12', 'location' => 'Verkeer']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 't', 'custodians' => self::CUSTODIANS]);

		self::assertSame('excluded', $second[0]['status']);
		self::assertSame('duplicate', $second[0]['reason']);
		self::assertCount(1, $this->caseFiles, 'no second document was added');
		$exclusion = $this->register->all('wooExclusion')[0];
		self::assertSame('duplicate', $exclusion['reason']);
		self::assertSame($first[0]['documentId'], $exclusion['duplicateOf']);
		self::assertSame(hash('sha256', 'dezelfde bytes'), $exclusion['sha256']);
		self::assertSame([], (new RealSchemaValidator())->errors(slug: 'wooExclusion', payload: $exclusion));
	}//end testADuplicateIsListedNotAdded()

	/**
	 * REQ-WRC-003: an unreadable pick is recorded, so what arrived reconciles.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
	 */
	public function testAnUnreadablePickIsRecorded(): void {
		$results = $this->service()->addPicks(picks: [['source' => 'microsoft365', 'custodian' => 'Wethouder Ruimte', 'key' => 'message:9', 'location' => 'Postvak']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 't', 'custodians' => self::CUSTODIANS]);

		self::assertSame('refused', $results[0]['status']);
		$exclusion = $this->register->all('wooExclusion')[0];
		self::assertSame('unreadable', $exclusion['reason']);
		self::assertSame('Wethouder Ruimte', $exclusion['custodian']);
		self::assertSame('Postvak', $exclusion['location']);
	}//end testAnUnreadablePickIsRecorded()

	/**
	 * Switch document review on for the Woo case, with the real review writes over the same register.
	 *
	 * @param bool $enabled Whether the case type switches document review on.
	 *
	 * @return void
	 */
	private function withReviews(bool $enabled): void {
		$this->config += ['document_review_schema' => 'documentReview', 'case_type_schema' => 'caseType'];
		$this->register->seed('caseType', self::TYPE_ID, ['title' => 'Woo-verzoek', 'documentReview' => ['enabled' => $enabled]]);
		$this->register->seed('case', self::CASE_ID, ['title' => 'Woo-verzoek Stationsweg', 'caseType' => self::TYPE_ID]);
		$this->reviews = new ReviewWrites(
			reviews: new DocumentRelevance(settingsService: $this->settings, logger: $this->createMock(LoggerInterface::class)),
			reviewerAccess: $this->caseReviewerAccessOver($this->settings),
			configuration: new ReviewConfiguration(settingsService: $this->settings),
		);
	}//end withReviews()

	/**
	 * Each document the add puts on the case gets one unmarked review, shared with the people on the
	 * case in the same request; a refused pick gets none (woo-review-triage 1.1 and 6.2, REQ-WRT-001).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	public function testEveryAddedDocumentGetsAnUnmarkedReview(): void {
		$this->withReviews(enabled: true);
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/Team Ruimte/notulen.pdf', fileId: 11, content: 'notulen');
		$this->userFiles[12] = $this->fileDouble(path: '/pjansen/files/Team Verkeer/memo.pdf', fileId: 12, content: 'memo');
		$this->userFiles[13] = $this->fileDouble(path: '/pjansen/files/Directie/geheim.pdf', fileId: 13, content: 'geheim', readable: false);

		$results = $this->service()->addPicks(
			picks: [
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '11', 'location' => 'Team Ruimte'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '12', 'location' => 'Team Verkeer'],
				['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '13', 'location' => 'Directie'],
			],
			plan: ['caseId' => self::CASE_ID, 'terms' => 'Stationsweg', 'user' => $this->user, 'custodians' => self::CUSTODIANS]
		);

		self::assertSame(['added', 'added', 'refused'], array_column($results, 'status'));
		$reviews = $this->register->all('documentReview');
		self::assertEqualsCanonicalizing([$results[0]['documentId'], $results[1]['documentId']], array_column($reviews, 'documentRef'));
		self::assertSame([self::CASE_ID, self::CASE_ID], array_column($reviews, 'case'));
		self::assertSame(['unmarked', 'unmarked'], array_column($reviews, 'relevance'));
		self::assertSame(['case' => self::CASE_ID, 'created' => 2], end($this->reconciledAfterCreate), 'the two reviews are shared once, after the add; the refused pick\'s exclusion was shared on its own');
	}//end testEveryAddedDocumentGetsAnUnmarkedReview()

	/**
	 * A case type that does not switch document review on gets no review from the add.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutDocumentReviewGetsNoReview(): void {
		$this->withReviews(enabled: false);
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/Team Ruimte/notulen.pdf', fileId: 11, content: 'notulen');

		$results = $this->service()->addPicks(picks: [['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '11']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 't', 'custodians' => self::CUSTODIANS]);

		self::assertSame('added', $results[0]['status']);
		self::assertSame([], $this->register->all('documentReview'));
		self::assertSame([], $this->reconciledAfterCreate);
	}//end testACaseTypeWithoutDocumentReviewGetsNoReview()

	/**
	 * A review that cannot be written leaves the documents added and is logged.
	 *
	 * @return void
	 */
	public function testAReviewThatCannotBeWrittenLeavesTheDocumentAdded(): void {
		$this->userFiles[11] = $this->fileDouble(path: '/pjansen/files/Team Ruimte/notulen.pdf', fileId: 11, content: 'notulen');
		$this->reviews = $this->createMock(ReviewWritesInterface::class);
		$this->reviews->expects(self::once())->method('openReviews')
			->with(self::CASE_ID, self::callback(static fn (array $refs): bool => count($refs) === 1))
			->willThrowException(new \RuntimeException('store down'));

		$results = $this->service()->addPicks(picks: [['source' => 'files', 'custodian' => 'Wethouder Ruimte', 'key' => '11']], plan: ['user' => $this->user, 'caseId' => self::CASE_ID, 'terms' => 't', 'custodians' => self::CUSTODIANS]);

		self::assertSame('added', $results[0]['status']);
		self::assertNotSame('', (string)$results[0]['documentId']);
	}//end testAReviewThatCannotBeWrittenLeavesTheDocumentAdded()
}//end class
