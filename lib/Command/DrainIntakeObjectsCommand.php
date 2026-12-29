<?php

/**
 * Dossiq dossiq:intake:drain-portaalverzoek command.
 *
 * Decision 179 (Q8): the portal's objection and complaint used to write a
 * `portaalVerzoek`, and nothing ever turned one into a case, although
 * REQ-POR-008 says a case is opened. The actions now open a case directly.
 * This command drains the requests already stored: each becomes a case of the
 * case type its kind names, through OpenRegister's form submit, or it is
 * reported with the findings that refused it.
 *
 * Safety posture:
 * - Dry-run by DEFAULT. Nothing is written unless `--apply` is passed.
 * - Idempotent. A request that already holds a case id, or whose id a case
 *   already carries as `externalReference`, is counted and skipped.
 * - Additive. A request is marked with its case id, never deleted. The schema
 *   is removed in a later release, once this command reports zero pending.
 * - Exit code 0 only when nothing is pending, so a script can wait on it.
 *
 * The mapping is configuration ({@see self::PLAN}); the engine is the generic
 * {@see IntakeObjectDrain}.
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
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
 */

declare(strict_types=1);

namespace OCA\Dossiq\Command;

use OCA\Dossiq\Kernel\Contracts\IntakeObjectDrainInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Drains stored portal requests into cases.
 *
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
 */
class DrainIntakeObjectsCommand extends Command {

	use SearchesObjects;

	/**
	 * OpenRegister's form submit, by name: present from openregister#4563.
	 *
	 * @var string
	 */
	private const FORM_SUBMIT = 'OCA\\OpenRegister\\Service\\Form\\FormSubmitService';

	/**
	 * The appconfig key of the source schema.
	 *
	 * @var string
	 */
	private const SOURCE_SCHEMA = 'portaal_verzoek_schema';

