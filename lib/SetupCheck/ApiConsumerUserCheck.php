<?php

/**
 * Dossiq ApiConsumerUserCheck.
 *
 * Tells the admin, in the administration overview, which OpenRegister API
 * consumers have no usable Nextcloud user. A ZGW call runs as its consumer's
 * user; a consumer without one reads OpenRegister as nobody, and sees nothing
 * once OpenRegister lets only signed-in callers read an unmarked schema.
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
 * @spec openspec/specs/public-api-access/spec.md#requirement-a-consumer-without-a-usable-user-is-named-to-the-administrator-req-paa-05
 */

declare(strict_types=1);

namespace OCA\Dossiq\SetupCheck;

use OCP\IL10N;
use OCP\IUserManager;
use OCP\SetupCheck\ISetupCheck;
use OCP\SetupCheck\SetupResult;
use Override;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Warns while an OpenRegister API consumer has no user, an unknown user or a disabled user.
 *
 * @spec openspec/specs/public-api-access/spec.md#requirement-a-consumer-without-a-usable-user-is-named-to-the-administrator-req-paa-05
 */
class ApiConsumerUserCheck implements ISetupCheck {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container   Finds OpenRegister's ConsumerMapper.
	 * @param IUserManager       $userManager Finds each consumer's user.
	 * @param IL10N              $l10n        The localisation service.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IUserManager $userManager,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The name in the administration overview.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/public-api-access/spec.md#requirement-a-consumer-without-a-usable-user-is-named-to-the-administrator-req-paa-05
	 */
	#[Override]
	public function getName(): string {
		return $this->l10n->t('Dossiq API consumers');
	}//end getName()

	/**
	 * The category in the administration overview.
	 *
	 * @return string The category.
	 *
	 * @spec openspec/specs/public-api-access/spec.md#requirement-a-consumer-without-a-usable-user-is-named-to-the-administrator-req-paa-05
	 */
	#[Override]
	public function getCategory(): string {
		return 'security';
	}//end getCategory()

	/**
	 * Run the check.
	 *
	 * @return SetupResult The result.
	 *
	 * @spec openspec/specs/public-api-access/spec.md#requirement-a-consumer-without-a-usable-user-is-named-to-the-administrator-req-paa-05
	 */
	#[Override]
	public function run(): SetupResult {
		$outcome = new SetupOutcome();
		try {
			$consumers = (array)$this->container->get('OCA\OpenRegister\Db\ConsumerMapper')->findAll();
		} catch (Throwable) {
			return $outcome->warning($this->l10n->t('The OpenRegister API consumers could not be read.'));
		}

		$without = $this->namesWithoutUser(consumers: $consumers);
		if ($without === []) {
			return $outcome->success($this->l10n->t('Every OpenRegister API consumer runs as a Nextcloud user.'));
		}

		// phpcs:ignore Generic.Files.LineLength.MaxExceeded
		$advice = $this->l10n->t('Their ZGW calls read OpenRegister without a signed-in user, and see nothing once OpenRegister lets only signed-in callers read by default. Link an enabled user to each one on the OpenRegister API keys screen.');

		return $outcome->warning(
			$this->l10n->t('These API consumers have no usable Nextcloud user: %s.', [implode(', ', $without)]).' '.$advice
		);
	}//end run()

	/**
	 * The names of the consumers that cannot run as a Nextcloud user.
	 *
	 * @param array $consumers The OpenRegister API consumers.
	 *
	 * @return string[] The consumer names, in order.
	 */
	private function namesWithoutUser(array $consumers): array {
		$without = [];
		foreach ($consumers as $consumer) {
			if ($this->hasUsableUser(userId: $consumer->getUserId()) === false) {
				$without[] = (string)($consumer->getName() ?? $consumer->getId());
			}
		}

		return $without;
	}//end namesWithoutUser()

	/**
	 * Whether the user id names an existing, enabled user.
	 *
	 * @param string|null $userId The consumer's user id.
	 *
	 * @return bool True when the consumer can run as that user.
	 */
	private function hasUsableUser(?string $userId): bool {
		if ($userId === null || $userId === '') {
			return false;
		}

		$user = $this->userManager->get($userId);
		return $user !== null && $user->isEnabled() === true;
	}//end hasUsableUser()
}//end class
