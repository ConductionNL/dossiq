<?php

/**
 * The pipelinq endpoints answer 401 when nobody is signed in and 403 without read or handle access.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/pipelinq-consumption/spec.md#requirement-one-seam-names-pipelinq-and-an-absent-pipelinq-is-a-different-answer-from-an-empty-one-req-plq-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PipelinqCaseGuards;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

#[CoversTrait(\OCA\Dossiq\Controller\PipelinqCaseGuards::class)]
class PipelinqCaseGuardsTest extends TestCase {

	/**
	 * A controller over the given caller and access answers.
	 *
	 * @param IUser|null $user   The signed-in user, or null.
	 * @param bool       $read   What allowsRead answers.
	 * @param bool       $handle What allowsHandle answers.
	 *
	 * @return object
	 */
	private function controller(?IUser $user, bool $read, bool $handle): object {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$access = $this->createMock(CaseAccessQuestionInterface::class);
		$access->method('allowsRead')->willReturnCallback(static fn (string $caseId, IUser $who): bool => ($caseId === 'c1' && $read));
		$access->method('allowsHandle')->willReturnCallback(static fn (string $caseId, IUser $who): bool => ($caseId === 'c1' && $handle));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new class ($session, $access, $l10n) {
			use PipelinqCaseGuards;

			public function __construct(
				private readonly IUserSession $userSession,
				private readonly CaseAccessQuestionInterface $access,
				private readonly IL10N $l10n,
			) {
			}

			public function reader(string $caseId): ?JSONResponse {
				return $this->refuseUnlessReader(caseId: $caseId);
			}

			public function editor(string $caseId): ?JSONResponse {
				return $this->refuseUnlessEditor(caseId: $caseId);
			}
		};
	}

	/**
	 * Nobody signed in is 401 for both guards.
	 *
	 * @return void
	 */
	public function testNobodySignedInIs401(): void {
		$controller = $this->controller(user: null, read: true, handle: true);

		foreach ([$controller->reader('c1'), $controller->editor('c1')] as $response) {
			$this->assertSame(401, $response->getStatus());
			$this->assertSame(['error' => 'You are not signed in.'], $response->getData());
		}
	}

	/**
	 * The reader guard passes on read access and refuses 403 without it.
	 *
	 * @return void
	 */
	public function testTheReaderGuard(): void {
		$user = $this->createMock(IUser::class);

		$this->assertNull($this->controller(user: $user, read: true, handle: false)->reader('c1'));

		$refused = $this->controller(user: $user, read: false, handle: true)->reader('c1');
		$this->assertSame(403, $refused->getStatus());
		$this->assertSame(['error' => 'You do not have access to this case.'], $refused->getData());
		$this->assertSame(403, $this->controller(user: $user, read: true, handle: true)->reader('c2')->getStatus());
	}

	/**
	 * The editor guard asks for handle access, not read access.
	 *
	 * @return void
	 */
	public function testTheEditorGuard(): void {
		$user = $this->createMock(IUser::class);

		$this->assertNull($this->controller(user: $user, read: false, handle: true)->editor('c1'));
		$this->assertSame(403, $this->controller(user: $user, read: true, handle: false)->editor('c1')->getStatus());
	}
}
