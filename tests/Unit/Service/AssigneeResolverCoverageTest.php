<?php

/**
 * AssigneeResolver team coverage tests.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/task-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

require_once __DIR__ . '/../../Support/function-shadows.php';

/**
 * The team a case is handled by: its own, else its case type's default group.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\AssigneeResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
class AssigneeResolverCoverageTest extends TestCase {

	/**
	 * The resolver.
	 *
	 * @return AssigneeResolver
	 */
	private function resolver(): AssigneeResolver {
		return new AssigneeResolver(logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end resolver()

	/**
	 * The case's own group wins over the case type's.
	 *
	 * @return void
	 */
	public function testCasesOwnGroupWins(): void {
		$this->assertSame(
			expected: 'team-case',
			actual: $this->resolver()->resolveTeam(
				case: ['assignedGroup' => ['id' => ' team-case ']],
				caseType: ['handling' => ['defaultGroup' => 'team-type']]
			)
		);
	}//end testCasesOwnGroupWins()

	/**
	 * Without its own group, the case type's default group, else its first intake department, is used.
	 *
	 * @return void
	 */
	public function testCaseTypeDefaultGroupIsTheFallback(): void {
		$resolver = $this->resolver();

		$this->assertSame(expected: 'team-type', actual: $resolver->resolveTeam(case: [], caseType: ['handling' => ['defaultGroup' => 'team-type']]));
		$this->assertSame(
			expected: 'vergunningen',
			actual: $resolver->resolveTeam(case: ['assignedGroup' => ''], caseType: ['intakeDestinations' => ['x', ['department' => 'vergunningen']]])
		);
		$this->assertSame(expected: '', actual: $resolver->resolveTeam(case: [], caseType: []));
	}//end testCaseTypeDefaultGroupIsTheFallback()

	/**
	 * Without OpenRegister's template renderer a literal still resolves, and a template names nobody rather than itself.
	 *
	 * @return void
	 */
	public function testWithoutTheRendererOnlyLiteralsResolve(): void {
		$resolver = $this->resolver();
		$case = ['id' => 'case-1', 'assignee' => 'handler-1', 'owner' => 'jan'];

		$resolved = FunctionShadow::with(
			'class_exists',
			static fn (string $class): bool => $class !== FlowValueTemplate::class && \class_exists($class),
			static fn (): array => [
				$resolver->resolve(primary: ' marie ', fallback: '', case: $case),
				$resolver->resolve(primary: '{{ case.owner }}', fallback: ' team-x ', case: $case),
				$resolver->resolve(primary: '{{ case.owner }}', fallback: '{{ case.owner }}', case: $case),
			]
		);

		$this->assertSame(expected: ['marie', 'team-x', 'handler-1'], actual: $resolved);
	}//end testWithoutTheRendererOnlyLiteralsResolve()
}//end class
