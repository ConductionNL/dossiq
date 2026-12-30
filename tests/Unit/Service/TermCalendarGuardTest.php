<?php

/**
 * Tests for TermCalendarGuard: a term that names a working calendar binds only
 * when that calendar resolves.
 *
 * An unreadable calendar and a calendar that says "working day" are opposite
 * answers, so every way the name can fail to resolve is asserted to be a
 * refusal with the same rule, sentence and status, and the cause kept.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\TermCalendarGuard;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The calendar a term names must resolve.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\TermCalendarGuard::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class TermCalendarGuardTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A calendar engine answering resolve() with the given callable.
	 *
	 * @param callable(string, ?string): mixed $resolve The answer.
	 *
	 * @return object
	 */
	private function calendars(callable $resolve): object {
		return new class($resolve) {
			/**
			 * The resolve calls made.
			 *
			 * @var array<int, array{0: string, 1: ?string}>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $resolve The answer.
			 */
			public function __construct(private $resolve) {
			}//end __construct()

			/**
			 * Resolve a calendar.
			 *
			 * @param string      $calendarSlug The slug.
			 * @param string|null $organisation The organisation.
			 *
			 * @return mixed
			 */
			public function resolve(string $calendarSlug, ?string $organisation): mixed {
				$this->calls[] = [$calendarSlug, $organisation];
				return ($this->resolve)($calendarSlug, $organisation);
			}//end resolve()
		};
	}//end calendars()

	/**
	 * Assert the call is refused for this slug and reason, and return the refusal.
	 *
	 * @param callable $call    The guarded call.
	 * @param string   $slug    The slug in the sentence.
	 * @param string   $because The logged reason.
	 *
	 * @return RefusedException
	 */
	private function assertRefused(callable $call, string $slug, string $because): RefusedException {
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq termijn: a term names a working calendar that does not resolve, so binding is refused',
			['calendar' => $slug, 'because' => $because]
		);

		try {
			$call();
		} catch (RefusedException $e) {
			self::assertSame('term-calendar-unresolved', $e->getRule());
			self::assertSame('The working calendar "' . $slug . '" could not be read, so this term was not bound.', $e->getSentence());
			self::assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
			return $e;
		}

		self::fail('expected a refusal');
	}//end assertRefused()

	/**
	 * A term without a calendar, or with a blank one, needs no engine at all.
	 *
	 * @return void
	 */
	public function testNoNamedCalendarNeedsNothing(): void {
		$this->logger->expects($this->never())->method('warning');
		$guard = new TermCalendarGuard(logger: $this->logger);

		$guard->requireNamedCalendarResolves(calendarSlug: null, organisation: 'org-1', calendars: null);
		$guard->requireNamedCalendarResolves(calendarSlug: '  ', organisation: 'org-1', calendars: null);

		$this->addToAssertionCount(1);
	}//end testNoNamedCalendarNeedsNothing()

	/**
	 * A calendar that resolves binds, asked by its trimmed slug and the organisation.
	 *
	 * @return void
	 */
	public function testAResolvingCalendarBinds(): void {
		$this->logger->expects($this->never())->method('warning');
		$calendars = $this->calendars(static fn (string $slug, ?string $org): array => ['slug' => $slug]);

		(new TermCalendarGuard(logger: $this->logger))->requireNamedCalendarResolves(calendarSlug: ' nl-gemeente ', organisation: 'org-1', calendars: $calendars);

		self::assertSame([['nl-gemeente', 'org-1']], $calendars->calls);
	}//end testAResolvingCalendarBinds()

	/**
	 * Without OpenRegister a named calendar is refused.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterANamedCalendarIsRefused(): void {
		$guard = new TermCalendarGuard(logger: $this->logger);

		$e = $this->assertRefused(
			call: static fn () => $guard->requireNamedCalendarResolves(calendarSlug: 'nl-gemeente', organisation: null, calendars: null),
			slug: 'nl-gemeente',
			because: 'OpenRegister is not installed'
		);

		self::assertNull($e->getPrevious());
	}//end testWithoutOpenRegisterANamedCalendarIsRefused()

	/**
	 * An unknown calendar is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownCalendarIsRefused(): void {
		$guard = new TermCalendarGuard(logger: $this->logger);
		$calendars = $this->calendars(static fn (string $slug, ?string $org): mixed => null);

		$this->assertRefused(
			call: static fn () => $guard->requireNamedCalendarResolves(calendarSlug: 'nope', organisation: 'org-1', calendars: $calendars),
			slug: 'nope',
			because: 'the engine knows no calendar by that name'
		);
	}//end testAnUnknownCalendarIsRefused()

	/**
	 * An unreadable calendar is refused, never read as "working day", with the cause kept.
	 *
	 * @return void
	 */
	public function testAnUnreadableCalendarIsRefusedWithItsCause(): void {
		$guard = new TermCalendarGuard(logger: $this->logger);
		$cause = new RuntimeException('db down');
		$calendars = $this->calendars(static fn (string $slug, ?string $org): mixed => throw $cause);

		$e = $this->assertRefused(
			call: static fn () => $guard->requireNamedCalendarResolves(calendarSlug: 'nl-gemeente', organisation: 'org-1', calendars: $calendars),
			slug: 'nl-gemeente',
			because: 'the engine calendar could not be read'
		);

		self::assertSame($cause, $e->getPrevious());
	}//end testAnUnreadableCalendarIsRefusedWithItsCause()
}//end class
