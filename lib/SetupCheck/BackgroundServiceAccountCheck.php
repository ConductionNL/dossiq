<?php

/**
 * Dossiq BackgroundServiceAccountCheck.
 *
 * Tells the admin, in the administration overview, when the background jobs
 * have no usable service account. Until one is picked the termijn reminder
 * sweep sends nothing and saves nothing.
 *
 * @category SetupCheck
 * @package  OCA\Dossiq\SetupCheck
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\SetupCheck;

use OCA\Dossiq\Kernel\Contracts\ServiceAccountInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCP\IL10N;
use OCP\SetupCheck\ISetupCheck;
use OCP\SetupCheck\SetupResult;
use Override;

/**
 * Warns while the background service account is unset, unknown, disabled or outside its group.
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */
class BackgroundServiceAccountCheck implements ISetupCheck {

	/**
	 * Constructor.
	 *
	 * @param BackgroundServiceAccount $serviceAccount The account to check.
	 * @param IL10N                    $l10n           The localisation service.
	 */
	public function __construct(
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The name in the administration overview.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	#[Override]
	public function getName(): string {
		return $this->l10n->t('Dossiq background service account');
	}//end getName()

	/**
	 * The category in the administration overview.
	 *
	 * @return string The category.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	#[Override]
	public function getCategory(): string {
		return 'system';
	}//end getCategory()

	/**
	 * Run the check.
	 *
	 * @return SetupResult The result.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function run(): SetupResult {
		$outcome = new SetupOutcome();
		$status = $this->serviceAccount->status();
		if ($status['usable'] === true) {
			return $outcome->success(
				$this->l10n->t('The Dossiq background jobs save as %s.', [$status['userId']])
			);
		}

		$why = $this->whyUnusable(reason: $status['reason']);

		return $outcome->warning(
			$why.' '.$this->l10n->t(
				'Until you choose one in the Dossiq settings, reminders on suspended terms are not sent and nothing is saved.'
			)
		);
	}//end run()

	/**
	 * Say why the chosen account cannot save.
	 *
	 * @param mixed $reason The reason the service account reports.
	 *
	 * @return string The reason, translated.
	 */
	private function whyUnusable(mixed $reason): string {
		return match ($reason) {
			ServiceAccountInterface::REASON_UNKNOWN => $this->l10n->t('The chosen account does not exist.'),
			ServiceAccountInterface::REASON_DISABLED => $this->l10n->t('The chosen account is disabled.'),
			ServiceAccountInterface::REASON_NOT_A_MEMBER => $this->l10n->t(
				'The chosen account is not in the group %s.',
				[$this->serviceAccount->group()]
			),
			default => $this->l10n->t('No account is chosen.'),
		};
	}//end whyUnusable()
}//end class
