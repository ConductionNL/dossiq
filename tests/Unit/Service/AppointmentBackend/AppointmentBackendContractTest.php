<?php

/**
 * Every shipped appointment backend implements the backend contract
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\AppointmentBackend
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Dossiq\Tests\Unit\Service\AppointmentBackend;

use OCA\Dossiq\Service\AppointmentBackend\AppointmentBackendInterface;
use OCA\Dossiq\Service\AppointmentBackend\JccBackend;
use OCA\Dossiq\Service\AppointmentBackend\QmaticBackend;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The backends Dossiq ships each implement the contract, with the contract's own signatures.
 *
 * The local backend was retired (RetiredSurfacesStayGoneTest), so JCC and Qmatic are the shipped backends.
 *
 * @coversNothing
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class AppointmentBackendContractTest extends TestCase {
	/**
	 * The four contract methods.
	 */
	private const CONTRACT = ['getTimeslots', 'bookAppointment', 'cancelAppointment', 'rescheduleAppointment'];

	/**
	 * The shipped backends.
	 *
	 * @return array<string, array{0: class-string}> One case per backend.
	 */
	public static function shippedBackends(): array {
		return [
			'JCC'    => [JccBackend::class],
			'Qmatic' => [QmaticBackend::class],
		];
	}//end shippedBackends()

	/**
	 * Each backend is an AppointmentBackendInterface and exposes the four methods with the contract's signatures.
	 *
	 * @param class-string $backend The backend class.
	 *
	 * @return void
	 */
	#[DataProvider('shippedBackends')]
	public function testEveryShippedBackendImplementsTheContract(string $backend): void {
		$class = new ReflectionClass($backend);

		$this->assertTrue(condition: $class->implementsInterface(AppointmentBackendInterface::class), message: $backend);
		$this->assertTrue(condition: $class->isInstantiable(), message: $backend);

		foreach (self::CONTRACT as $name) {
			$this->assertSame(
				expected: self::signature(method: new ReflectionMethod(AppointmentBackendInterface::class, $name)),
				actual: self::signature(method: $class->getMethod($name)),
				message: $backend.'::'.$name
			);
		}
	}//end testEveryShippedBackendImplementsTheContract()

	/**
	 * A method's parameters and return type, as text.
	 *
	 * @param ReflectionMethod $method The method.
	 *
	 * @return string The signature.
	 */
	private static function signature(ReflectionMethod $method): string {
		$parameters = array_map(
			static fn ($parameter): string => (string)$parameter->getType().' $'.$parameter->getName(),
			$method->getParameters()
		);

		return $method->getName().'('.implode(', ', $parameters).'): '.(string)$method->getReturnType();
	}//end signature()
}//end class
