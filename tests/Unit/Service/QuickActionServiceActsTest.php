<?php

/**
 * Unit tests for QuickActionService: the KCC quick actions and their refusals.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\CaseType\CaseTypeReferenceResolver;
use OCA\Dossiq\Service\ContactMomentService;
use OCA\Dossiq\Service\QuickActionService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermTimerService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Status feedback, a new case, a complaint, a call back, and what each refuses.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\QuickActionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CastArray::class)]
final class QuickActionServiceActsTest extends TestCase {

	/**
	 * Objects saved.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The contact moment double, to check the activity noted.
	 *
	 * @var ContactMomentService&\PHPUnit\Framework\MockObject\MockObject
	 */
	private ContactMomentService $moments;

	/**
	 * A store double: find answers $case (or throws), save answers $answer (or throws).
	 *
	 * @param mixed $case   What find answers, or a Throwable.
	 * @param mixed $answer What save answers, or a Throwable.
	 *
	 * @return object
	 */
	private function store(mixed $case=[], mixed $answer=['id' => 'new-1']): object {
		$test = $this;
		return new class($test, $case, $answer) {
			public function __construct(private QuickActionServiceActsTest $test, private mixed $case, private mixed $answer) {
			}
			public function find(string $id, object $options): mixed {
				if ($this->case instanceof \Throwable) {
					throw $this->case;
				}
				return $this->case;
			}
			public function saveObject(array $object, object $options): mixed {
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}
				$this->test->saved($object + ['@target' => [$options->target->register, $options->target->schema]]);
				return $this->answer;
			}
		};
	}//end store()

	/**
	 * Record a save.
	 *
	 * @param array<string, mixed> $object The saved object.
	 *
	 * @return void
	 */
	public function saved(array $object): void {
		$this->saved[] = $object;
	}//end saved()

	/**
	 * The service over a store, a case type resolver and a fixed calendar.
	 *
	 * @param ?object               $store   The object service, or null for none.
	 * @param array<string, string> $config  Config values.
	 * @param ?LoggerInterface      $logger  The logger.
	 * @param ?TermTimerService     $timer   The term timer.
	 * @param string                $typeId  The case type id the resolver answers.
	 * @param string                $initial The initial status it answers.
	 *
	 * @return QuickActionService
	 */
	private function service(?object $store, array $config=['register' => '21', 'case_schema' => '113'], ?LoggerInterface $logger=null, ?TermTimerService $timer=null, string $typeId='ct-1', string $initial='st-1'): QuickActionService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key) => ($config[$key] ?? ''));
		$dates = $this->createMock(CaseDateNormaliser::class);
		$dates->method('todayAsCalendarDate')->willReturn('2026-12-07');
		$dates->method('nowAsMoment')->willReturn('2026-12-07T11:00:00+01:00');
		$dates->method('today')->willReturn(new DateTimeImmutable('2026-12-07'));
		$dates->method('formatCalendarDate')->willReturnCallback(static fn (\DateTimeInterface $moment): string => $moment->format('Y-m-d'));
		$types = $this->createMock(CaseTypeReferenceResolver::class);
		$types->method('resolve')->willReturnCallback(static fn (string $reference): array => ['ref' => $reference]);
		$types->method('idOf')->willReturn($typeId);
		$types->method('initialStatusOf')->willReturn($initial);
		$this->moments = $this->createMock(ContactMomentService::class);

		return new QuickActionService($settings, $this->moments, ($logger ?? $this->createMock(LoggerInterface::class)), $dates, $types, $timer);
	}//end service()

	/**
	 * Status feedback drafts a sentence from the case's title and status, with defaults.
	 *
	 * @return void
	 */
	public function testStatusFeedbackDraftsASentence(): void {
		self::assertSame(
			['caseId' => 'c-1', 'draftText' => 'Uw aanvraag "Dakkapel" heeft op dit moment de status: In behandeling. Wij houden u op de hoogte van de voortgang.', 'status' => 'In behandeling'],
			$this->service($this->store(['title' => 'Dakkapel', 'status' => 'In behandeling']))->executeStatusTerugkoppelen('c-1')
		);
		self::assertStringContainsString('"Kapvergunning" heeft op dit moment de status: unknown', $this->service($this->store(['titel' => 'Kapvergunning']))->executeStatusTerugkoppelen('c-1')['draftText']);
		self::assertStringContainsString('"uw aanvraag"', $this->service($this->store([]))->executeStatusTerugkoppelen('c-1')['draftText']);
	}//end testStatusFeedbackDraftsASentence()

	/**
	 * Status feedback refuses no case id, a case that cannot be found, and a missing store or schema.
	 *
	 * @return void
	 */
	public function testStatusFeedbackRefusals(): void {
		foreach ([
			'caseId is required'           => [$this->store(), '', ['register' => '21', 'case_schema' => '113']],
			'Case not found'               => [$this->store(new RuntimeException('404')), 'c', ['register' => '21', 'case_schema' => '113']],
			'OpenRegister is not available' => [null, 'c', ['register' => '21', 'case_schema' => '113']],
			'Case schema is not configured' => [$this->store(), 'c', ['register' => '21']],
		] as $message => [$store, $caseId, $config]) {
			try {
				$this->service($store, $config)->executeStatusTerugkoppelen($caseId);
				$this->fail('no refusal: ' . $message);
			} catch (RuntimeException $e) {
				self::assertSame($message, $e->getMessage());
			}
		}
	}//end testStatusFeedbackRefusals()

	/**
	 * A new case is saved with its type, initial status, initiator, channel, today and the details.
	 *
	 * @return void
	 */
	public function testANewCaseIsSaved(): void {
		self::assertSame(['caseId' => 'u-2'], $this->service($this->store([], ['uuid' => 'u-2']))->executeNieuweZaak(' melding ', 'bsn-1', []));
		self::assertSame(
			['caseType' => 'ct-1', 'status' => 'st-1', 'intakeChannel' => 'phone', 'initiatorType' => 'person', 'initiatorSourceId' => 'bsn-1', 'startDate' => '2026-12-07', 'title' => 'Melding via KCC: melding', 'description' => '', '@target' => ['21', '113']],
			$this->saved[0]
		);

		$this->service($this->store(), initial: '')->executeNieuweZaak('melding', 'b', ['title' => 'Losse stoeptegel', 'description' => 'Kerkstraat 4']);
		self::assertArrayNotHasKey('status', $this->saved[1]);
		self::assertSame(['Losse stoeptegel', 'Kerkstraat 4'], [$this->saved[1]['title'], $this->saved[1]['description']]);
	}//end testANewCaseIsSaved()

	/**
	 * A new case refuses an empty type, an unknown type and a failing save (logged).
	 *
	 * @return void
	 */
	public function testANewCaseRefusals(): void {
		try {
			$this->service($this->store())->executeNieuweZaak('  ', 'b', []);
			$this->fail('empty type accepted');
		} catch (RuntimeException $e) {
			self::assertSame('zaaktype is required', $e->getMessage());
		}

		try {
			$this->service($this->store(), typeId: '')->executeNieuweZaak('onbekend', 'b', []);
			$this->fail('unknown type accepted');
		} catch (RuntimeException $e) {
			self::assertSame('No case type answers to "onbekend"', $e->getMessage());
		}

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq: failed to create case via quick-action: down', ['app' => 'dossiq']);
		$this->expectExceptionMessage('Could not create case');
		$this->service($this->store([], new RuntimeException('down')), logger: $logger)->executeNieuweZaak('melding', 'b', []);
	}//end testANewCaseRefusals()

	/**
	 * A complaint is saved six weeks out (rolled by the term timer), related to the case, and noted on it.
	 *
	 * @return void
	 */
	public function testAComplaintIsRegisteredAndNoted(): void {
		$timer = $this->createMock(TermTimerService::class);
		$timer->method('rollTermEndFor')->willReturnCallback(static fn (\DateTimeInterface $date): \DateTimeInterface => $date->modify('+1 day'));
		$service = $this->service($this->store([], ['id' => 'kl-9']), timer: $timer);
		$this->moments->expects($this->once())->method('recordActivity')->with('c-1', '', 'klacht_geregistreerd', 'KCC', 'Klacht geregistreerd als zaak kl-9');

		self::assertSame(['klachtCaseId' => 'kl-9', 'deadline' => '2027-01-19'], $service->executeKlachtRegistreren('c-1', ' Te lang gewacht ', 'bsn-1'));
	}//end testAComplaintIsRegisteredAndNoted()

	/**
	 * Without a term timer the deadline is 42 days out; the record is the complaint case type, in case schema fields only.
	 *
	 * @return void
	 */
	public function testAComplaintWithoutTimerIsFortyTwoDaysOut(): void {
		$service = $this->service($this->store([], ['id' => 'kl-1']));
		$this->moments->expects($this->never())->method('recordActivity');

		self::assertSame('2027-01-18', $service->executeKlachtRegistreren('', 'x', 'b')['deadline']);
		self::assertSame(['Klacht (Awb 9:1)', 'x', 'b', '2027-01-18'], [$this->saved[0]['title'], $this->saved[0]['description'], $this->saved[0]['initiatorSourceId'], $this->saved[0]['deadline']]);
		self::assertArrayNotHasKey('gerelateerdeZaak', $this->saved[0]);
	}//end testAComplaintWithoutTimerIsFortyTwoDaysOut()

	/**
	 * A complaint refuses an empty summary; a failing save is logged and refused; a save without id notes nothing.
	 *
	 * @return void
	 */
	public function testAComplaintRefusals(): void {
		try {
			$this->service($this->store())->executeKlachtRegistreren('c', '  ', 'b');
			$this->fail('empty summary accepted');
		} catch (RuntimeException $e) {
			self::assertSame('Klacht samenvatting is required', $e->getMessage());
		}

		$service = $this->service($this->store([], []));
		$this->moments->expects($this->never())->method('recordActivity');
		self::assertSame('', $service->executeKlachtRegistreren('c', 's', 'b')['klachtCaseId']);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq: failed to register klacht: down', ['app' => 'dossiq']);
		$this->expectExceptionMessage('Could not register klacht');
		$this->service($this->store([], new RuntimeException('down')), logger: $logger)->executeKlachtRegistreren('c', 's', 'b');
	}//end testAComplaintRefusals()

	/**
	 * A call back is logged and answered with the moment it was scheduled.
	 *
	 * @return void
	 */
	public function testACallBackIsScheduled(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('Dossiq: callback scheduled', ['app' => 'dossiq', 'burgerId' => 'bsn-1', 'window' => 'middag']);

		self::assertSame(
			['burgerId' => 'bsn-1', 'window' => 'middag', 'scheduledAt' => '2026-12-07T11:00:00+01:00'],
			$this->service(null, logger: $logger)->executeBelTerug('bsn-1', 'middag')
		);
	}//end testACallBackIsScheduled()

	/**
	 * A registered complaint is linked to the case it is about (aard onderwerp); a refused link leaves the complaint standing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md
	 */
	public function testAComplaintIsLinkedToItsCase(): void {
		$base = $this->service($this->store([], ['id' => 'k-1']));
		$relations = $this->createMock(\OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface::class);
		$relations->expects($this->once())->method('addRelation')
			->with(caseId: 'k-1', targetId: 'case-1', natureRelationship: 'onderwerp')
			->willReturn(['ok' => false, 'reason' => 'not readable']);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Dossiq: the klacht could not be linked to its case', ['case' => 'case-1', 'klacht' => 'k-1', 'reason' => 'not readable']);

		$service = new QuickActionService(
			...array_merge($this->constructorArgs(service: $base), ['logger' => $logger, 'relations' => $relations])
		);

		self::assertSame('k-1', $service->executeKlachtRegistreren('case-1', 'Te lang gewacht', 'bsn-1')['klachtCaseId']);
	}//end testAComplaintIsLinkedToItsCase()

	/**
	 * A relation service that throws is logged with its message; the complaint still stands.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md
	 */
	public function testAFailingLinkIsLoggedNotRaised(): void {
		$base = $this->service($this->store([], ['id' => 'k-2']));
		$relations = $this->createMock(\OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface::class);
		$relations->expects($this->once())->method('addRelation')->willThrowException(new RuntimeException('register down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Dossiq: the klacht could not be linked to its case', ['case' => 'case-2', 'klacht' => 'k-2', 'reason' => 'register down']);

		$service = new QuickActionService(
			...array_merge($this->constructorArgs(service: $base), ['logger' => $logger, 'relations' => $relations])
		);

		self::assertSame('k-2', $service->executeKlachtRegistreren('case-2', 'Geen reactie', 'bsn-1')['klachtCaseId']);
	}//end testAFailingLinkIsLoggedNotRaised()

	/**
	 * The constructor arguments a built service holds, by name.
	 *
	 * @param QuickActionService $service The service.
	 *
	 * @return array<string, mixed> The arguments.
	 */
	private function constructorArgs(QuickActionService $service): array {
		$args = [];
		foreach ((new \ReflectionClass(QuickActionService::class))->getConstructor()->getParameters() as $parameter) {
			$property = new \ReflectionProperty(QuickActionService::class, $parameter->getName());
			$args[$parameter->getName()] = $property->getValue($service);
		}

		return $args;
	}//end constructorArgs()
}//end class
