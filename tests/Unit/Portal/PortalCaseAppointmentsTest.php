<?php

/**
 * Unit tests for PortalCaseAppointments.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\PortalCaseAppointments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A case's public appointments, as OpenRegister reads them.
 */
#[CoversClass(\OCA\Dossiq\Portal\PortalCaseAppointments::class)]
class PortalCaseAppointmentsTest extends TestCase {

	/**
	 * A container holding OpenRegister's reader, answering the given events.
	 *
	 * @param mixed $answer The reader's answer, or an exception to throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed $answer): ContainerInterface {
		$reader = new class($answer) {
			/**
			 * @param mixed $answer The answer.
			 */
			public function __construct(private readonly mixed $answer) {
			}

			/**
			 * @param string $objectUuid The object.
			 *
			 * @return array<int, mixed>
			 */
			public function forObject(string $objectUuid): array {
				if ($this->answer instanceof RuntimeException) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->with(PortalCaseAppointments::READER)->willReturn($reader);

		return $container;
	}//end container()

	/**
	 * The events come back in the portal's shape; one without a title or start is left out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-hands-the-portal-the-appointments-marked-for-the-resident
	 */
	public function testTheCasesPublicAppointmentsComeBack(): void {
		$appointments = new PortalCaseAppointments(
			container: $this->container(answer: [
				['title' => 'Identiteitscontrole', 'location' => 'Kantoor, balie 2', 'start' => '2026-11-30T10:00:00+00:00', 'end' => '2026-11-30T10:30:00+00:00'],
				['title' => '', 'start' => '2026-12-01T10:00:00+00:00'],
				['title' => 'Zonder start', 'start' => ''],
				'not an event',
			]),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame(
			[['title' => 'Identiteitscontrole', 'location' => 'Kantoor, balie 2', 'start' => '2026-11-30T10:00:00+00:00', 'end' => '2026-11-30T10:30:00+00:00']],
			$appointments->forCase(caseId: 'case-1')
		);
	}//end testTheCasesPublicAppointmentsComeBack()

	/**
	 * Without OpenRegister's reader, or when it fails, the case has no appointments and the page stays.
	 *
	 * @return void
	 */
	public function testNoReaderOrAFailedReadIsEmpty(): void {
		$absent = $this->createMock(ContainerInterface::class);
		$absent->method('has')->willReturn(false);
		$logger = $this->createMock(LoggerInterface::class);
		$this->assertSame([], (new PortalCaseAppointments(container: $absent, logger: $logger))->forCase(caseId: 'case-1'));

		$logger->expects($this->once())->method('warning');
		$failing = new PortalCaseAppointments(container: $this->container(answer: new RuntimeException('down')), logger: $logger);
		$this->assertSame([], $failing->forCase(caseId: 'case-1'));
	}//end testNoReaderOrAFailedReadIsEmpty()
}//end class
