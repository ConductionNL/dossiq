<?php

/**
 * Unit tests for PublicationActs.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\PublicationActs;
use OCA\Dossiq\Kernel\Contracts\HandlerActsAsSystemInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosurePublicationServiceInterface;
use OCA\Dossiq\Service\Cases\HandlerAct;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Tests the publication acts of a case's decision.
 */
final class PublicationActsTest extends TestCase {

	/**
	 * A publish runs at the ready or published step, and an unavailable answer is a 409 with its sentence.
	 *
	 * @return void
	 */
	public function testAPublishRunsAtItsStepsAndARefusalIs409(): void {
		$handlerActs = $this->createMock(HandlerActsAsSystemInterface::class);
		$handlerActs->expects($this->once())->method('run')
			->with($this->callback(static fn (HandlerAct $act): bool => $act->caseId === 'c-1' && $act->stepField === 'wooPublicationStatus' && $act->stepIn === ['ready', 'published']), $this->anything())
			->willReturnCallback(static fn (HandlerAct $act, callable $operation): mixed => $operation());
		$publications = $this->createMock(DisclosurePublicationServiceInterface::class);
		$publications->method('publish')->with('c-1', 'd-1')->willReturn(['available' => false, 'reason' => 'no_woo_decision']);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$response = (new PublicationActs(handlerActs: $handlerActs, publicationService: $publications, l10n: $l10n))
			->requireHandlerToPublish(caseId: 'c-1', user: $this->createMock(IUser::class), decisionId: 'd-1');

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(expected: 'This case has no Woo decision yet. Assemble the decision first.', actual: $response->getData()['message']);
	}//end testAPublishRunsAtItsStepsAndARefusalIs409()
}//end class
