<?php

/**
 * PipelinqCaseController guard and fallback tests.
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
 * @spec openspec/specs/pipelinq-consumption/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PipelinqCaseController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CorrespondenceLanguageConsumerInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneRepositoryInterface;
use OCA\Dossiq\Kernel\Contracts\PartyKindConsumerInterface;
use OCA\Dossiq\Kernel\Contracts\PipelinqGatewayInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Party kinds and languages behind their guards, the untyped case's own kinds, and an accepted declaration.
 */
#[CoversClass(\OCA\Dossiq\Controller\PipelinqCaseController::class)]
class PipelinqCaseControllerCoverageTest extends TestCase {

	/**
	 * The party kinds.
	 *
	 * @var PartyKindConsumerInterface&MockObject
	 */
	private PartyKindConsumerInterface $kinds;

	/**
	 * The case repository.
	 *
	 * @var MilestoneRepositoryInterface&MockObject
	 */
	private MilestoneRepositoryInterface $cases;

	/**
	 * The access guard.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $access;

	/**
	 * The languages.
	 *
	 * @var CorrespondenceLanguageConsumerInterface&MockObject
	 */
	private CorrespondenceLanguageConsumerInterface $languages;

	/**
	 * The controller with a session holding the given user.
	 *
	 * @param IUser|null $user The signed-in user.
	 *
	 * @return PipelinqCaseController The controller.
	 */
	private function controller(?IUser $user): PipelinqCaseController {
		$this->kinds     = $this->createMock(originalClassName: PartyKindConsumerInterface::class);
		$this->cases     = $this->createMock(originalClassName: MilestoneRepositoryInterface::class);
		$this->access    = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->languages = $this->createMock(originalClassName: CorrespondenceLanguageConsumerInterface::class);
		$gateway         = $this->createMock(originalClassName: PipelinqGatewayInterface::class);
		$gateway->method('isAvailable')->willReturn(false);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new PipelinqCaseController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			gateway: $gateway,
			kinds: $this->kinds,
			languages: $this->languages,
			cases: $this->cases,
			access: $this->access,
			userSession: $session,
			l10n: $l10n,
		);
	}//end controller()

	/**
	 * Without a session every reader surface answers 401.
	 *
	 * @return void
	 */
	public function testWithoutASessionEverySurfaceIs401(): void {
		$controller = $this->controller(user: null);
		$this->languages->expects($this->never())->method('forParty');

		foreach ([
			$controller->partyKinds(caseId: 'case-1'),
			$controller->partyLanguage(caseId: 'case-1', partyId: 'p-1'),
			$controller->caseTypePartyKinds(caseTypeId: 'ct-1'),
		] as $response) {
			self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
			self::assertSame(expected: ['error' => 'You are not signed in.'], actual: $response->getData());
		}
	}//end testWithoutASessionEverySurfaceIs401()

	/**
	 * A user who may not read the case gets no party language.
	 *
	 * @return void
	 */
	public function testAPartysLanguageNeedsReadAccess(): void {
		$user       = $this->createMock(originalClassName: IUser::class);
		$controller = $this->controller(user: $user);
		$this->access->expects($this->once())->method('allowsRead')->with('case-1', $user)->willReturn(false);
		$this->languages->expects($this->never())->method('forParty');

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->partyLanguage(caseId: 'case-1', partyId: 'p-1')->getStatus());
	}//end testAPartysLanguageNeedsReadAccess()

	/**
	 * A user who may not read the case gets none of its party kinds.
	 *
	 * @return void
	 */
	public function testThePartyKindsNeedReadAccess(): void {
		$user       = $this->createMock(originalClassName: IUser::class);
		$controller = $this->controller(user: $user);
		$this->access->expects($this->once())->method('allowsRead')->with('case-1', $user)->willReturn(false);
		$this->cases->expects($this->never())->method('findCaseTypeId');

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->partyKinds(caseId: 'case-1')->getStatus());
	}//end testThePartyKindsNeedReadAccess()

	/**
	 * A case without a case type answers dossiq's own kinds.
	 *
	 * @return void
	 */
	public function testAnUntypedCaseAnswersDossiqsOwnKinds(): void {
		$controller = $this->controller(user: $this->createMock(originalClassName: IUser::class));
		$this->access->method('allowsRead')->willReturn(true);
		$this->cases->method('findCaseTypeId')->with('case-1')->willReturn(null);
		$this->kinds->method('vocabulary')->willReturn(['source' => 'pipelinq', 'kinds' => [['key' => 'person']]]);
		$this->kinds->expects($this->never())->method('kindsFor');

		self::assertSame(
			expected: ['source' => 'dossiq', 'kinds' => [['key' => 'person']], 'available' => false],
			actual: $controller->partyKinds(caseId: 'case-1')->getData()
		);
	}//end testAnUntypedCaseAnswersDossiqsOwnKinds()

	/**
	 * An accepted declaration answers the case type's accepted kinds.
	 *
	 * @return void
	 */
	public function testAnAcceptedDeclarationAnswersTheAcceptedKinds(): void {
		$controller = $this->controller(user: $this->createMock(originalClassName: IUser::class));
		$this->kinds->expects($this->once())->method('declareAcceptance')->with('ct-1', ['person'])->willReturn(['declared' => true, 'reason' => '']);
		$this->kinds->method('acceptanceOf')->with('ct-1')->willReturn(['person']);

		$response = $controller->declarePartyKinds(caseTypeId: 'ct-1', kinds: ['person']);

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['declared' => true, 'accepted' => ['person']], actual: $response->getData());
	}//end testAnAcceptedDeclarationAnswersTheAcceptedKinds()
}//end class
