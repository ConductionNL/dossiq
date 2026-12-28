<?php

/**
 * CaseTypeController stage bar failure test.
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseTypeController;
use OCA\Dossiq\Kernel\Contracts\CaseStageDatesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypePublishServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A stage bar whose dates cannot be read still shows the steps, without dates.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseTypeController::class)]
class CaseTypeControllerCoverageTest extends TestCase {

	/**
	 * A failing read of the case's moves is logged and every status answers an empty reachedAt.
	 *
	 * @return void
	 */
	public function testUnreadableStageDatesLeaveTheBarUndated(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->with('case', '')->willReturn('case-1');

		$statusTypes = [['id' => 'st-1', 'name' => 'Ontvangen'], ['id' => 'st-2', 'name' => 'Afgehandeld']];
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('blueprintFor')->with('ct-1')->willReturn(['caseType' => ['id' => 'ct-1'], 'statusTypes' => $statusTypes]);

		$stageDates = $this->createMock(originalClassName: CaseStageDatesServiceInterface::class);
		$stageDates->expects($this->once())->method('reachedDatesFor')->with('case-1', $statusTypes)
			->willThrowException(new RuntimeException('audit trail offline'));

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[CaseTypeController] The status moves of a case could not be read for its stage bar',
			['caseId' => 'case-1', 'exception' => 'audit trail offline']
		);

		$controller = new CaseTypeController(
			appName: 'dossiq',
			request: $request,
			resolver: $resolver,
			publishService: $this->createMock(originalClassName: CaseTypePublishServiceInterface::class),
			stageDates: $stageDates,
			logger: $logger,
		);

		$data = $controller->blueprint(id: 'ct-1')->getData();

		self::assertSame(expected: ['', ''], actual: array_column($data['statusTypes'], 'reachedAt'));
		self::assertSame(expected: ['Ontvangen', 'Afgehandeld'], actual: array_column($data['statusTypes'], 'name'));
	}//end testUnreadableStageDatesLeaveTheBarUndated()
}//end class
