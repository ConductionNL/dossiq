<?php

/**
 * Unit tests for AppointmentService: booking, cancelling and finding a case's appointments.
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

use OCA\Dossiq\Service\AppointmentService;
use OCA\Dossiq\Tests\Unit\Service\AppointmentBackend\AppointmentProviderDouble;
use OCA\Dossiq\Tests\Unit\Service\AppointmentBackend\JccAppointmentProviderDouble;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\OwningCaseResolver;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The backend chosen by config, the record stored in OpenRegister, and the status changes.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\AppointmentService::class)]
#[UsesClass(\OCA\Dossiq\Service\AppointmentBackend\IntegriqAppointmentSeam::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Dossiq\Service\AppointmentBackend\JccBackend::class)]
#[UsesClass(\OCA\Dossiq\Service\AppointmentBackend\QmaticBackend::class)]
#[UsesClass(\OCA\Dossiq\Service\AppointmentBackend\RestAppointmentBackend::class)]
class AppointmentServiceTest extends TestCase {

	/**
	 * HTTP calls the backend made: [method, url, options].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $http = [];

	/**
	 * Objects saved: [object, register, schema].
	 *
	 * @var list<array{0: array<string, mixed>, 1: mixed, 2: mixed}>
	 */
	private array $saved = [];

	/**
	 * What a backend DELETE throws, null when it succeeds.
	 *
	 * @var \Exception|null
	 */
	private ?\Exception $deleteFails = null;

	/**
	 * An entity double serialising to the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);
		$entity->method('getUuid')->willReturn(($data['id'] ?? null));
		return $entity;
	}//end entity()

	/**
	 * An object service double: saves echo the object back, find answers $found, findAll answers $all.
	 *
	 * @param array<string, mixed>|null $found What find serialises to.
	 * @param array<int, mixed>         $all   What findAll answers.
	 * @param ?array                    $query Receives findAll's config.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objects(?array $found=null, array $all=[], ?array &$query=null): ObjectServiceInterface {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
				$this->saved[] = [$object, $options->target->register, $options->target->schema];
				return $this->entity(['id' => 'apt-1'] + $object);
			}
		);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options) use ($found): ObjectEntityInterface {
				$this->assertSame([3, 9], [$options->register, $options->schema]);
				return $this->entity(($found ?? []) + ['id' => $id]);
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($all, &$query): array {
				$query = $config;
				return $all;
			}
		);
		return $objects;
	}//end objects()

	/**
	 * The service with the given object service (null = OpenRegister absent) and backend config.
	 *
	 * @param ObjectServiceInterface|null $objects The object service.
	 * @param string                      $backend appointment_backend.
	 * @param string|\Throwable           $body    The backend's answer body, or what it throws.
	 * @param ?LoggerInterface            $logger  The logger.
	 * @param ?OwningCaseResolver         $owning  The owning-case resolver.
	 *
	 * @return AppointmentService
	 */
	private function service(?ObjectServiceInterface $objects, string $backend='jcc', string|\Throwable $body='{}', ?LoggerInterface $logger=null, ?OwningCaseResolver $owning=null): AppointmentService {
		$config = ['register' => '3', 'appointment_schema' => '9', 'appointment_backend' => $backend, 'appointment_backend_url' => 'https://afspraak.example', 'appointment_backend_api_key' => 'k1'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key) => ($config[$key] ?? ''));
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(($objects === null ? ['dossiq'] : ['dossiq', 'openregister']));
		$apps->method('isInstalled')->willReturn(true);

		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(is_string($body) ? $body : '');
		$client = $this->createMock(IClient::class);
		foreach (['get', 'post', 'delete'] as $verb) {
			$client->method($verb)->willReturnCallback(
				function (string $url, array $options) use ($verb, $response, $body): IResponse {
					$this->http[] = [$verb, $url, $options];
					if ($verb === 'delete' && $this->deleteFails !== null) {
						throw $this->deleteFails;
					}
					if ($body instanceof \Throwable) {
						throw $body;
					}
					return $response;
				}
			);
		}
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$provider = new AppointmentProviderDouble(clientService: $clients, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $class): object|null => match (true) {
				str_ends_with($class, 'Appointment\\JccAppointmentProvider') => new JccAppointmentProviderDouble(rest: $provider),
				str_ends_with($class, 'Appointment\\RestAppointmentProvider') => $provider,
				default => $objects,
			}
		);

		return new AppointmentService(
			$settings,
			$apps,
			$container,
			($logger ?? $this->createMock(LoggerInterface::class)),
			($owning ?? $this->createMock(OwningCaseResolver::class))
		);
	}//end service()

	/**
	 * Timeslots come from the configured backend with its own auth header.
	 *
	 * @return void
	 */
	public function testTimeslotsComeFromTheConfiguredBackend(): void {
		$this->assertSame([['start' => '09:00']], $this->service(null, 'jcc', '[{"start":"09:00"}]')->getTimeslots('p1', 'l1', '2026-12-08'));
		$this->assertSame(
			['get', 'https://afspraak.example/timeslots', ['query' => ['product' => 'p1', 'location' => 'l1', 'date' => '2026-12-08'], 'headers' => ['Authorization' => 'Bearer k1']]],
			$this->http[0]
		);

		$this->assertSame([], $this->service(null, 'qmatic', 'null')->getTimeslots('p1', 'l1', '2026-12-08'));
		$this->assertCount(2, $this->http);
		$this->assertStringStartsWith('https://afspraak.example/', $this->http[1][1]);
	}//end testTimeslotsComeFromTheConfiguredBackend()

	/**
	 * Without a configured backend, asking for timeslots is refused.
	 *
	 * @return void
	 */
	public function testWithoutABackendTimeslotsAreRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No external appointment backend configured');
		$this->service(null, '')->getTimeslots('p', 'l', 'd');
	}//end testWithoutABackendTimeslotsAreRefused()

	/**
	 * A booking goes to the backend without caller identity, and is stored scheduled with its external id and a cancel token.
	 *
	 * @return void
	 */
	public function testABookingIsStoredScheduled(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('Dossiq: Appointment booked', ['caseId' => 'case-1', 'appointmentId' => 'apt-1']);
		$service = $this->service($this->objects(), 'jcc', '{"externalId":"ext-7"}', $logger);

		$result = $service->bookAppointment('case-1', ['id' => 'forged', 'uuid' => 'x', '@self' => [], 'dateTime' => '2026-12-08T09:00']);

		$this->assertSame(['post', 'https://afspraak.example/appointments', ['json' => ['dateTime' => '2026-12-08T09:00'], 'headers' => ['Authorization' => 'Bearer k1']]], $this->http[0]);
		[$stored, $register, $schema] = $this->saved[0];
		$this->assertSame([3, 9], [$register, $schema]);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $stored['cancelToken']);
		unset($stored['cancelToken']);
		$this->assertSame(['dateTime' => '2026-12-08T09:00', 'caseId' => 'case-1', 'status' => 'scheduled', 'externalId' => 'ext-7'], $stored);
		$this->assertSame('apt-1', $result['id']);
	}//end testABookingIsStoredScheduled()

	/**
	 * The booking is made but its record cannot be stored: the backend
	 * booking is cancelled again and the store failure reaches the caller (#601 f).
	 *
	 * @return void
	 */
	public function testAStoreFailureCancelsTheBackendBooking(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('store down'));
		$service = $this->service($objects, 'jcc', '{"externalId":"ext-7"}');

		try {
			$service->bookAppointment('case-1', ['dateTime' => '2026-12-08T09:00']);
			$this->fail('The store failure must reach the caller');
		} catch (RuntimeException $e) {
			$this->assertSame('store down', $e->getMessage());
		}

		$this->assertSame('post', $this->http[0][0]);
		$this->assertSame(['delete', 'https://afspraak.example/appointments/ext-7'], array_slice($this->http[1], 0, 2));
	}//end testAStoreFailureCancelsTheBackendBooking()

	/**
	 * A store failure with no backend booking id has nothing to cancel.
	 *
	 * @return void
	 */
	public function testAStoreFailureWithoutABookingIdCancelsNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('store down'));
		$service = $this->service($objects, 'jcc', '{}');

		try {
			$service->bookAppointment('case-1', ['dateTime' => '2026-12-08T09:00']);
			$this->fail('The store failure must reach the caller');
		} catch (RuntimeException $e) {
			$this->assertSame('store down', $e->getMessage());
		}

		$this->assertSame(['post'], array_column($this->http, 0));
	}//end testAStoreFailureWithoutABookingIdCancelsNothing()

	/**
	 * A booking that can be neither stored nor cancelled is logged; the store failure still reaches the caller.
	 *
	 * @return void
	 */
	public function testAFailedReleaseIsLogged(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('store down'));
		$this->deleteFails = new \Exception('backend gone');
		$logger = $this->createMock(LoggerInterface::class);
		$errors = [];
		$logger->expects($this->exactly(2))->method('error')->willReturnCallback(
			function (string $message, array $context = []) use (&$errors): void {
				$errors[] = [$message, $context];
			}
		);
		$service = $this->service($objects, 'jcc', '{"externalId":"ext-7"}', $logger);

		try {
			$service->bookAppointment('case-1', ['dateTime' => '2026-12-08T09:00']);
			$this->fail('The store failure must reach the caller');
		} catch (RuntimeException $e) {
			$this->assertSame('store down', $e->getMessage());
		}

		$this->assertSame(
			[
				['JCC cancel error: backend gone', []],
				['Dossiq: an appointment was booked but not stored, and the backend booking could not be cancelled', ['caseId' => 'case-1', 'externalId' => 'ext-7']],
			],
			$errors
		);
	}//end testAFailedReleaseIsLogged()

	/**
	 * A failing backend still stores the appointment, without an external id, and logs the error.
	 *
	 * @return void
	 */
	public function testABackendFailureStoresWithoutExternalId(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Qmatic booking error: timeout');

		$this->service($this->objects(), 'qmatic', new \Exception('timeout'), $logger)->bookAppointment('case-1', []);

		$this->assertNull($this->saved[0][0]['externalId']);
	}//end testABackendFailureStoresWithoutExternalId()

	/**
	 * Without OpenRegister, booking, cancelling and marking a no-show answer an error; lists are empty.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsStored(): void {
		$service = $this->service(null);
		$error = ['error' => 'OpenRegister is not available'];

		$this->assertSame($error, $service->bookAppointment('c', []));
		$this->assertSame($error, $service->cancelAppointment('a'));
		$this->assertSame($error, $service->markNoShow('a'));
		$this->assertSame([], $service->getAppointmentsForCase('c'));
		$this->assertNull($service->getAppointmentByToken('t'));
		$this->assertSame([], $this->http);
	}//end testWithoutOpenRegisterNothingIsStored()

	/**
	 * A container that cannot give the object service counts as OpenRegister absent, and is logged.
	 *
	 * @return void
	 */
	public function testABrokenContainerCountsAsAbsent(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq: Could not get ObjectService', ['exception' => 'boom']);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \Exception('boom'));
		$service = new AppointmentService($this->createMock(SettingsService::class), $apps, $container, $logger, $this->createMock(OwningCaseResolver::class));

		$this->assertSame([], $service->getAppointmentsForCase('c'));
	}//end testABrokenContainerCountsAsAbsent()

	/**
	 * Cancelling cancels at the backend when the appointment has an external id, and stores it cancelled.
	 *
	 * @return void
	 */
	public function testCancellingReachesTheBackendAndStoresCancelled(): void {
		$result = $this->service($this->objects(['externalId' => 'ext-7', 'status' => 'scheduled']))->cancelAppointment('apt-1');

		$this->assertSame(['delete', 'https://afspraak.example/appointments/ext-7', ['headers' => ['Authorization' => 'Bearer k1']]], $this->http[0]);
		$this->assertSame('cancelled', $this->saved[0][0]['status']);
		$this->assertSame('cancelled', $result['status']);
	}//end testCancellingReachesTheBackendAndStoresCancelled()

	/**
	 * An appointment without an external id is cancelled locally only; a failing backend cancel is logged.
	 *
	 * @return void
	 */
	public function testCancellingWithoutExternalIdStaysLocal(): void {
		$this->service($this->objects(['status' => 'scheduled']), '')->cancelAppointment('apt-1');
		$this->assertSame([], $this->http);
		$this->assertSame('cancelled', $this->saved[0][0]['status']);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('JCC cancel error: gone');
		$this->service($this->objects(['externalId' => 'ext-7']), 'jcc', new \Exception('gone'), $logger)->cancelAppointment('apt-1');
		$this->assertSame('cancelled', $this->saved[1][0]['status']);
	}//end testCancellingWithoutExternalIdStaysLocal()

	/**
	 * A no-show is stored as no_show, without touching the backend.
	 *
	 * @return void
	 */
	public function testANoShowIsStored(): void {
		$result = $this->service($this->objects(['status' => 'scheduled', 'externalId' => 'e']))->markNoShow('apt-1');

		$this->assertSame('no_show', $result['status']);
		$this->assertSame([[['status' => 'no_show', 'externalId' => 'e', 'id' => 'apt-1'], 3, 9]], $this->saved);
		$this->assertSame([], $this->http);
	}//end testANoShowIsStored()

	/**
	 * A case's appointments are found by register, schema and case id.
	 *
	 * @return void
	 */
	public function testACasesAppointmentsAreFilteredByCase(): void {
		$query = null;
		$this->assertSame([['id' => 'a']], $this->service($this->objects(null, [['id' => 'a']], $query))->getAppointmentsForCase('case-1'));
		$this->assertSame(['filters' => ['register' => 3, 'schema' => 9, 'caseId' => 'case-1']], $query);
	}//end testACasesAppointmentsAreFilteredByCase()

	/**
	 * An appointment is found by its cancel token: the first match, serialised; none is null.
	 *
	 * @return void
	 */
	public function testAnAppointmentIsFoundByItsToken(): void {
		$query = null;
		$this->assertSame(['id' => 'a1'], $this->service($this->objects(null, [$this->entity(['id' => 'a1']), ['id' => 'a2']], $query))->getAppointmentByToken('tok'));
		$this->assertSame(['filters' => ['register' => 3, 'schema' => 9, 'cancelToken' => 'tok']], $query);
		$this->assertSame(['id' => 'a2'], $this->service($this->objects(null, [['id' => 'a2']]))->getAppointmentByToken('tok'));
		$this->assertNull($this->service($this->objects(null, []))->getAppointmentByToken('tok'));
	}//end testAnAppointmentIsFoundByItsToken()

	/**
	 * The case of an appointment is its caseId, read through the owning-case resolver.
	 *
	 * @return void
	 */
	public function testTheCaseOfAnAppointmentIsResolved(): void {
		$owning = $this->createMock(OwningCaseResolver::class);
		$owning->expects($this->once())->method('resolve')->with('apt-1', 'appointment_schema', 'caseId')->willReturn('case-1');

		$this->assertSame('case-1', $this->service(null, owning: $owning)->getCaseIdForAppointment('apt-1'));
	}//end testTheCaseOfAnAppointmentIsResolved()
}//end class
