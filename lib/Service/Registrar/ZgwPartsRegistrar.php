<?php

/**
 * Dossiq ZGW parts registrar.
 *
 * Builds the caller check and the field mapper of the ZGW APIs in the container, so the ZGW
 * service takes them ready-made instead of building them from the services behind them.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Service\Registrar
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
 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Registrar;

use OCA\Dossiq\Service\CommunicationChannel;
use OCA\Dossiq\Service\Zgw\ApiCredentialResolver;
use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registers the ZGW caller check and field mapper; their OpenRegister services are optional.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
 */
class ZgwPartsRegistrar {
	/**
	 * Register the caller check and the field mapper.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(
			ZgwCallerAuth::class,
			static function (ContainerInterface $c): ZgwCallerAuth {
				$logger = $c->get(LoggerInterface::class);

				return new ZgwCallerAuth(
					credentials: $c->get(ApiCredentialResolver::class),
					consumerMapper: self::optional(container: $c, name: 'OCA\\OpenRegister\\Db\\ConsumerMapper', logger: $logger),
					logger: $logger
				);
			}
		);

		$context->registerService(
			ZgwFieldMapping::class,
			static function (ContainerInterface $c): ZgwFieldMapping {
				return new ZgwFieldMapping(
					mappingService: self::optional(
						container: $c,
						name: 'OCA\\OpenRegister\\Service\\MappingService',
						logger: $c->get(LoggerInterface::class)
					),
					channels: $c->get(CommunicationChannel::class)
				);
			}
		);
	}//end register()

	/**
	 * An OpenRegister service, or null with a warning when OpenRegister is not there.
	 *
	 * @param ContainerInterface $container The container.
	 * @param string             $name      The OpenRegister class name.
	 * @param LoggerInterface    $logger    Where the warning goes.
	 *
	 * @return object|null
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	private static function optional(ContainerInterface $container, string $name, LoggerInterface $logger): ?object {
		try {
			return $container->get($name);
		} catch (\Throwable $e) {
			$logger->warning('ZGW: '.$name.' not available', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end optional()
}//end class
