<?php

/**
 * Dossiq: `occ dossiq:mandates:copy-to-decidiq [--dry-run]`.
 *
 * Copies the local mandate matrix into decidiq's delegatie- en mandaatregister,
 * one delegation per role assignment and mandate. Idempotent: a second run
 * writes nothing new. Exits non-zero only when a write failed.
 *
 * @category Command
 * @package  OCA\Dossiq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Command;

use OCA\Dossiq\Service\Mandate\MandateCopyToDecidiq;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Copies dossiq's mandates into decidiq.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class CopyMandatesToDecidiqCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param MandateCopyToDecidiq $copy The copy.
	 */
	public function __construct(
		private readonly MandateCopyToDecidiq $copy,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description and the --dry-run option.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	#[Override]
	protected function configure(): void {
		$this->setName(name: 'dossiq:mandates:copy-to-decidiq')
			->setDescription(description: 'Copy the local mandate matrix into decidiq: one delegation per role assignment and mandate.')
			->addOption(
				name: 'dry-run',
				mode: InputOption::VALUE_NONE,
				description: 'Report what would be copied and write nothing.'
			);
	}//end configure()

	/**
	 * Run the copy and print the counts.
	 *
	 * @param InputInterface  $input  The options.
	 * @param OutputInterface $output Where the report goes.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$dryRun  = ($input->getOption('dry-run') === true);
		$summary = $this->copy->copy(write: ($dryRun === false), today: date('Y-m-d'));
		if ($summary['status'] !== 'ok') {
			$output->writeln('<error>' . $summary['message'] . '</error>');
			return Command::FAILURE;
		}

		$mode = 'written';
		if ($dryRun === true) {
			$mode = 'dry run, nothing written';
		}

		$output->writeln('<info>dossiq:mandates:copy-to-decidiq (' . $mode . ')</info>');
		$output->writeln('  copied        = ' . $summary['copied']);
		$output->writeln('  already there = ' . $summary['alreadyThere']);
		$output->writeln('  failed        = ' . $summary['failed']);
		foreach ($summary['skipped'] as $reason => $count) {
			$output->writeln('  skipped       = ' . $count . ' (' . $reason . ')');
		}

		if ($summary['failed'] > 0) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end execute()
}//end class