	/**
	 * How a portal request becomes a case. Configuration, not code.
	 *
	 * @var array<string, mixed>
	 */
	public const PLAN = [
		'caseTypeField' => 'kind',
		'caseTypes' => [
			// The stored `kind` to the path key the setting
			// `portal_filing_case_types` maps to a case type.
			'bezwaarschrift' => 'createBezwaar',
			'klachtschrift' => 'createKlacht',
		],
		'titleField' => 'subject',
		'titles' => ['bezwaarschrift' => 'Bezwaar', 'klachtschrift' => 'Klacht'],
		'fields' => [
			'rationale' => 'description',
			'againstCaseId' => 'contestedCase',
			'againstDecisionId' => 'contestedDecision',
			'attachments' => 'attachments',
			'submitterRef' => 'portalSubject',
			// The term counts from when the resident sent it, not from the drain.
			'submittedAt' => 'receivedAt',
		],
		'fixed' => ['intakeChannel' => 'website'],
		'deliveredField' => 'newCaseId',
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container       Resolves OpenRegister's form submit.
	 * @param SettingsServiceInterface    $settingsService Register, schemas and the object service.
	 * @param IntakeObjectDrainInterface  $drain           The generic drain.
	 * @param IUserSession       $userSession     The session the drain runs under.
	 * @param IGroupManager      $groupManager    Finds an administrator to run as.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsServiceInterface $settingsService,
		private readonly IntakeObjectDrainInterface $drain,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
	 */
	protected function configure(): void {
		$this->setName(name: 'dossiq:intake:drain-portaalverzoek')
			->setDescription(
				description: 'Turn every stored portal request (portaalVerzoek) into a case, or report why not. Dry-run unless --apply.'
			)
			->addOption(
				name: 'apply',
				shortcut: null,
				mode: InputOption::VALUE_NONE,
				description: 'Actually open the cases. Without this flag the command only reports.'
			);
	}//end configure()

	/**
	 * Run the drain and print the report.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int 0 when nothing is pending, 1 otherwise.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$apply = (bool)$input->getOption('apply');
		$setup = $this->setup(output: $output);
		$refusal = $this->refusal(setup: $setup, output: $output);
		if ($refusal !== null) {
			return $refusal;
		}

		$report = $this->drained(setup: $setup, apply: $apply);
		return $this->print(report: [...$report, 'applied' => $apply], output: $output);
	}//end execute()

	/**
	 * Gather the object service, form submit, admin, register and schemas.
	 *
	 * @param OutputInterface $output The output, for the admin lookup.
	 *
	 * @return PortalDrainSetup What the drain works with.
	 */
	private function setup(OutputInterface $output): PortalDrainSetup {
		$register = $this->settingsService->getConfigValue('register');
		$caseSchema = $this->settingsService->getConfigValue('case_schema');
		$sourceSchema = $this->settingsService->getConfigValue(self::SOURCE_SCHEMA);
		return new PortalDrainSetup(
			objectService: $this->settingsService->getObjectService(),
			submitter: $this->formSubmit(),
			admin: $this->admin(output: $output),
			register: $register,
			caseSchema: $caseSchema,
			sourceSchema: $sourceSchema
		);
	}//end setup()

	/**
	 * The exit code when the drain cannot or need not run, or null when it can.
	 *
	 * @param PortalDrainSetup $setup  What the drain works with.
	 * @param OutputInterface  $output The output.
	 *
	 * @return int|null FAILURE when a prerequisite is missing, SUCCESS when there is no source schema.
	 */
	private function refusal(PortalDrainSetup $setup, OutputInterface $output): int|null {
		if ($this->prerequisitesMet(setup: $setup) === false) {
			$output->writeln('<error>OpenRegister with its form submit (openregister#4563) and the dossiq register are needed to drain.</error>');
			return Command::FAILURE;
		}

		if ($setup->sourceSchema === '') {
			$output->writeln('<info>No portaalVerzoek schema is configured. Nothing to drain.</info>');
			return Command::SUCCESS;
		}

		return null;
	}//end refusal()

	/**
	 * Read every source object and drain it.
	 *
	 * @param PortalDrainSetup $setup What the drain works with.
	 * @param bool             $apply Whether cases are actually opened.
	 *
	 * @return array<string, mixed> The drain report.
	 */
	private function drained(PortalDrainSetup $setup, bool $apply): array {
		$sources = $this->sources(setup: $setup);
		$calls = new PortalDrainCalls(setup: $setup, deliveredField: (string)self::PLAN['deliveredField']);
		return $this->drain->drain(
			sources: $sources,
			plan: self::PLAN,
			calls: ['existing' => $calls->existingCase(), 'submit' => $calls->submitter(), 'markSource' => $calls->sourceMarker()],
			apply: $apply
		);
	}//end drained()

	/**
	 * Every source object, read past the caller's scope.
	 *
	 * @param PortalDrainSetup $setup What the drain works with.
	 *
	 * @return array<int, array<string, mixed>> The source rows.
	 */
	private function sources(PortalDrainSetup $setup): array {
		return $this->searchObjectsAsArraysUnscoped(
			objectService: $setup->objectService,
			register: $setup->register,
			schema: $setup->sourceSchema,
			filters: ['_limit' => 10000]
		);
	}//end sources()

	/**
	 * Whether OpenRegister, its form submit, an admin and the dossiq register are all in hand.
	 *
	 * @param PortalDrainSetup $setup The object service, form submit, admin, register and case schema.
	 *
	 * @return bool
	 */
	private function prerequisitesMet(PortalDrainSetup $setup): bool {
		return !($setup->objectService === null || $setup->submitter === null || $setup->admin === null
			|| $setup->register === '' || $setup->caseSchema === '');
	}//end prerequisitesMet()




	/**
	 * Print the report.
	 *
	 * @param array<string, mixed> $report The report, and under `applied` whether cases were written.
	 * @param OutputInterface      $output The output.
	 *
	 * @return int 0 when nothing is pending.
	 */
	private function print(array $report, OutputInterface $output): int {
		$this->printRows(report: $report, output: $output);

		$pending = $this->pending(report: $report);
		$output->writeln($this->summary(report: $report, pending: $pending));

		if ($pending === 0) {
			return Command::SUCCESS;
		}

		return Command::FAILURE;
	}//end print()

	/**
	 * How many sources still wait: the refused ones, and on a dry run the deliverable ones too.
	 *
	 * @param array<string, mixed> $report The report, and under `applied` whether cases were written.
	 *
	 * @return int The pending count.
	 */
	private function pending(array $report): int {
		$pending = count($report['refused']);
		if ($report['applied'] === false) {
			$pending += count($report['delivered']);
		}

		return $pending;
	}//end pending()

	/**
	 * The one-line summary of the report.
	 *
	 * @param array<string, mixed> $report  The report, and under `applied` whether cases were written.
	 * @param int                  $pending The pending count.
	 *
	 * @return string The summary line.
	 */
	private function summary(array $report, int $pending): string {
		$hint = '';
		if ($report['applied'] === false) {
			$hint = ' Dry run: pass --apply to open the cases.';
		}

		return sprintf(
			'Delivered %d, already a case %d, refused %d, pending %d.%s',
			count($report['delivered']),
			count($report['already']),
			count($report['refused']),
			$pending,
			$hint
		);
	}//end summary()

	/**
	 * Print one line per delivered and per refused source.
	 *
	 * @param array<string, array<int, mixed>> $report The report.
	 * @param OutputInterface                  $output The output.
	 *
	 * @return void
	 */
	private function printRows(array $report, OutputInterface $output): void {
		foreach ($report['delivered'] as $row) {
			$outcome = ' (dry run)';
			if ($row['case'] !== '') {
				$outcome = ' -> case ' . $row['case'];
			}

			$output->writeln('  delivered ' . $row['source'] . $outcome);
		}

		foreach ($report['refused'] as $row) {
			$codes = array_map(static fn (array $finding): string => ($finding['property'] ?? '') . ':' . ($finding['code'] ?? ''), $row['findings']);
			$output->writeln('  <error>refused</error> ' . $row['source'] . ' ' . implode(', ', $codes));
		}
	}//end printRows()




	/**
	 * OpenRegister's form submit, or null on an OpenRegister without it.
	 *
	 * @return object|null The service.
	 */
	private function formSubmit(): ?object {
		// The container answers an unknown class with an exception, which is
		// exactly "this OpenRegister has no form submit".
		try {
			$service = $this->container->get(self::FORM_SUBMIT);
		} catch (Throwable $e) {
			return null;
		}

		if (is_object($service) === false) {
			return null;
		}

		return $service;
	}//end formSubmit()

	/**
	 * The user the drain writes as: the session's, or the first administrator.
	 *
	 * @param OutputInterface $output The output.
	 *
	 * @return IUser|null The user, or null when there is none.
	 */
	private function admin(OutputInterface $output): ?IUser {
		$user = $this->userSession->getUser();
		if ($user !== null) {
			return $user;
		}

		$users = ($this->groupManager->get('admin')?->getUsers() ?? []);
		$admin = reset($users);
		if (($admin instanceof IUser) === false) {
			$output->writeln('<error>No admin user found to run the drain under.</error>');
			return null;
		}

		$this->userSession->setUser($admin);
		$output->writeln('<comment>Running as admin user "' . $admin->getUID() . '".</comment>');

		return $admin;
	}//end admin()
}//end class
