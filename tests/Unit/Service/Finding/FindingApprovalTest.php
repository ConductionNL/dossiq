<?php

/**
 * Unit tests for FindingApproval.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Finding
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Finding;

use DateTime;
use InvalidArgumentException;
use OCA\Dossiq\Service\Finding\FindingApproval;
use OCA\Dossiq\Service\Finding\FindingOnCase;
use OCA\Dossiq\Service\Finding\FindingRefused;
use OCA\Dossiq\Service\People\CaseRoleHolder;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Only the holder of the role the case type names approves a finding, once.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Finding\FindingApproval::class)]
class FindingApprovalTest extends TestCase {

	/**
	 * The finding with its case and type.
	 *
	 * @var FindingOnCase&MockObject
	 */
	private FindingOnCase&MockObject $findings;

	/**
	 * Who holds a role on the case.
	 *
	 * @var CaseRoleHolder&MockObject
	 */
	private CaseRoleHolder&MockObject $roles;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->findings = $this->createMock(originalClassName: FindingOnCase::class);
		$this->findings->method('approvingRole')->willReturnCallback(
			static fn (array $caseType): string => trim((string)(((array)($caseType['findingApproval'] ?? []))['genericRole'] ?? ''))
		);
		$this->roles    = $this->createMock(originalClassName: CaseRoleHolder::class);
	}

	/**
	 * The approval over the mocks.
	 *
	 * @return FindingApproval
	 */
	private function approval(): FindingApproval {
		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-12-07T08:00:00+00:00'));

		return new FindingApproval(findings: $this->findings, roles: $this->roles, clock: $clock);
	}

	/**
	 * The read the mock answers.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 * @param array<string, mixed> $finding  The finding.
	 *
	 * @return void
	 */
	private function reads(array $caseType, array $finding = []): void {
		$this->findings->method('read')->willReturn(
			[
				'case' => ['id' => 'case-1', 'assignee' => 'anne'],
				'caseType' => $caseType,
				'finding' => $finding + ['id' => 'finding-1', 'case' => 'case-1', 'verdict' => 'upheld'],
			]
		);
	}

	/**
	 * The coordinator on the case approves; who and when are stored.
	 *
	 * @return void
	 */
	public function testTheHolderOfTheNamedRoleApproves(): void {
		$this->reads(caseType: ['findingApproval' => ['genericRole' => 'coordinator']]);
		$this->roles->expects($this->once())->method('holdsAny')
			->with(['id' => 'case-1', 'assignee' => 'anne'], 'joris', ['coordinator'])
			->willReturn(true);
		$this->findings->expects($this->once())->method('write')
			->with(
				'finding-1',
				['approvedBy' => 'joris', 'approvedByName' => 'Joris Vink', 'approvedAt' => '2026-12-07T08:00:00+00:00']
			)
			->willReturn(['id' => 'finding-1', 'approvedBy' => 'joris']);

		$stored = $this->approval()->approve(caseId: 'case-1', findingId: 'finding-1', approver: ['uid' => 'joris', 'name' => 'Joris Vink']);

		self::assertSame('joris', $stored['approvedBy']);
	}

	/**
	 * An approver without a display name is stored under their user id.
	 *
	 * @return void
	 */
	public function testAnApproverWithoutANameIsNamedByUserId(): void {
		$this->reads(caseType: ['findingApproval' => ['genericRole' => 'coordinator']]);
		$this->roles->method('holdsAny')->willReturn(true);
		$this->findings->expects($this->once())->method('write')
			->with(
				'finding-1',
				['approvedBy' => 'joris', 'approvedByName' => 'joris', 'approvedAt' => '2026-12-07T08:00:00+00:00']
			)
			->willReturn(['id' => 'finding-1', 'approvedByName' => 'joris']);

		$stored = $this->approval()->approve(caseId: 'case-1', findingId: 'finding-1', approver: ['uid' => 'joris', 'name' => '']);

		self::assertSame('joris', $stored['approvedByName']);
	}

	/**
	 * Someone without the role is refused and nothing is written.
	 *
	 * @return void
	 */
	public function testSomeoneWithoutTheRoleIsRefused(): void {
		$this->reads(caseType: ['findingApproval' => ['genericRole' => 'coordinator']]);
		$this->roles->method('holdsAny')->willReturn(false);
		$this->findings->expects($this->never())->method('write');

		$this->expectException(FindingRefused::class);
		$this->approval()->approve(caseId: 'case-1', findingId: 'finding-1', approver: ['uid' => 'anne', 'name' => 'Anne']);
	}

	/**
	 * A finding is approved once.
	 *
	 * @return void
	 */
	public function testAFindingIsApprovedOnce(): void {
		$this->reads(caseType: ['findingApproval' => ['genericRole' => 'coordinator']], finding: ['approvedAt' => '2026-12-06T10:00:00+00:00']);
		$this->roles->method('holdsAny')->willReturn(true);
		$this->findings->expects($this->never())->method('write');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('approved already');
		$this->approval()->approve(caseId: 'case-1', findingId: 'finding-1', approver: ['uid' => 'joris', 'name' => '']);
	}

	/**
	 * A case type that asks for no approval has nothing to approve.
	 *
	 * @return void
	 */
	public function testATypeWithoutApprovalHasNothingToApprove(): void {
		$this->reads(caseType: []);
		$this->roles->expects($this->never())->method('holdsAny');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('need no approval');
		$this->approval()->approve(caseId: 'case-1', findingId: 'finding-1', approver: ['uid' => 'joris', 'name' => '']);
	}
}
