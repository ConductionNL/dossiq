<?php

/**
 * Unit tests for the appointment seam: what it hands to integriq and what it answers without integriq.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\AppointmentBackend
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\AppointmentBackend;

use OCA\Dossiq\Service\AppointmentBackend\IntegriqAppointmentSeam;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Dossiq hands appointment calls to integriq's provider and holds no client of its own.
 *
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
 */
#[CoversClass(IntegriqAppointmentSeam::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
final class IntegriqAppointmentSeamTest extends TestCase {
	/**
	 * The backend the tests call.
	 *
	 * @var array<string, mixed>
	 */
	private const TARGET = ['apiUrl' => 'https://api', 'headers' => ['Authorization' => 'Bearer k'], 'vendor' => 'JCC'];

	/**
	 * The provider classes the container was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $requested = [];

	/**
	 * A seam over a container that answers $provider and an app manager that says integriq is $installed.
	 *
	 * @param object|null $provider  What the container answers for integriq's provider; null makes it throw.
	 * @param bool        $installed Whether integriq is installed.
	 *
	 * @return IntegriqAppointmentSeam
	 */
	private function seam(?object $provider, bool $installed=true): IntegriqAppointmentSeam {
		$container = $this->createStub(ContainerInterface::class);
		if ($provider === null) {
			$container->method('get')->willThrowException(new \RuntimeException('not registered'));
		} else {
			$container->method('get')->willReturnCallback(
				function (string $class) use ($provider): object {
					$this->requested[] = $class;

					return $provider;
				}
			);
		}

		$apps = $this->createStub(IAppManager::class);
		$apps->method('isInstalled')->willReturn($installed);

		return new IntegriqAppointmentSeam(container: $container, appManager: $apps);
	}//end seam()

	/**
	 * A provider that records what it is asked and answers fixed values.
	 *
	 * @param array<int, array<int, mixed>> $calls Receives each call: method name, then its arguments.
	 *
	 * @return object
	 */
	private function provider(array &$calls): object {
		return new class($calls) {
			/**
			 * @param array<int, array<int, mixed>> $calls The call log.
			 */
			public function __construct(private array &$calls) {
			}

			/**
			 * @return mixed
			 */
			public function fetch(array $request): mixed {
				$this->calls[] = ['fetch', $request];

				return [['time' => '09:00']];
			}

			/**
			 * @return array<string, mixed>
			 */
			public function book(array $target, array $data): array {
				$this->calls[] = ['book', $target, $data];

				return ['id' => 'a1'];
			}

			/**
			 * @return bool
			 */
			public function cancel(array $target, string $externalId): bool {
				$this->calls[] = ['cancel', $target, $externalId];

				return true;
			}
		};
	}//end provider()

	/**
	 * Fetch, book and cancel reach integriq's provider with the target and answer what it answers.
	 *
	 * @return void
	 */
	public function testCallsReachIntegriqsProvider(): void {
		$calls = [];
		$seam  = $this->seam($this->provider($calls));

		$this->assertSame([['time' => '09:00']], $seam->fetch(self::TARGET + ['path' => '/timeslots', 'query' => ['date' => 'd']]));
		$this->assertSame(['id' => 'a1'], $seam->book(self::TARGET, ['x' => 1]));
		$this->assertTrue($seam->cancel(self::TARGET, 'e1'));
		$this->assertSame(
			[
				['fetch', self::TARGET + ['path' => '/timeslots', 'query' => ['date' => 'd']]],
				['book', self::TARGET, ['x' => 1]],
				['cancel', self::TARGET, 'e1'],
			],
			$calls
		);
	}//end testCallsReachIntegriqsProvider()

	/**
	 * JCC calls ask integriq for its JCC provider and every other vendor for the REST provider.
	 *
	 * @return void
	 */
	public function testJccHasItsOwnProvider(): void {
		$calls = [];
		$seam  = $this->seam($this->provider($calls));

		$seam->book(self::TARGET, []);
		$seam->cancel(self::TARGET, 'e1');
		$seam->fetch(self::TARGET + ['path' => '/p']);
		$seam->book(['vendor' => 'Qmatic'] + self::TARGET, []);
		$seam->fetch(['apiUrl' => 'https://api', 'path' => '/p']);

		$this->assertSame(
			[
				'OCA\\Integriq\\Appointment\\JccAppointmentProvider',
				'OCA\\Integriq\\Appointment\\JccAppointmentProvider',
				'OCA\\Integriq\\Appointment\\JccAppointmentProvider',
				'OCA\\Integriq\\Appointment\\RestAppointmentProvider',
				'OCA\\Integriq\\Appointment\\RestAppointmentProvider',
			],
			$this->requested
		);
	}//end testJccHasItsOwnProvider()

	/**
	 * Without integriq a booking answers the reason, a cancel answers false and a fetch answers an empty list.
	 *
	 * @return void
	 */
	public function testWithoutIntegriqNothingIsMadeUp(): void {
		$calls = [];
		$seam  = $this->seam($this->provider($calls), installed: false);

		$this->assertSame(['error' => 'integriq-not-installed'], $seam->book(self::TARGET, []));
		$this->assertFalse($seam->cancel(self::TARGET, 'e1'));
		$this->assertSame([], $seam->fetch(self::TARGET + ['path' => '/timeslots']));
		$this->assertSame([], $calls);
	}//end testWithoutIntegriqNothingIsMadeUp()

	/**
	 * Integriq installed without the provider answers like integriq absent.
	 *
	 * @return void
	 */
	public function testAnIntegriqWithoutTheProviderCountsAsAbsent(): void {
		$seam = $this->seam(null);

		$this->assertSame(['error' => 'integriq-not-installed'], $seam->book(self::TARGET, []));
		$this->assertFalse($seam->cancel(self::TARGET, 'e1'));
	}//end testAnIntegriqWithoutTheProviderCountsAsAbsent()
}//end class
