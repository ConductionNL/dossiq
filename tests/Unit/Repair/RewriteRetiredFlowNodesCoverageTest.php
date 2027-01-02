<?php

/**
 * RewriteRetiredFlowNodes name and step report tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 * @spec openspec/specs/automatic-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\RetiredNodeMapInterface;
use OCA\Dossiq\Kernel\Contracts\RetiredNodeRewriterInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\RewriteRetiredFlowNodes;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The repair step's name, and what it says about a deprecated or an orphaning step.
 */
#[CoversClass(\OCA\Dossiq\Repair\RewriteRetiredFlowNodes::class)]
final class RewriteRetiredFlowNodesCoverageTest extends TestCase {

	/**
	 * The step over the given logger.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return RewriteRetiredFlowNodes
	 */
	private function step(LoggerInterface $logger): RewriteRetiredFlowNodes {
		return new RewriteRetiredFlowNodes(
			container: $this->createMock(ContainerInterface::class),
			settingsService: $this->createMock(SettingsServiceInterface::class),
			map: $this->createMock(RetiredNodeMapInterface::class),
			rewriter: $this->createMock(RetiredNodeRewriterInterface::class),
			logger: $logger,
		);
	}//end step()

	/**
	 * Report one change through the private reporter.
	 *
	 * @param array<string, mixed> $change The change row.
	 * @param IOutput              $output The output.
	 * @param LoggerInterface      $logger The logger.
	 *
	 * @return void
	 */
	private function report(array $change, IOutput $output, LoggerInterface $logger): void {
		(new ReflectionMethod(RewriteRetiredFlowNodes::class, 'report'))
			->invoke($this->step(logger: $logger), $change, $output);
	}//end report()

	/**
	 * The repair step names what it does.
	 *
	 * @return void
	 */
	public function testTheNameSaysWhatTheStepDoes(): void {
		$this->assertSame(
			'Rewrite Dossiq flows that still use a retired step type',
			$this->step(logger: $this->createMock(LoggerInterface::class))->getName()
		);
	}//end testTheNameSaysWhatTheStepDoes()

	/**
	 * An unmappable ask is reported as retired: the run stops at it, since the type is gone.
	 *
	 * @return void
	 */
	public function testAnUnmappableAskIsReportedAsRetired(): void {
		$expected = 'Dossiq: flow Intake, step "ask" could not be carried over: dossiq.askPerson is retired (moved).'
			. ' Rebuild it in the flow editor; until then the run stops at it.';
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($expected);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$expected,
			['app' => 'dossiq', 'flow' => 'Intake', 'step' => 'ask', 'type' => 'dossiq.askPerson']
		);

		$this->report(
			change: ['flow' => 'Intake', 'step' => 'ask', 'type' => 'dossiq.askPerson', 'outcome' => 'unmappable', 'reason' => 'moved', 'replacement' => null, 'orphaned' => false],
			output: $output,
			logger: $logger
		);
	}//end testAnUnmappableAskIsReportedAsRetired()

	/**
	 * A removed step that was the last of its branch warns that the steps before it now end there.
	 *
	 * @return void
	 */
	public function testARemovedStepWithoutNextStepWarnsAboutTheOrphanedBranch(): void {
		$expected = 'Dossiq: flow Intake, step "mail" removed: dossiq.sendMail is retired and has no replacement (gone).'
			. ' The step had no next step, so the steps before it now end there; check the flow.';
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($expected);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($expected, $this->anything());

		$this->report(
			change: ['flow' => 'Intake', 'step' => 'mail', 'type' => 'dossiq.sendMail', 'outcome' => 'removed', 'reason' => 'gone', 'replacement' => null, 'orphaned' => true],
			output: $output,
			logger: $logger
		);
	}//end testARemovedStepWithoutNextStepWarnsAboutTheOrphanedBranch()
}//end class
