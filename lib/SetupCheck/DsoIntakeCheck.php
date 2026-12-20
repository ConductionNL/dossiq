<?php

/**
 * Dossiq DsoIntakeCheck.
 *
 * Tells the admin, in the administration overview, when no DSO verzoek
 * becomes a case: `dso_vergunningaanvraag_schema` is empty, because integriq
 * is not installed or because an admin turned DSO intake off.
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
 * @spec openspec/specs/vth-dso-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\SetupCheck;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Support\FleetAppId;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\SetupCheck\ISetupCheck;
use OCP\SetupCheck\SetupResult;
use Override;

/**
 * Warns while DSO intake is off.
 *
 * @spec openspec/specs/vth-dso-integration/spec.md
 */
class DsoIntakeCheck implements ISetupCheck {

	/**
	 * The app config key that names the schema DSO intake reads.
	 *
	 * The dso-intake package fills it on install; an administrator may change
	 * or empty it.
	 *
	 * @var string
	 */
	public const KEY = 'dso_vergunningaanvraag_schema';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig  $appConfig  The app config.
	 * @param IAppManager $appManager The app manager.
	 * @param IL10N       $l10n       The localisation service.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $appManager,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The name in the administration overview.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/vth-dso-integration/spec.md
	 */
	#[Override]
	public function getName(): string {
		return $this->l10n->t('Dossiq DSO intake');
	}//end getName()

	/**
	 * The category in the administration overview.
	 *
	 * @return string The category.
	 *
	 * @spec openspec/specs/vth-dso-integration/spec.md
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
	 * @spec openspec/specs/vth-dso-integration/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function run(): SetupResult {
		$outcome = new SetupOutcome();
		$schema = $this->appConfig->getValueString(
			app: AppIdentity::APP_ID,
			key: self::KEY,
			default: ''
		);

		if ($schema !== '') {
			return $outcome->success(
				$this->l10n->t('A DSO verzoek becomes a case. DSO intake reads schema %s.', [$schema])
			);
		}

		return $outcome->warning($this->intakeOffAdvice());
	}//end run()

	/**
	 * Say that DSO intake is off and what turns it on.
	 *
	 * @return string The message, translated.
	 */
	private function intakeOffAdvice(): string {
		$off = $this->l10n->t('DSO intake is off, so no DSO verzoek becomes a case.');
		if (FleetAppId::isInstalled(appManager: $this->appManager, canonical: 'integriq') === false) {
			return $off.' '.$this->l10n->t('integriq is not installed. Install integriq and upgrade Dossiq to turn it on.');
		}

		return $off.' '.$this->l10n->t(
			'No DSO intake schema is set. Set dso_vergunningaanvraag_schema to the id of integriq\'s dso_verzoek schema to turn it on.'
		);
	}//end intakeOffAdvice()
}//end class
