<?php

/**
 * The requester's answer lands on their own open request, and nowhere else.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-requester-answers-a-question-from-mijn-zaken-and-the-answer-lands-on-the-open-request-req-wds-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Dossiq\Controller\PortalWooAnswerController;
use OCA\Dossiq\Portal\ApplicantPortalActs;
use OCA\Dossiq\Portal\PortalAssertionVerifier;
use OCA\Dossiq\Portal\PortalWooAnswer;
use OCA\Dossiq\Service\AanvullingsverzoekResolutionService;
use OCA\Dossiq\Service\AanvullingsverzoekService;
use OCA\Dossiq\Service\InformationRequestService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * REQ-WDS-001 through the controller portaliq forwards to, with the real services.
 */
#[CoversClass(\OCA\Dossiq\Controller\PortalWooAnswerController::class)]
#[CoversClass(\OCA\Dossiq\Portal\PortalWooAnswer::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalAssertionVerifier::class)]
#[UsesClass(\OCA\Dossiq\Service\AanvullingsverzoekService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\AskedItems::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\PortalTaskOfRequest::class)]
#[UsesClass(\OCA\Dossiq\Service\AanvullingsverzoekResolutionService::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore::class)]
#[UsesClass(\OCA\Dossiq\Service\AanvullingAnswerRun::class)]
#[UsesClass(\OCA\Dossiq\Service\ItemArrivalMarker::class)]
#[UsesClass(\OCA\Dossiq\Service\RequestWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\PortalAnswerRead::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PortalWooAnswerTest extends TestCase {

	/**
	 * The resident the minted assertion names.
	 */
	private const ANNA = 'subject-ref-anna';

	/**
	 * Cases and requests.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * The act that would resume the term.
	 *
	 * @var InformationRequestService&MockObject
	 */
	private InformationRequestService&MockObject $act;

	/**
	 * Tells the handler.
	 *
	 * @var ApplicantPortalActs&MockObject
	 */
	private ApplicantPortalActs&MockObject $acts;

	/**
	 * Seed one Woo case of Anna with an open clarification request.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(schema: 'case', uuid: 'case-87', row: ['identifier' => '2026-0087', 'portalSubject' => self::ANNA, 'assignee' => 'behandelaar']);
		$this->store->seed(schema: 'aanvullingsverzoek', uuid: 'req-1', row: [
			'case' => 'case-87',
			'portalSubject' => self::ANNA,
			'summary' => 'Over welke speeltuinen en welke jaren gaat uw verzoek?',
			'missingItems' => [],
			'requestedAt' => '2026-10-06T09:00:00+02:00',
			'hersteltermijn' => '2026-10-20',
			'state' => 'open',
		]);
		$this->act = $this->createMock(InformationRequestService::class);
		$this->acts = $this->createMock(ApplicantPortalActs::class);
	}//end setUp()

	/**
	 * Build the controller for one forward.
	 *
	 * @param array<string, mixed> $body      The forwarded body.
	 * @param string|null          $assertion The X-Portal-Subject header, minted for Anna when null.
	 *
	 * @return PortalWooAnswerController
	 */
	private function controller(array $body, ?string $assertion = null, array $uploads = [], ?object $fileService = null): PortalWooAnswerController {
		$assertion = ($assertion ?? PortalAssertionVerifierTest::mint());
		$request = $this->createMock(IRequest::class);
		$request->method('getUploadedFile')->willReturnCallback(static fn (string $key): mixed => ($uploads[$key] ?? []));
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => ($name === PortalAssertionVerifier::HEADER) ? $assertion : '');
		$request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default));
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getFileService')->willReturn($fileService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default)
		);

		$requests = new AanvullingsverzoekService(act: $this->act, settingsService: $settings, logger: new NullLogger());
		$answers = new PortalWooAnswer(
			settings: $settings,
			requests: $requests,
			resolution: new AanvullingsverzoekResolutionService(requests: $requests, act: $this->act, logger: new NullLogger()),
			acts: $this->acts,
			logger: new NullLogger(),
			documents: new DocumentRecordStore(settingsService: $settings),
		);

		return new PortalWooAnswerController(
			appName: 'dossiq',
			request: $request,
			verifier: new PortalAssertionVerifier(config: null, secretOverride: 'a-dedicated-portaliq-secret-0123'),
			answers: $answers,
			throttler: $this->createMock(IThrottler::class),
			logger: new NullLogger(),
		);
	}//end controller()

	/**
	 * The answer is stored on the request, the request stays open, and the handler is told once.
	 *
	 * @return void
	 */
	public function testTheAnswerLandsOnTheOpenRequest(): void {
		$this->acts->expects($this->once())->method('recordWrite')
			->with('case-87', 'answer', ['applicantAnswer'], $this->callback('is_string'))
			->willReturn(true);

		$response = $this->controller(['requestId' => 'req-1', 'antwoord' => 'Het gaat om de speeltuinen in Oosthaven, 2023 tot nu'])->answer();

		$this->assertSame(200, $response->getStatus());
		$request = $this->store->row(schema: 'aanvullingsverzoek', uuid: 'req-1');
		$this->assertSame('Het gaat om de speeltuinen in Oosthaven, 2023 tot nu', $request['applicantAnswer']);
		$this->assertSame('open', $request['state']);
		$this->assertNotEmpty($request['applicantAnsweredAt']);
		$this->assertSame([], (new RealSchemaValidator())->errors(slug: 'aanvullingsverzoek', payload: $request, creating: false));
	}//end testTheAnswerLandsOnTheOpenRequest()

	/**
	 * The files portaliq forwards under `bijlagen` land in the case's folder, where the projection files them as incoming documents.
	 *
	 * @return void
	 */
	public function testTheAttachmentsAreFiledOnTheCase(): void {
		$files = new class {
			/** @var list<array{object: string, name: string, content: string}> */
			public array $added = [];

			public function addFile(FileTarget $target, FileUpload $upload): object {
				$objectEntity = (string)$target->object;
				$fileName = $upload->fileName;
				$content = (string)$upload->content;
				$this->added[] = ['object' => $objectEntity, 'name' => $fileName, 'content' => $content];

				return new \stdClass();
			}
		};
		$tmp = tempnam(sys_get_temp_dir(), 'wds');
		file_put_contents($tmp, 'kaart bytes');
		$this->acts->expects($this->once())->method('recordWrite')
			->with('case-87', 'answer', ['applicantAnswer', 'documents'], $this->callback('is_string'))
			->willReturn(true);

		$response = $this->controller(
			body: ['requestId' => 'req-1', 'antwoord' => 'Zie de kaart in de bijlage'],
			uploads: ['bijlagen' => ['name' => ['../speeltuinen.pdf'], 'tmp_name' => [$tmp], 'size' => [11], 'error' => [0]]],
			fileService: $files
		)->answer();
		unlink($tmp);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(1, $response->getData()['attachments']);
		$this->assertSame([['object' => 'case-87', 'name' => 'speeltuinen.pdf', 'content' => 'kaart bytes']], $files->added);
	}//end testTheAttachmentsAreFiledOnTheCase()

	/**
	 * More than five files is refused before anything is written.
	 *
	 * @return void
	 */
	public function testTooManyFilesAreRefused(): void {
		$this->acts->expects($this->never())->method('recordWrite');
		$names = ['a', 'b', 'c', 'd', 'e', 'f'];

		$response = $this->controller(
			body: ['requestId' => 'req-1', 'antwoord' => 'Zes bijlagen'],
			uploads: ['bijlagen' => ['name' => $names, 'tmp_name' => $names, 'size' => array_fill(0, 6, 1), 'error' => array_fill(0, 6, 0)]]
		)->answer();

		$this->assertSame(422, $response->getStatus());
		$this->assertArrayNotHasKey('applicantAnswer', $this->store->row(schema: 'aanvullingsverzoek', uuid: 'req-1'));
	}//end testTooManyFilesAreRefused()

	/**
	 * A request of another resident answers 404 and nothing is written.
	 *
	 * @return void
	 */
	public function testAnotherSubjectsRequestIsRefused(): void {
		$this->acts->expects($this->never())->method('recordWrite');
		$before = $this->store->writes;

		$response = $this->controller(
			['requestId' => 'req-1', 'antwoord' => 'Mijn antwoord'],
			PortalAssertionVerifierTest::mint(['sub' => 'subject-ref-mallory'])
		)->answer();

		$this->assertSame(404, $response->getStatus());
		$this->assertSame($before, $this->store->writes);
		$this->assertArrayNotHasKey('applicantAnswer', $this->store->row(schema: 'aanvullingsverzoek', uuid: 'req-1'));
	}//end testAnotherSubjectsRequestIsRefused()

	/**
	 * A request the handler closed answers 404 and nothing is written.
	 *
	 * @return void
	 */
	public function testAClosedRequestIsRefused(): void {
		$this->store->seed(schema: 'aanvullingsverzoek', uuid: 'req-1', row: array_merge(
			$this->store->row(schema: 'aanvullingsverzoek', uuid: 'req-1'),
			['state' => 'answered']
		));
		$this->acts->expects($this->never())->method('recordWrite');
		$before = $this->store->writes;

		$response = $this->controller(['requestId' => 'req-1', 'antwoord' => 'Nog een antwoord'])->answer();

		$this->assertSame(404, $response->getStatus());
		$this->assertSame($before, $this->store->writes);
	}//end testAClosedRequestIsRefused()

	/**
	 * The term stays paused: the act that resumes it is never called, and the case still waits.
	 *
	 * @return void
	 */
	public function testTheTermStaysPaused(): void {
		$this->act->expects($this->never())->method('receive');

		$response = $this->controller(['requestId' => 'req-1', 'antwoord' => 'Alle speeltuinen'])->answer();

		$this->assertSame(200, $response->getStatus());
		$this->assertArrayNotHasKey('answeredAt', $this->store->row(schema: 'aanvullingsverzoek', uuid: 'req-1'));
		$this->assertArrayNotHasKey('waitingOnApplicant', $this->store->row(schema: 'case', uuid: 'case-87'));
	}//end testTheTermStaysPaused()

	/**
	 * An empty or too long answer is refused with 400; a bad assertion with 401.
	 *
	 * @return void
	 */
	public function testAnEmptyAnswerOrABadAssertionIsRefused(): void {
		$this->assertSame(400, $this->controller(['requestId' => 'req-1', 'antwoord' => '   '])->answer()->getStatus());
		$this->assertSame(400, $this->controller(['requestId' => 'req-1', 'antwoord' => str_repeat('a', 4001)])->answer()->getStatus());
		$this->assertSame(401, $this->controller(['requestId' => 'req-1', 'antwoord' => 'x'], 'not-a-jwt')->answer()->getStatus());
		$this->assertSame(
			403,
			$this->controller(['requestId' => 'req-1', 'antwoord' => 'x'], PortalAssertionVerifierTest::mint(['audience' => 'employee']))->answer()->getStatus()
		);
	}//end testAnEmptyAnswerOrABadAssertionIsRefused()
}//end class
