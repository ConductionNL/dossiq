<?php

/**
 * LocationBagCheckController unit tests.
 *
 * The Add location dialog asks whether a saved location is checked against
 * the BAG: off when the switch is off, on when integriq can read the BAG,
 * unavailable with the reason when it cannot, and 401 without a session.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-the-location-dialog-shows-the-bag-check-state
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\LocationBagCheckController;
use OCA\Dossiq\Kernel\Contracts\BagObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\IntegrationModeInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Controller\Support\SignedIn::class)]
#[CoversClass(\OCA\Dossiq\Controller\LocationBagCheckController::class)]
class LocationBagCheckControllerTest extends TestCase {

	/**
	 * The controller over a switch value, a readiness answer and a session.
	 *
	 * @param string $switch    The `integration.bag.check` value.
	 * @param string $readiness What the BAG reader's readiness() returns.
	 * @param bool   $signedIn  Whether a user is signed in.
	 *
	 * @return LocationBagCheckController
	 */
	private function controller(string $switch, string $readiness = '', bool $signedIn = true): LocationBagCheckController {
		$mode = $this->createMock(originalClassName: IntegrationModeInterface::class);
		$mode->method('setting')->willReturnCallback(
			static function (string $integration, string $key) use ($switch): string {
				if ($integration === 'bag' && $key === 'check') {
					return $switch;
				}

				return '';
			}
		);
		$reader = $this->createMock(originalClassName: BagObjectReaderInterface::class);
		$reader->method('readiness')->willReturn($readiness);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		return new LocationBagCheckController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			integrationMode: $mode,
			bagReader: $reader,
			userSession: $session,
		);
	}//end controller()

	/**
	 * With the switch off (or unset) the state is off, and integriq is not asked.
	 *
	 * @return void
	 */
	public function testTheSwitchOffReadsOff(): void {
		$this->assertSame(expected: ['state' => 'off', 'reason' => ''], actual: $this->controller(switch: '')->state()->getData());
		$this->assertSame(
			expected: ['state' => 'off', 'reason' => ''],
			actual: $this->controller(switch: 'off', readiness: 'integriq-not-installed')->state()->getData()
		);
	}//end testTheSwitchOffReadsOff()

	/**
	 * With the switch on and integriq able to read the BAG, the state is on.
	 *
	 * @return void
	 */
	public function testTheSwitchOnWithIntegriqReadsOn(): void {
		$this->assertSame(expected: ['state' => 'on', 'reason' => ''], actual: $this->controller(switch: 'on')->state()->getData());
	}//end testTheSwitchOnWithIntegriqReadsOn()

	/**
	 * With the switch on and integriq missing or too old, the state is unavailable with the reason.
	 *
	 * @return void
	 */
	public function testTheSwitchOnWithoutIntegriqReadsUnavailable(): void {
		$this->assertSame(
			expected: ['state' => 'unavailable', 'reason' => 'integriq-not-installed'],
			actual: $this->controller(switch: 'on', readiness: 'integriq-not-installed')->state()->getData()
		);
		$this->assertSame(
			expected: ['state' => 'unavailable', 'reason' => 'integriq-has-no-bag-read'],
			actual: $this->controller(switch: 'on', readiness: 'integriq-has-no-bag-read')->state()->getData()
		);
	}//end testTheSwitchOnWithoutIntegriqReadsUnavailable()

	/**
	 * Without a session the answer is 401.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheAnswerIs401(): void {
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(switch: 'on', signedIn: false)->state()->getStatus());
	}//end testWithoutASessionTheAnswerIs401()
}//end class
