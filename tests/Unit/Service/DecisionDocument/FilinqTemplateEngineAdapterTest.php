<?php

/**
 * The beschikking template seam reaches filinq, or says it did not.
 *
 * WHAT THESE TESTS GUARD, and why the shape of the assertions matters more
 * than their number. The seam's only implementation was
 * `MockTemplateEngineAdapter`, which hashed its own arguments into a fileId
 * and a checksum and reported a constant four pages. Every assertion anyone
 * could write about its RETURN held: the format was a format, the checksum was
 * a checksum, the shape was right. Nothing had been rendered. So the
 * assertions below are about the CALL filinq receives and about metadata that
 * can only come from bytes filinq produced. Point this adapter at nothing and
 * they fail; leave it pointed at a mock and they fail.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use DateTimeInterface;
use OCA\Dossiq\Service\DecisionDocument\DecisionTemplateEngine;
use OCA\Dossiq\Service\DecisionDocument\FilinqTemplateEngineAdapter;
use OCA\Dossiq\Service\SettingsService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for the filinq-backed template adapter.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\FilinqTemplateEngineAdapter::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionTemplateEngine::class)]
class FilinqTemplateEngineAdapterTest extends TestCase {

	/**
	 * The FQCN filinq's document service answers to on a renamed instance.
	 *
	 * @var string
	 */
	private const FILINQ_DOCUMENTS = 'OCA\Filinq\Service\DocumentService';

	/**
	 * The FQCN filinq's template service answers to on a renamed instance.
	 *
	 * @var string
	 */
	private const FILINQ_TEMPLATES = 'OCA\Filinq\Service\TemplateService';

	/**
	 * The FQCN filinq's template version chain answers to.
	 *
	 * @var string
	 */
	private const FILINQ_TEMPLATE_VERSIONS = 'OCA\Filinq\Service\TemplateVersionService';

	/**
	 * A two-page PDF, as far as the page counter is concerned.
	 *
	 * @var string
	 */
	private const PDF_BYTES = "%PDF-1.7\n/Type /Page x\n/Type /Page y\n%%EOF";

	/**
	 * @var ContainerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private ContainerInterface $container;

	/**
	 * @var SettingsService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private SettingsService $settings;

	/**
	 * @var IUserSession|\PHPUnit\Framework\MockObject\MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The engine the case type names; filinq unless a test says otherwise.
	 *
	 * @var string
	 */
	private string $engine = 'filinq';

	/**
	 * Set up the collaborators every test shares.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->container = $this->createMock(ContainerInterface::class);
		$this->settings = $this->createMock(SettingsService::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
	}//end setUp()

	/**
	 * Build the adapter under test.
	 *
	 * @return FilinqTemplateEngineAdapter The adapter.
	 */
	private function adapter(): FilinqTemplateEngineAdapter {
		return new FilinqTemplateEngineAdapter(
			$this->container,
			$this->settings,
			$this->userSession,
			$this->createMock(LoggerInterface::class),
			$this->engines()
		);
	}//end adapter()

	/**
	 * The engine resolver, answering `$this->engine` for every template.
	 *
	 * @return DecisionTemplateEngine The double.
	 */
	private function engines(): DecisionTemplateEngine {
		// Only the per-template lookup is stubbed: the vendor slug and name are
		// the real readers, which the adapter asks when a vendor render fails.
		$engines = $this->getMockBuilder(className: DecisionTemplateEngine::class)
			->disableOriginalConstructor()
			->onlyMethods(['engineFor'])
			->getMock();
		$engines->method('engineFor')->willReturnCallback(fn (): string => $this->engine);

		return $engines;
	}//end engines()

	/**
	 * Point the container at a filinq document service that records its calls.
	 *
	 * @param array<string, mixed> $result What filinq answers with.
	 *
	 * @return object The recording double; its `$calls` holds every invocation.
	 */
	private function givenFilinq(array $result): object {
		$service = new class($result) {

			/**
			 * Every invocation, in order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $result The canned answer.
			 */
			public function __construct(private array $result) {
			}

			/**
			 * Filinq's document-generation entry point.
			 *
			 * @param string $templateId The template id.
			 * @param array<int, mixed> $dataRefs The OpenRegister references.
			 * @param array<string, mixed> $options The generation options.
			 *
			 * @return array<string, mixed> The generation result.
			 */
			public function generateDocument(string $templateId, array $dataRefs, array $options): array {
				$this->calls[] = ['templateId' => $templateId, 'dataRefs' => $dataRefs, 'options' => $options];
				return $this->result;
			}
		};

		$this->bindFilinq(documents: $service, templates: null);

		return $service;
	}//end givenFilinq()

	/**
	 * Bind the container to whichever filinq services a test needs.
	 *
	 * @param object|null $documents Filinq's DocumentService double, or null when absent.
	 * @param object|null $templates Filinq's TemplateService double, or null when absent.
	 * @param object|null $versions Filinq's TemplateVersionService double, or null when absent.
	 *
	 * @return void
	 */
	private function bindFilinq(?object $documents, ?object $templates, ?object $versions = null): void {
		$this->container->method('get')->willReturnCallback(
			static function (string $id) use ($documents, $templates, $versions): object {
				if ($id === self::FILINQ_DOCUMENTS && $documents !== null) {
					return $documents;
				}

				if ($id === self::FILINQ_TEMPLATES && $templates !== null) {
					return $templates;
				}

				if ($id === self::FILINQ_TEMPLATE_VERSIONS && $versions !== null) {
					return $versions;
				}

				throw new class('not registered') extends \Exception implements \Psr\Container\NotFoundExceptionInterface {
				};
			}
		);
	}//end bindFilinq()

	/**
	 * A filinq template lookup that answers with a canned object.
	 *
	 * @param array<string, mixed> $template What filinq holds for the template.
	 *
	 * @return object The double; its `$asked` holds every id looked up.
	 */
	private function templateDouble(array $template): object {
		return new class($template) {

			/**
			 * Every template id asked for.
			 *
			 * @var array<int, string>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $template The canned template.
			 */
			public function __construct(private array $template) {
			}

			/**
			 * Filinq's template lookup.
			 *
			 * @param string $id The template id.
			 *
			 * @return array<string, mixed> The template.
			 */
			public function getTemplate(string $id): array {
				$this->asked[] = $id;
				return (['id' => $id] + $this->template);
			}
		};
	}//end templateDouble()

	/**
	 * Filinq's version-in-force query, answering with a canned number.
	 *
	 * @param integer|null $answer The version filinq names, or null for none.
	 * @param boolean      $fails  Whether the query throws instead.
	 *
	 * @return object The double; its `$asked` holds every call's arguments.
	 */
	private function versionChainDouble(?int $answer, bool $fails = false): object {
		return new class($answer, $fails) {

			/**
			 * Every call, in order.
			 *
			 * @var array<int, array<string, string>>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param integer|null $answer The canned version.
			 * @param boolean      $fails  Whether the query throws.
			 */
			public function __construct(private ?int $answer, private bool $fails) {
			}

			/**
			 * Filinq's version-in-force query.
			 *
			 * @param string            $templateId The template id.
			 * @param DateTimeInterface $moment     The moment asked about.
			 *
			 * @return integer|null The version in force.
			 */
			public function versionInForceAt(string $templateId, DateTimeInterface $moment): ?int {
				$this->asked[] = ['templateId' => $templateId, 'moment' => $moment->format('Y-m-d H:i:s')];
				if ($this->fails === true) {
					throw new RuntimeException('the chain cannot be read');
				}

				return $this->answer;
			}
		};
	}//end versionChainDouble()

	/**
	 * The template id, the case reference and the context all reach filinq.
	 *
	 * @return void
	 */
	public function testRenderHandsTheTemplateAndCaseToFilinq(): void {
		$this->settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', 'zaken'],
				['case_schema', '', 'zaak'],
			]
		);
		$filinq = $this->givenFilinq(
			['content' => self::PDF_BYTES, 'format' => 'pdf', 'output' => ['fileId' => 7788]]
		);

		$this->adapter()->render('tpl-abc', ['caseId' => 'case-1', 'overrides' => ['decisionType' => 'toekenning']]);

		$calls = $filinq->calls;

		$this->assertCount(1, $calls, 'filinq must be called exactly once per render');
		$this->assertSame('tpl-abc', $calls[0]['templateId']);
		$this->assertSame(
			[['register' => 'zaken', 'schema' => 'zaak', 'id' => 'case-1']],
			$calls[0]['dataRefs'],
			'the case object must be handed to filinq, not just the ad-hoc context'
		);
		$this->assertSame('alice', $calls[0]['options']['userId']);
		$this->assertSame('both', $calls[0]['options']['output']['mode']);
		$this->assertSame('case-1', $calls[0]['options']['adHocData']['caseId']);
	}//end testRenderHandsTheTemplateAndCaseToFilinq()

	/**
	 * The composition describes filinq's bytes, not the render request.
	 *
	 * This is the assertion the mock could never satisfy: it hashed
	 * `[templateId, context]`, so its checksum was a function of the REQUEST.
	 * Here the request is held fixed and only the produced document changes,
	 * and the checksum has to move with it.
	 *
	 * @return void
	 */
	public function testCompositionDescribesTheProducedDocument(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$this->givenFilinq(
			result: [
				'content' => self::PDF_BYTES,
				'format' => 'pdf',
				'output' => ['fileId' => 4242],
				'sha256' => hash('sha256', self::PDF_BYTES),
				'pageCount' => 3,
			]
		);

		$composition = $this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);

		$this->assertSame('4242', $composition['fileId'], 'the fileId must be the one filinq stored');
		$this->assertSame(hash('sha256', self::PDF_BYTES), $composition['checksumSha256']);
		$this->assertSame(expected: 3, actual: $composition['paginas'], message: 'the page count is the one filinq reports, not re-counted');
		$this->assertSame('pdf', $composition['format']);
	}//end testCompositionDescribesTheProducedDocument()

	/**
	 * A filinq that reports no digest or page count is answered from the bytes.
	 *
	 * The checksum is still computed over the produced bytes, and the page
	 * count is zero rather than a guess.
	 *
	 * @return void
	 */
	public function testAResultWithoutDigestOrPageCountIsDescribedFromTheBytes(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$this->givenFilinq(result: ['content' => self::PDF_BYTES, 'format' => 'pdf', 'output' => ['fileId' => 4243], 'sha256' => 'not a digest']);

		$composition = $this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);

		$this->assertSame(expected: hash('sha256', self::PDF_BYTES), actual: $composition['checksumSha256']);
		$this->assertSame(expected: 0, actual: $composition['paginas']);
	}//end testAResultWithoutDigestOrPageCountIsDescribedFromTheBytes()

	/**
	 * A render that produced no stored file is refused, not reported.
	 *
	 * @return void
	 */
	public function testRenderRefusesWhenFilinqStoredNothing(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$this->givenFilinq(['content' => self::PDF_BYTES, 'format' => 'pdf', 'output' => ['fileId' => null]]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/filinq_render_empty/');

		$this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);
	}//end testRenderRefusesWhenFilinqStoredNothing()

	/**
	 * An absent filinq throws rather than answering with a composition.
	 *
	 * @return void
	 */
	public function testRenderRefusesWhenFilinqIsAbsent(): void {
		$this->container->method('get')->willThrowException(
			new class('absent') extends \Exception implements \Psr\Container\NotFoundExceptionInterface {
			}
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/filinq_unavailable/');

		$this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);
	}//end testRenderRefusesWhenFilinqIsAbsent()
	/**
	 * A render with no acting user is refused rather than answered.
	 *
	 * Filinq will not store a generated document without an owning user, so
	 * this render would hand back a composition with a null fileId. Refusing is
	 * the point: a composition naming no file is the mock's failure again.
	 *
	 * @return void
	 */
	public function testRenderRefusesWithoutAnActingUser(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->givenFilinq(['content' => self::PDF_BYTES, 'format' => 'pdf', 'output' => ['fileId' => 1]]);

		$adapter = new FilinqTemplateEngineAdapter(
			$this->container,
			$this->settings,
			$session,
			$this->createMock(LoggerInterface::class),
			$this->engines()
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/user_required/');

		$adapter->render('tpl-abc', ['caseId' => 'case-1']);
	}//end testRenderRefusesWithoutAnActingUser()

	/**
	 * A render with no case id sends no data reference and a plain filename.
	 *
	 * @return void
	 */
	public function testRenderWithoutACaseSendsNoDataRefs(): void {
		$this->settings->method('getConfigValue')->willReturn('zaken');
		$filinq = $this->givenFilinq(
			['content' => 'not a pdf', 'format' => 'html', 'output' => ['fileId' => 12]]
		);

		$composition = $this->adapter()->render('tpl-abc', ['overrides' => []]);

		$this->assertSame([], $filinq->calls[0]['dataRefs']);
		$this->assertSame('beschikking', $filinq->calls[0]['options']['filename']);
		$this->assertSame(expected: 0, actual: $composition['paginas'], message: 'filinq reported no page count');
		$this->assertSame('html', $composition['format']);
	}//end testRenderWithoutACaseSendsNoDataRefs()

	/**
	 * The version reported is the one filinq holds, not a constant.
	 *
	 * The mock answered `v1` for every template on every date, which is not a
	 * version at all. This reads filinq's own value.
	 *
	 * @return void
	 */
	public function testResolveVersionReadsFilinqsTemplateVersion(): void {
		$templates = new class {

			/**
			 * Every template id asked for.
			 *
			 * @var array<int, string>
			 */
			public array $asked = [];

			/**
			 * Filinq's template lookup.
			 *
			 * @param string $id The template id.
			 *
			 * @return array<string, mixed> The template.
			 */
			public function getTemplate(string $id): array {
				$this->asked[] = $id;
				return ['id' => $id, 'name' => 'Beschikking', 'version' => 7];
			}
		};
		$this->bindFilinq(documents: null, templates: $templates);

		$version = $this->adapter()->resolveVersion('tpl-abc', '2026-09-09');

		$this->assertSame(['tpl-abc'], $templates->asked, 'filinq must be asked, not assumed');
		$this->assertSame(
			['templateId' => 'tpl-abc', 'version' => 'v7', 'effectiveDate' => '2026-09-09'],
			$version
		);
	}//end testResolveVersionReadsFilinqsTemplateVersion()

	/**
	 * The version in force is the one filinq names for the end of the date.
	 *
	 * The date used to be echoed back untouched, so a beschikking issued in
	 * March reported whatever the template said today. Filinq answers which
	 * version was the head at a moment; the adapter asks for the last second of
	 * the effective date, so a revision made that morning counts.
	 *
	 * @return void
	 */
	public function testResolveVersionAsksFilinqForTheVersionInForceAtTheEndOfTheDate(): void {
		$templates = $this->templateDouble(['name' => 'Beschikking', '@self' => ['version' => '0.0.9']]);
		$versions = $this->versionChainDouble(answer: 2);
		$this->bindFilinq(documents: null, templates: $templates, versions: $versions);

		$version = $this->adapter()->resolveVersion('tpl-abc', '2026-03-15');

		$this->assertSame(
			[['templateId' => 'tpl-abc', 'moment' => '2026-03-15 23:59:59']],
			$versions->asked,
			'filinq must be asked for this template at the end of the effective date'
		);
		$this->assertSame(
			['templateId' => 'tpl-abc', 'version' => 'v2', 'effectiveDate' => '2026-03-15'],
			$version
		);
	}//end testResolveVersionAsksFilinqForTheVersionInForceAtTheEndOfTheDate()

	/**
	 * A filinq that cannot say falls back to the template's own version.
	 *
	 * A failed query is not a version: the template object's own OpenRegister
	 * version is reported instead, and nothing is invented.
	 *
	 * @return void
	 */
	public function testAFilinqThatCannotSayFallsBackToTheTemplatesOwnVersion(): void {
		$templates = $this->templateDouble(['@self' => ['version' => '0.0.9']]);
		$versions = $this->versionChainDouble(answer: null, fails: true);
		$this->bindFilinq(documents: null, templates: $templates, versions: $versions);

		$version = $this->adapter()->resolveVersion('tpl-abc', '2026-03-15');

		$this->assertCount(expectedCount: 1, haystack: $versions->asked);
		$this->assertSame(expected: '0.0.9', actual: $version['version']);
	}//end testAFilinqThatCannotSayFallsBackToTheTemplatesOwnVersion()

	/**
	 * A chain that answers version 0 or a non-integer names no version: the
	 * template's own version is reported, and a failing chain is logged.
	 *
	 * @return void
	 */
	public function testAChainAnswerThatIsNoVersionFallsBackAndAFailureIsLogged(): void {
		$templates = $this->templateDouble(['@self' => ['version' => '0.0.9']]);
		$this->bindFilinq(documents: null, templates: $templates, versions: $this->versionChainDouble(answer: 0));
		$this->assertSame(expected: '0.0.9', actual: $this->adapter()->resolveVersion('tpl-abc', '2026-03-15')['version']);

		$textual = new class {
			/**
			 * A chain that answers the version as text.
			 *
			 * @param string            $templateId The template id.
			 * @param DateTimeInterface $moment     The moment asked about.
			 *
			 * @return string
			 */
			public function versionInForceAt(string $templateId, DateTimeInterface $moment): string {
				return '3';
			}
		};
		$this->container = $this->createMock(ContainerInterface::class);
		$this->bindFilinq(documents: null, templates: $templates, versions: $textual);
		$this->assertSame(expected: '0.0.9', actual: $this->adapter()->resolveVersion('tpl-abc', '2026-03-15')['version']);

		$this->container = $this->createMock(ContainerInterface::class);
		$this->bindFilinq(documents: null, templates: $templates, versions: $this->versionChainDouble(answer: null, fails: true));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Filinq could not say which version of a beschikking template was in force',
			$this->callback(static fn (array $context): bool => $context['templateId'] === 'tpl-abc' && $context['exception'] === 'the chain cannot be read')
		);
		$adapter = new FilinqTemplateEngineAdapter($this->container, $this->settings, $this->userSession, $logger, $this->engines());
		$this->assertSame(expected: '0.0.9', actual: $adapter->resolveVersion('tpl-abc', '2026-03-15')['version']);
	}//end testAChainAnswerThatIsNoVersionFallsBackAndAFailureIsLogged()

	/**
	 * An effective date that is no calendar day is not asked about: the
	 * template's own version is reported and filinq is never queried.
	 *
	 * @return void
	 */
	public function testAnImpossibleEffectiveDateIsNotAskedAbout(): void {
		$templates = $this->templateDouble(['@self' => ['version' => '0.0.9']]);
		$versions = $this->versionChainDouble(answer: 2);
		$this->bindFilinq(documents: null, templates: $templates, versions: $versions);

		$version = $this->adapter()->resolveVersion('tpl-abc', '2026-02-30');

		$this->assertSame(expected: [], actual: $versions->asked);
		$this->assertSame(expected: '0.0.9', actual: $version['version']);
	}//end testAnImpossibleEffectiveDateIsNotAskedAbout()

	/**
	 * Without a chain, the template's own OpenRegister version is read.
	 *
	 * 🔴 THE BUG THIS PINS. The adapter read `$template['version']`, which
	 * filinq never sets: `getTemplate()` returns an OpenRegister serialisation
	 * that keeps the version under `@self`, and filinq's `template` schema
	 * declares no `version` property. The coalesce to 1 therefore always
	 * fired, and every beschikking in every install recorded version 1. A
	 * template that has never been revised has no chain either, so this is the
	 * common case, not the edge.
	 *
	 * @return void
	 */
	public function testResolveVersionReadsTheVersionOpenRegisterKeepsUnderSelf(): void {
		$templates = $this->templateDouble(['name' => 'Beschikking', '@self' => ['version' => '0.0.4']]);
		$this->bindFilinq(documents: null, templates: $templates, versions: $this->versionChainDouble(answer: null));

		$version = $this->adapter()->resolveVersion('tpl-abc', '2026-09-09');

		$this->assertSame('0.0.4', $version['version'], 'the version filinq holds, not a default');
	}//end testResolveVersionReadsTheVersionOpenRegisterKeepsUnderSelf()

	/**
	 * A template filinq holds no version for at all is refused.
	 *
	 * `v1` is not a safe default on a document a citizen can appeal.
	 *
	 * @return void
	 */
	public function testResolveVersionRefusesATemplateWithNoVersionAnywhere(): void {
		$templates = $this->templateDouble(['name' => 'Beschikking']);
		$this->bindFilinq(documents: null, templates: $templates, versions: $this->versionChainDouble(answer: null));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/filinq_template_unversioned/');

		$this->adapter()->resolveVersion('tpl-abc', '2026-09-09');
	}//end testResolveVersionRefusesATemplateWithNoVersionAnywhere()

	/**
	 * A template filinq does not know is refused, not defaulted.
	 *
	 * @return void
	 */
	public function testResolveVersionRefusesAnUnknownTemplate(): void {
		$templates = new class {

			/**
			 * Filinq's template lookup, for a template that is not there.
			 *
			 * @param string $id The template id.
			 *
			 * @return array<string, mixed> Never returns.
			 */
			public function getTemplate(string $id): array {
				throw new \RuntimeException('not found');
			}
		};
		$this->bindFilinq(documents: null, templates: $templates);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/filinq_template_unknown/');

		$this->adapter()->resolveVersion('tpl-missing', '2026-09-09');
	}//end testResolveVersionRefusesAnUnknownTemplate()

	/**
	 * Resolving a version without filinq is refused rather than guessed.
	 *
	 * @return void
	 */
	public function testResolveVersionRefusesWhenFilinqIsAbsent(): void {
		$this->bindFilinq(documents: null, templates: null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/filinq_unavailable/');

		$this->adapter()->resolveVersion('tpl-abc', '2026-09-09');
	}//end testResolveVersionRefusesWhenFilinqIsAbsent()

	/**
	 * A filinq render that throws is reported as a failure, not a composition.
	 *
	 * @return void
	 */
	public function testRenderRefusesWhenFilinqThrows(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$service = new class {

			/**
			 * Filinq's document generation, which fails here.
			 *
			 * @param string $templateId The template id.
			 * @param array<int, mixed> $dataRefs The OpenRegister references.
			 * @param array<string, mixed> $options The generation options.
			 *
			 * @return array<string, mixed> Never returns.
			 */
			public function generateDocument(string $templateId, array $dataRefs, array $options): array {
				throw new \RuntimeException('template engine exploded');
			}
		};
		$this->bindFilinq(documents: $service, templates: null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/filinq_render_failed: template engine exploded/');

		$this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);
	}//end testRenderRefusesWhenFilinqThrows()

	/**
	 * The engine the case type names for the template reaches filinq.
	 *
	 * @return void
	 */
	public function testRenderHandsTheTemplatesEngineToFilinq(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$this->engine = 'vendor:smartdocuments';
		$filinq = $this->givenFilinq(
			['content' => self::PDF_BYTES, 'format' => 'pdf', 'output' => ['fileId' => 41]]
		);

		$composition = $this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);

		$this->assertSame('vendor:smartdocuments', $filinq->calls[0]['options']['engine']);
		$this->assertSame('41', $composition['fileId']);
	}//end testRenderHandsTheTemplatesEngineToFilinq()

	/**
	 * A vendor render that answers pending composes the beschikking with the
	 * vendor's job id and no document: the document arrives when filinq
	 * announces the settled render.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function testAPendingVendorRenderComposesWithItsJobAndNoDocument(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$this->engine = 'vendor:smartdocuments';
		$this->givenFilinq(
			result: [
				'status' => 'pending',
				'engine' => 'vendor:smartdocuments',
				'vendorJobId' => 'job-77',
				'content' => '',
				'format' => 'pdf',
				'output' => ['mode' => 'files', 'fileId' => null],
			]
		);

		$composition = $this->adapter()->render(templateId: 'tpl-abc', context: ['caseId' => 'case-1']);

		$this->assertSame(
			expected: ['format' => 'pdf', 'engine' => 'vendor:smartdocuments', 'vendorJobId' => 'job-77', 'status' => 'pending', 'paginas' => 0],
			actual: $composition
		);
	}//end testAPendingVendorRenderComposesWithItsJobAndNoDocument()

	/**
	 * A vendor answer with neither a job nor a document is refused, never composed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function testAVendorAnswerWithoutJobOrDocumentIsRefused(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$this->engine = 'vendor:smartdocuments';
		$this->givenFilinq(result: ['status' => 'pending', 'content' => '', 'output' => ['fileId' => null]]);

		$this->expectException(exception: \RuntimeException::class);
		$this->expectExceptionMessage(message: 'filinq_render_empty');

		$this->adapter()->render(templateId: 'tpl-abc', context: ['caseId' => 'case-1']);
	}//end testAVendorAnswerWithoutJobOrDocumentIsRefused()

	/**
	 * A template on filinq's own engine says so to filinq.
	 *
	 * @return void
	 */
	public function testRenderHandsFilinqItsOwnEngineByDefault(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$filinq = $this->givenFilinq(
			['content' => self::PDF_BYTES, 'format' => 'pdf', 'output' => ['fileId' => 42]]
		);

		$this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);

		$this->assertSame('filinq', $filinq->calls[0]['options']['engine']);
	}//end testRenderHandsFilinqItsOwnEngineByDefault()

	/**
	 * An unreachable vendor fails with its name, and no composition is returned.
	 *
	 * @return void
	 */
	public function testAnUnreachableVendorIsRefusedByName(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$this->engine = 'vendor:xential';
		$service = new class {

			/**
			 * Filinq's document generation, whose vendor is down here.
			 *
			 * @param string $templateId The template id.
			 * @param array<int, mixed> $dataRefs The OpenRegister references.
			 * @param array<string, mixed> $options The generation options.
			 *
			 * @return array<string, mixed> Never returns.
			 */
			public function generateDocument(string $templateId, array $dataRefs, array $options): array {
				throw new \RuntimeException('connection refused');
			}
		};
		$this->bindFilinq(documents: $service, templates: null);

		try {
			$this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);
			$this->fail('an unreachable vendor must not produce a composition');
		} catch (RuntimeException $e) {
			$this->assertSame('Xential is niet bereikbaar', $e->getMessage());
			$this->assertSame('connection refused', $e->getPrevious()?->getMessage());
		}
	}//end testAnUnreachableVendorIsRefusedByName()

	/**
	 * A vendor source the fleet has no display name for is named by its slug.
	 *
	 * @return void
	 */
	public function testAnUnknownVendorIsNamedBySlug(): void {
		$this->settings->method('getConfigValue')->willReturn('');
		$this->engine = 'vendor:acme-docs';
		$service = new class {

			/**
			 * Filinq's document generation, whose vendor is down here.
			 *
			 * @param string $templateId The template id.
			 * @param array<int, mixed> $dataRefs The OpenRegister references.
			 * @param array<string, mixed> $options The generation options.
			 *
			 * @return array<string, mixed> Never returns.
			 */
			public function generateDocument(string $templateId, array $dataRefs, array $options): array {
				throw new \RuntimeException('timeout');
			}
		};
		$this->bindFilinq(documents: $service, templates: null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('acme-docs is niet bereikbaar');

		$this->adapter()->render('tpl-abc', ['caseId' => 'case-1']);
	}//end testAnUnknownVendorIsNamedBySlug()

}//end class
