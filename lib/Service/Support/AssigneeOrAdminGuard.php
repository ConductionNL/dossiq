<?php

/**
 * Assignee Or Admin Guard
 *
 * Who may change a case: the person it is assigned to, or an administrator.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use Exception;
use OCA\Dossiq\Kernel\AppIdentity;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Refuses a change to a case by anyone but its assignee or an administrator.
 *
 * The body is the one DsoCaseService held; the group manager is still
 * resolved through the container, as it was there.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class AssigneeOrAdminGuard {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (IGroupManager resolved lazily).
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Authorise a zaak mutation for the given user.
	 *
	 * Checks whether the user is either the assigned user on the zaak or
	 * a Nextcloud administrator. Throws an exception if not authorised so
	 * that the controller can catch and return a 403 response.
	 *
	 * @param array<string,mixed> $case The zaak object array
	 * @param IUser               $user The authenticated user
	 *
	 * @return void
	 *
	 * @throws \Exception When the user is not authorised to mutate the zaak
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function authorize(array $case, IUser $user): void {
		$uid = $user->getUID();
		// The case schema declares `assignee`; the other two are older shapes.
		$assignee = (string)($case['assignee'] ?? ($case['assigneeUserId'] ?? ($case['handler'] ?? '')));

		if ($uid === $assignee) {
			return;
		}

		try {
			$groupManager = $this->container->get('OCP\IGroupManager');
			if ($groupManager->isAdmin(userId: $uid) === true) {
				return;
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq DsoCaseService: could not resolve IGroupManager for auth check: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
		}

		throw new Exception('Not authorized');
	}//end authorize()
}//end class
