<?php

/**
 * Unit tests for OpenRegisterArchivalAdapter where OpenRegister's TmloService is
 * present: its verdict on the bewaartermijn wins, and a failing or absent
 * service falls back to the local ISO-8601 parse.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\OpenRegisterArchivalAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The bewaartermijn checked through OpenRegister's TmloService.
 *
 * In separate processes, so the TmloService alias does not leak into tests that
 * expect OpenRegister to be absent.
 */
#[CoversClass(OpenRegisterArchivalAdapter::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class OpenRegisterArchivalAdapterCoverageTest extends TestCase {

	/**
	 * OpenRegister's TmloService class name, as the adapter looks it up.
	 *
	 * @var string
	 */
	private const TMLO_SERVICE = 'OCA\OpenRegister\Service\TmloService';

	/**
	 * The container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Make the TmloService class name resolvable when OpenRegister is not loaded.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		if (class_exists(self::TMLO_SERVICE) === false) {
			class_alias(get_class(new class {
			}), self::TMLO_SERVICE);
		}
	}//end setUpBeforeClass()

	/**
	 * A fresh container.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->container = $this->createMock(ContainerInterface::class);
	}//end setUp()

	/**
	 * A bewaartermijn TmloService rejects falls back to fifteen years, though PHP could parse it.
	 *
	 * @return void
	 */
	public function testTmloServiceRejectingTheTermFallsBackToFifteenYears(): void {
		$this->containerGives(service: $this->tmlo(answer: static fn (string $duration): ?string => null));

		$result = $this->adapter()->ingest('b-1', 'f-1', ['bewaartermijn' => 'P3Y', 'creatieDatum' => '2020-01-01']);

		$this->assertSame('2035-01-01', $result['destructionDate']);
	}//end testTmloServiceRejectingTheTermFallsBackToFifteenYears()

	/**
	 * A bewaartermijn TmloService accepts is used, and TmloService is asked about exactly that term.
	 *
	 * @return void
	 */
	public function testTmloServiceAcceptingTheTermKeepsIt(): void {
		$asked = [];
		$this->containerGives(service: $this->tmlo(answer: static function (string $duration) use (&$asked): string {
			$asked[] = $duration;
			return '2023-01-01';
		}));

		$result = $this->adapter()->ingest('b-1', 'f-1', ['bewaartermijn' => 'P3Y', 'creatieDatum' => '2020-01-01']);

		$this->assertSame('2023-01-01', $result['destructionDate']);
		$this->assertSame(['P3Y'], $asked);
	}//end testTmloServiceAcceptingTheTermKeepsIt()

	/**
	 * A TmloService that throws falls through to the local parse.
	 *
	 * @return void
	 */
	public function testAFailingTmloServiceFallsBackToTheLocalParse(): void {
		$this->containerGives(service: $this->tmlo(answer: static function (): never {
			throw new RuntimeException('tmlo down');
		}));

		$this->assertSame('2022-01-01', $this->adapter()->ingest('b-1', 'f-1', ['bewaartermijn' => 'P2Y', 'creatieDatum' => '2020-01-01'])['destructionDate']);
		$this->assertSame('2035-01-01', $this->adapter()->ingest('b-1', 'f-1', ['bewaartermijn' => 'never', 'creatieDatum' => '2020-01-01'])['destructionDate']);
	}//end testAFailingTmloServiceFallsBackToTheLocalParse()

	/**
	 * A container that cannot give the service, or gives no object, leaves the local parse.
	 *
	 * @return void
	 */
	public function testAnUnresolvableServiceLeavesTheLocalParse(): void {
		$this->container->expects($this->exactly(2))->method('get')->with(self::TMLO_SERVICE)
			->willReturnOnConsecutiveCalls(
				$this->throwException(new RuntimeException('not registered')),
				'not an object'
			);

		$this->assertSame('2021-01-01', $this->adapter()->ingest('b-1', 'f-1', ['bewaartermijn' => 'P1Y', 'creatieDatum' => '2020-01-01'])['destructionDate']);
		$this->assertSame('2021-01-01', $this->adapter()->ingest('b-1', 'f-1', ['bewaartermijn' => 'P1Y', 'creatieDatum' => '2020-01-01'])['destructionDate']);
	}//end testAnUnresolvableServiceLeavesTheLocalParse()

	/**
	 * The adapter over this test's container.
	 *
	 * @return OpenRegisterArchivalAdapter The adapter.
	 */
	private function adapter(): OpenRegisterArchivalAdapter {
		return new OpenRegisterArchivalAdapter($this->container, $this->createMock(LoggerInterface::class));
	}//end adapter()

	/**
	 * Let the container give this service for TmloService.
	 *
	 * @param object $service The service.
	 *
	 * @return void
	 */
	private function containerGives(object $service): void {
		$this->container->method('get')->with(self::TMLO_SERVICE)->willReturn($service);
	}//end containerGives()

	/**
	 * A TmloService double whose archiefactiedatum answers through a callback.
	 *
	 * @param callable $answer The answer per duration.
	 *
	 * @return object The double.
	 */
	private function tmlo(callable $answer): object {
		return new class($answer) {
			/**
			 * Constructor.
			 *
			 * @param callable $answer The answer per duration.
			 */
			public function __construct(private $answer) {
			}

			/**
			 * The archiefactiedatum for a duration.
			 *
			 * @param string $duration The duration.
			 *
			 * @return string|null The date, or null when the duration is not one.
			 */
			public function calculateArchiefactiedatum(string $duration): ?string {
				return ($this->answer)($duration);
			}
		};
	}//end tmlo()
}//end class
