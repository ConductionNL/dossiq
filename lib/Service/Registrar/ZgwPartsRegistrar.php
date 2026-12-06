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
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Registrar;

use OCA\Dossiq\Service\CommunicationChannel;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ApiCredentialResolver;
use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registers the ZGW caller check and field mapper; their OpenRegister services are optional (null without OpenRegister).
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
class ZgwPartsRegistrar {
	/**
	 * Register the caller check and the field mapper.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(
			ZgwCallerAuth::class,
			static function (ContainerInterface $c): ZgwCallerAuth {
				return new ZgwCallerAuth(
					credentials: $c->get(ApiCredentialResolver::class),
					consumerMapper: $c->get(OpenRegisterBridge::class)->classNamed(class: 'OCA\\OpenRegister\\Db\\ConsumerMapper'),
					logger: $c->get(LoggerInterface::class)
				);
			}
		);

		$context->registerService(
			ZgwFieldMapping::class,
			static function (ContainerInterface $c): ZgwFieldMapping {
				return new ZgwFieldMapping(
					mappingService: $c->get(OpenRegisterBridge::class)->classNamed(class: 'OCA\\OpenRegister\\Service\\MappingService'),
					channels: $c->get(CommunicationChannel::class)
				);
			}
		);
	}//end register()
}//end class
