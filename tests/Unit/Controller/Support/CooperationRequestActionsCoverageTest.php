<?php

/**
 * CooperationRequestActions coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CooperationRequestActions;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ActiveOrganisationProfileInterface;
use OCA\Dossiq\Kernel\Contracts\DsoObjectRepositoryInterface;
use OCA\Dossiq\Kernel\Contracts\SamenwerkverzoekServiceInterface;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A missing samenwerkverzoek, and the initiating authority when the case names none.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\CooperationRequestActions::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CooperationRequestActionsCoverageTest extends TestCase {

	/**
	 * The repository.
	 *
	 * @var DsoObjectRepositoryInterface&MockObject
	 */
	private DsoObjectRepositoryInterface $repository;

	/**
	 * The samenwerkverzoek service.
	 *
	 * @var SamenwerkverzoekServiceInterface&MockObject
	 */
	private SamenwerkverzoekServiceInterface $samenwerk;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->repository = $this->createMock(originalClassName: DsoObjectRepositoryInterface::class);
		$this->samenwerk  = $this->createMock(originalClassName: SamenwerkverzoekServiceInterface::class);
	}//end setUp()

	/**
	 * The actions with the given active organisation.
	 *
	 * @param ActiveOrganisationProfileInterface|null $organisation The organisation.
	 *
	 * @return CooperationRequestActions
	 */
	private function actions(?ActiveOrganisationProfileInterface $organisation): CooperationRequestActions {
		return new CooperationRequestActions(
			repository: $this->repository,
			samenwerkService: $this->samenwerk,
			organisation: $organisation
		);
	}//end actions()

	/**
	 * A samenwerkverzoek that does not exist answers null, before any authorization.
	 *
	 * @return void
	 */
	public function testMissingSamenwerkverzoekAnswersNull(): void {
		$this->repository->method('findSamenwerkverzoek')->with('sv-9')->willReturn(null);
		$this->samenwerk->expects($this->never())->method('authorizeSamenwerkMutation');

		$user = $this->createMock(originalClassName: IUser::class);

		$this->assertNull(actual: $this->actions(organisation: null)->mutableSamenwerk(samenwerkId: 'sv-9', user: $user));
	}//end testMissingSamenwerkverzoekAnswersNull()

	/**
	 * An existing samenwerkverzoek is answered once the caller is authorized to change it.
	 *
	 * @return void
	 */
	public function testExistingSamenwerkverzoekIsAuthorizedAndAnswered(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->repository->method('findSamenwerkverzoek')->with('sv-1')->willReturn(['id' => 'sv-1']);
		$this->samenwerk->expects($this->once())->method('authorizeSamenwerkMutation')->with($user);

		$this->assertSame(expected: ['id' => 'sv-1'], actual: $this->actions(organisation: null)->mutableSamenwerk(samenwerkId: 'sv-1', user: $user));
	}//end testExistingSamenwerkverzoekIsAuthorizedAndAnswered()

	/**
	 * Without an authority on the case, the handler's organisation initiates.
	 *
	 * @return void
	 */
	public function testHandlersOrganisationInitiatesWhenTheCaseNamesNone(): void {
		$organisation = $this->createMock(originalClassName: ActiveOrganisationProfileInterface::class);
		$organisation->method('read')->willReturn(['name' => ' Gemeente Tilburg ']);
		$this->samenwerk->expects($this->once())->method('initiateSamenwerking')->with(
			'case-1',
			'Provincie Noord-Brabant',
			'Advies nodig',
			'Gemeente Tilburg'
		)->willReturn(['id' => 'sv-1']);

		$started = $this->actions(organisation: $organisation)->startSamenwerking(
			caseId: 'case-1',
			body: ['requestedCompetentAuthority' => 'Provincie Noord-Brabant', 'rationale' => 'Advies nodig'],
			case: ['competentAuthority' => '  ']
		);

		$this->assertSame(expected: ['id' => 'sv-1'], actual: $started);
	}//end testHandlersOrganisationInitiatesWhenTheCaseNamesNone()

	/**
	 * Without an authority on the case or an organisation, nothing is started.
	 *
	 * @return void
	 */
	public function testNoInitiatorIsRefused(): void {
		$this->samenwerk->expects($this->never())->method('initiateSamenwerking');

		try {
			$this->actions(organisation: null)->startSamenwerking(caseId: 'case-1', body: [], case: []);
			$this->fail(message: 'A collaboration without an initiator should be refused.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'collaboration-initiator-unknown', actual: $e->getRule());
			$this->assertSame(expected: RefusedException::STATUS_UNPROCESSABLE, actual: $e->getStatus());
		}
	}//end testNoInitiatorIsRefused()
}//end class
