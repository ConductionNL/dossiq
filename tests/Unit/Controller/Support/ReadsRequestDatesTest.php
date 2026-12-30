<?php

/**
 * An optional request date: empty is absent, a bad value is a 400, a good one is parsed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Controller\Support\ReadsJsonRequests;
use OCA\Dossiq\Controller\Support\ReadsRequestDates;
use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Controller\Support\ReadsRequestDates::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ReadsJsonRequests::class)]
class ReadsRequestDatesTest extends TestCase {

	/**
	 * A controller using the trait, over a normaliser that accepts only '2026-12-19'.
	 *
	 * @return object
	 */
	private function controller(): object {
		$dates = $this->createMock(CaseDateNormaliserInterface::class);
		$dates->method('parse')->willReturnCallback(
			static function (mixed $value, string $field): DateTimeImmutable {
				if ($value !== '2026-12-19') {
					throw new InvalidArgumentException($field.' is not a date');
				}

				return new DateTimeImmutable('2026-12-19T00:00:00Z');
			}
		);
		$dates->method('toCalendarDate')->willReturnCallback(
			static function (mixed $value, string $field): string {
				if ($value !== '2026-12-19T10:00:00+01:00') {
					throw new InvalidArgumentException($field.' is not a date');
				}

				return '2026-12-19';
			}
		);

		return new class ($dates) {
			use ReadsJsonRequests;
			use ReadsRequestDates;

			public function __construct(private readonly CaseDateNormaliserInterface $dates) {
			}

			public function date(string $value): DateTimeImmutable|JSONResponse|null {
				return $this->optionalRequestDate(dates: $this->dates, value: $value, field: 'until');
			}

			public function calendarDate(string $value): string|JSONResponse {
				return $this->optionalRequestCalendarDate(dates: $this->dates, value: $value, field: 'until');
			}
		};
	}

	/**
	 * An empty value is no date, a good one is parsed, a bad one answers 400 naming the field.
	 *
	 * @return void
	 */
	public function testOptionalRequestDate(): void {
		$controller = $this->controller();

		$this->assertNull($controller->date(''));
		$this->assertEquals(new DateTimeImmutable('2026-12-19T00:00:00Z'), $controller->date('2026-12-19'));

		$refused = $controller->date('tomorrow-ish');
		$this->assertInstanceOf(JSONResponse::class, $refused);
		$this->assertSame(400, $refused->getStatus());
		$this->assertStringContainsString('until is not a date', json_encode($refused->getData()));
	}

	/**
	 * An empty value stays empty, a good one becomes its calendar date, a bad one answers 400.
	 *
	 * @return void
	 */
	public function testOptionalRequestCalendarDate(): void {
		$controller = $this->controller();

		$this->assertSame('', $controller->calendarDate(''));
		$this->assertSame('2026-12-19', $controller->calendarDate('2026-12-19T10:00:00+01:00'));

		$refused = $controller->calendarDate('not a date');
		$this->assertInstanceOf(JSONResponse::class, $refused);
		$this->assertSame(400, $refused->getStatus());
	}
}
