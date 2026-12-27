<?php

/**
 * CaseDateNormaliser edge-case unit tests
 *
 * A DateTime handed in instead of text, a value the pattern admits but PHP
 * cannot build, the refusal text for a non-string value, the stored "now",
 * and every way the engine calendar and the tenant can fail to answer a zone.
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
 *
 * @spec openspec/specs/case-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TenantConfigurationService;
use OCA\Dossiq\Service\TenantContext;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge cases of CaseDateNormaliser.
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
class CaseDateNormaliserEdgesTest extends TestCase {

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Create the logger every test asserts on.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Build a normaliser.
	 *
	 * @param TenantContext|null $context The tenant context; unbound when null.
	 * @param TenantConfigurationService|null $config The tenant configuration; answers nothing when null.
	 * @param mixed $engine What the settings service hands back for the engine calendar class,
	 *        or a Throwable it throws.
	 *
	 * @return CaseDateNormaliser
	 */
	private function normaliser(
		?TenantContext $context = null,
		?TenantConfigurationService $config = null,
		mixed $engine = null,
	): CaseDateNormaliser {
		if ($context === null) {
			$context = $this->createMock(originalClassName: TenantContext::class);
			$context->method('isBound')->willReturn(false);
		}

		if ($config === null) {
			$config = $this->createMock(originalClassName: TenantConfigurationService::class);
		}

		$settings = $this->createMock(originalClassName: SettingsService::class);
		if ($engine instanceof \Throwable) {
			$settings->method('getOpenRegisterClass')->willThrowException($engine);
		} else {
			$settings->method('getOpenRegisterClass')->willReturn($engine);
		}

		$settings->method('getConfigValue')->willReturn('Europe/Berlin');

		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-03-10T11:15:30+00:00'));

		return new CaseDateNormaliser(
			tenantContext: $context,
			tenantConfiguration: $config,
			settingsService: $settings,
			logger: $this->logger,
			time: $clock,
		);
	}//end normaliser()

	/**
	 * A tenant context bound to `tenant-9`.
	 *
	 * @return TenantContext&MockObject
	 */
	private function boundTenant(): TenantContext {
		$context = $this->createMock(originalClassName: TenantContext::class);
		$context->method('isBound')->willReturn(true);
		$context->method('getTenantId')->willReturn('tenant-9');

		return $context;
	}//end boundTenant()

	/**
	 * Alias the engine calendar class into existence for this process.
	 *
	 * @return void
	 */
	private function engineClassExists(): void {
		if (class_exists(CaseDateNormaliser::ENGINE_CALENDAR_CLASS) === false) {
			class_alias(CaseDateNormaliserEdgesEngineName::class, CaseDateNormaliser::ENGINE_CALENDAR_CLASS);
		}
	}//end engineClassExists()

	/**
	 * A DateTime object is taken as the instant it is, re-read in the administered zone.
	 *
	 * @return void
	 */
	public function testADateTimeObjectKeepsItsInstantInTheAdministeredZone(): void {
		$moment = new DateTime('2028-01-31 09:00:00', new DateTimeZone('UTC'));

		$parsed = $this->normaliser()->tryParse(value: $moment);

		self::assertInstanceOf(DateTimeImmutable::class, $parsed);
		self::assertSame('Europe/Berlin', $parsed->getTimezone()->getName());
		self::assertSame('2028-01-31T10:00:00+01:00', $parsed->format(DATE_ATOM));
		self::assertSame($moment->getTimestamp(), $parsed->getTimestamp());
	}//end testADateTimeObjectKeepsItsInstantInTheAdministeredZone()

	/**
	 * A value the pattern admits but PHP cannot build reads as absent and is refused on a write.
	 *
	 * @return void
	 */
	public function testAPatternMatchWithAnImpossibleTimeIsRefused(): void {
		$normaliser = $this->normaliser();

		self::assertNull($normaliser->tryParse(value: '2028-01-31T25:00'));
		self::assertNull($normaliser->toCalendarDateOrNull(value: '2028-01-31T10:00:00+99:99'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('deadline is not a date this system can read. Use an ISO 8601 value, '
			. 'for example 2028-01-31 or 2028-01-31T09:00:00+01:00. Received: "2028-01-31T25:00"');
		$normaliser->parse(value: '2028-01-31T25:00', field: 'deadline');
	}//end testAPatternMatchWithAnImpossibleTimeIsRefused()

	/**
	 * A null value is named as "no value" in the refusal.
	 *
	 * @return void
	 */
	public function testANullValueIsDescribedAsNoValue(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Received: no value');
		$this->normaliser()->toMoment(value: null, field: 'startDate');
	}//end testANullValueIsDescribedAsNoValue()

	/**
	 * A non-string value is named by its type, never echoed.
	 *
	 * @return void
	 */
	public function testANonStringValueIsDescribedByItsType(): void {
		try {
			$this->normaliser()->toCalendarDate(value: 20280131, field: 'endDate');
			self::fail('An integer must be refused.');
		} catch (InvalidArgumentException $exception) {
			self::assertStringEndsWith('Received: int', $exception->getMessage());
			self::assertStringStartsWith('endDate is not a date', $exception->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Received: array');
		$this->normaliser()->parse(value: ['2028-01-31'], field: 'endDate');
	}//end testANonStringValueIsDescribedByItsType()

	/**
	 * Now as a stored moment is the clock's instant, ATOM in the administered zone.
	 *
	 * @return void
	 */
	public function testNowAsMomentIsTheClockInTheAdministeredZone(): void {
		self::assertSame('2026-03-10T12:15:30+01:00', $this->normaliser()->nowAsMoment());
	}//end testNowAsMomentIsTheClockInTheAdministeredZone()

	/**
	 * A bound tenant whose configuration is not an array answers no zone, so the fallback is used and logged.
	 *
	 * @return void
	 */
	public function testABoundTenantWithoutConfigurationFallsBack(): void {
		$config = $this->createMock(originalClassName: TenantConfigurationService::class);
		$config->expects($this->once())->method('getConfig')->with('tenant-9')->willReturn(null);

		$this->logger->expects($this->never())->method('debug');
		$this->logger->expects($this->once())->method('info')->with(
			'Dossiq: no working calendar and no tenant time zone, case dates use Europe/Amsterdam'
		);

		$normaliser = $this->normaliser(context: $this->boundTenant(), config: $config);

		self::assertSame('Europe/Amsterdam', $normaliser->timeZone()->getName());
		// The zone is resolved once per request: a second read asks nobody and logs nothing.
		self::assertSame('Europe/Amsterdam', $normaliser->timeZone()->getName());
	}//end testABoundTenantWithoutConfigurationFallsBack()

	/**
	 * A tenant lookup that throws is logged at debug and the fallback zone answers.
	 *
	 * @return void
	 */
	public function testATenantThatThrowsIsLoggedAndFallsBack(): void {
		$config = $this->createMock(originalClassName: TenantConfigurationService::class);
		$config->method('getConfig')->willThrowException(new RuntimeException('tenant store down'));

		$this->logger->expects($this->once())->method('debug')->with(
			'Dossiq: the tenant did not answer a time zone',
			['error' => 'tenant store down']
		);
		$this->logger->expects($this->once())->method('info');

		self::assertSame(
			'Europe/Amsterdam',
			$this->normaliser(context: $this->boundTenant(), config: $config)->timeZone()->getName()
		);
	}//end testATenantThatThrowsIsLoggedAndFallsBack()

	/**
	 * A tenant zone that is not a string is not accepted.
	 *
	 * @return void
	 */
	public function testANonStringTenantZoneIsRefused(): void {
		$config = $this->createMock(originalClassName: TenantConfigurationService::class);
		$config->method('getConfig')->willReturn(['timezone' => ['Europe/Berlin']]);

		$this->logger->expects($this->once())->method('info');

		self::assertSame(
			'Europe/Amsterdam',
			$this->normaliser(context: $this->boundTenant(), config: $config)->timeZone()->getName()
		);
	}//end testANonStringTenantZoneIsRefused()

	/**
	 * An engine lookup that throws is logged at debug and the tenant zone answers.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAnEngineCalendarThatThrowsIsLoggedAndTheTenantAnswers(): void {
		$this->engineClassExists();

		$this->logger->expects($this->once())->method('debug')->with(
			'Dossiq: the engine working calendar did not answer a time zone',
			['error' => 'container exploded']
		);
		$this->logger->expects($this->never())->method('info');

		self::assertSame(
			'Europe/Berlin',
			$this->normaliser(engine: new RuntimeException('container exploded'))->timeZone()->getName()
		);
	}//end testAnEngineCalendarThatThrowsIsLoggedAndTheTenantAnswers()

	/**
	 * An engine class the container cannot build, or one without `resolve()`, answers no zone.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAnEngineServiceThatIsMissingOrCannotResolveAnswersNoZone(): void {
		$this->engineClassExists();
		$this->logger->expects($this->never())->method('debug');

		self::assertSame('Europe/Berlin', $this->normaliser(engine: null)->timeZone()->getName());
		self::assertSame('Europe/Berlin', $this->normaliser(engine: new \stdClass())->timeZone()->getName());
	}//end testAnEngineServiceThatIsMissingOrCannotResolveAnswersNoZone()

	/**
	 * A calendar that is not an object, or states no zone accessor, answers no zone.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAnEngineCalendarWithoutAZoneAnswersNoZone(): void {
		$this->engineClassExists();
		$this->logger->expects($this->never())->method('debug');

		$noObject = new CaseDateNormaliserEdgesEngineName(calendar: 'nl-national');
		self::assertSame('Europe/Berlin', $this->normaliser(engine: $noObject)->timeZone()->getName());
		self::assertSame(1, $noObject->resolved);

		$noAccessor = new CaseDateNormaliserEdgesEngineName(calendar: new \stdClass());
		self::assertSame('Europe/Berlin', $this->normaliser(engine: $noAccessor)->timeZone()->getName());
		self::assertSame(1, $noAccessor->resolved);
	}//end testAnEngineCalendarWithoutAZoneAnswersNoZone()
}//end class

/**
 * Stands in for the engine's WorkingCalendarService; aliased to its name per process.
 */
class CaseDateNormaliserEdgesEngineName {
	/**
	 * How often `resolve()` was asked.
	 *
	 * @var integer
	 */
	public int $resolved = 0;

	/**
	 * Constructor.
	 *
	 * @param mixed $calendar What `resolve()` answers.
	 */
	public function __construct(private readonly mixed $calendar = null) {
	}//end __construct()

	/**
	 * Resolve the calendar.
	 *
	 * @param string|null $calendarSlug The calendar slug.
	 * @param string|null $organisation The organisation.
	 *
	 * @return mixed The configured calendar.
	 */
	public function resolve(?string $calendarSlug, ?string $organisation): mixed {
		$this->resolved++;
		return $this->calendar;
	}//end resolve()
}//end class
