<?php

/**
 * AccruingAmountController reconsider and unknown-calculation tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AccruingAmountController;
use OCA\Dossiq\Kernel\Contracts\AccruingAmountSettlerInterface;
use OCA\Dossiq\Kernel\Contracts\AmountObjectionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\OwningCaseResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Serves `php://input` from a string for the accruing amount coverage test.
 */
final class AccruingAmountCoverageInputStream {

	/**
	 * What php://input holds.
	 *
	 * @var string
	 */
	public static string $input = '';

	/**
	 * The stream context, set by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * How much has been read.
	 *
	 * @var int
	 */
	private int $offset = 0;

	/**
	 * Open the stream.
	 *
	 * @param string $path The url.
	 *
	 * @return bool Whether it is php://input.
	 */
	public function stream_open(string $path): bool {
		$this->offset = 0;
		return $path === 'php://input';
	}

	/**
	 * Read from it.
	 *
	 * @param int $count How much.
	 *
	 * @return string The bytes.
	 */
	public function stream_read(int $count): string {
		$chunk = substr(self::$input, $this->offset, $count);
		$this->offset += strlen($chunk);
		return $chunk;
	}

	/**
	 * Whether it is all read.
	 *
	 * @return bool At the end.
	 */
	public function stream_eof(): bool {
		return $this->offset >= strlen(self::$input);
	}

	/**
	 * Its stat.
	 *
	 * @return array<int|string, int> Nothing worth knowing.
	 */
	public function stream_stat(): array {
		return [];
	}
}//end class

/**
 * Reconsidering with a body, and a calculation that resolves to no case and no row.
 */
#[CoversClass(\OCA\Dossiq\Controller\AccruingAmountController::class)]
final class AccruingAmountControllerCoverageTest extends TestCase {

	/**
	 * Serve php://input from the test stream.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		AccruingAmountCoverageInputStream::$input = '';
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', AccruingAmountCoverageInputStream::class);
	}//end setUp()

	/**
	 * Put the real php:// streams back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		stream_wrapper_restore('php');
	}//end tearDown()

	/**
	 * Build the controller.
	 *
	 * @param AmountObjectionServiceInterface $objection  The objection service.
	 * @param SettingsServiceInterface        $settings   The settings.
	 * @param string|null                     $owningCase The case the calculation resolves to.
	 *
	 * @return AccruingAmountController
	 */
	private function controller(
		AmountObjectionServiceInterface $objection,
		SettingsServiceInterface $settings,
		?string $owningCase
	): AccruingAmountController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sofie');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn(true);
		$guard->method('allowsHandle')->willReturn(true);
		$resolver = $this->createMock(OwningCaseResolverInterface::class);
		$resolver->method('resolveVia')->willReturn($owningCase);

		return new AccruingAmountController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			settler: $this->createMock(AccruingAmountSettlerInterface::class),
			objection: $objection,
			settings: $settings,
			userSession: $session,
			caseAccess: $guard,
			owningCase: $resolver,
		);
	}//end controller()

	/**
	 * A reconsidered amount resolves the objection on the default AWB 7:11 basis.
	 *
	 * @return void
	 */
	public function testReconsiderResolvesTheObjectionWithTheNewAmount(): void {
		AccruingAmountCoverageInputStream::$input = '{"newBedragCents": 1250}';
		$objection = $this->createMock(AmountObjectionServiceInterface::class);
		$objection->expects($this->once())->method('resolveObjection')
			->with('calc-1', 1250, 'AWB 7:11')
			->willReturn(['id' => 'calc-1', 'amountCents' => 1250]);

		$response = $this->controller(objection: $objection, settings: $this->createMock(SettingsServiceInterface::class), owningCase: 'case-1')
			->reconsider(id: 'calc-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 'calc-1', 'amountCents' => 1250], $response->getData());
	}//end testReconsiderResolvesTheObjectionWithTheNewAmount()

	/**
	 * A calculation with no owning case, and no store to find it in, is not found.
	 *
	 * @return void
	 */
	public function testACalculationWithoutCaseOrStoreIsNotFound(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('5');
		$objection = $this->createMock(AmountObjectionServiceInterface::class);
		$objection->expects($this->never())->method('resolveObjection');

		$response = $this->controller(objection: $objection, settings: $settings, owningCase: null)->reconsider(id: 'calc-9');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Not found'], $response->getData());
	}//end testACalculationWithoutCaseOrStoreIsNotFound()
}//end class
