<?php

/**
 * The public survivor endpoint renders the surviving case through OpenRegister's renderEntity().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Service\Cases\PublicSurvivorView;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;

#[UsesClass(\OCA\Dossiq\Service\Intake\CaseMatchSuggestion::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Service\Cases\PublicSurvivorView::class)]
#[CoversClass(\OCA\Dossiq\Controller\PublicCaseSurvivorController::class)]
class PublicCaseSurvivorRenderTest extends TestCase {

	/**
	 * The case is rendered with RBAC and multitenancy on and nothing extended.
	 *
	 * @return void
	 */
	public function testTheSurvivorIsRenderedWithAccessChecksOn(): void {
		$objects = new class {

			/**
			 * The render calls, as [rbac, multitenancy].
			 *
			 * @var array<int, array{bool, bool}>
			 */
			public array $renders = [];

			/**
			 * Answer one case entity.
			 *
			 * @param mixed ...$args The find arguments.
			 *
			 * @return ObjectEntity The case.
			 */
			public function find(mixed ...$args): ObjectEntity {
				$args = LegacyObjectArgs::flatten(args: $args);
				$entity = new ObjectEntity();
				$entity->setUuid('case-a');

				return $entity;
			}

			/**
			 * Render an entity, on OpenRegister's signature.
			 *
			 * @param ObjectEntity $entity        The entity.
			 * @param object|null  $selection     What to extend and filter; none here.
			 * @param bool         $_rbac         Apply RBAC.
			 * @param bool         $_multitenancy Apply organisation scoping.
			 *
			 * @return array<string, mixed> The rendered case.
			 */
			public function renderEntity(ObjectEntity $entity, ?object $selection = null, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->renders[] = [$_rbac, $_multitenancy];

				return ['id' => $entity->getUuid()];
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnMap([['register', '', 'dossiq'], ['case_schema', '', 'case']]);

		$view = new PublicSurvivorView(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: ['id' => 'case-a'], actual: $view->survivorSeenPublicly(caseId: 'case-a'));
		$this->assertSame([[true, true]], $objects->renders);
	}//end testTheSurvivorIsRenderedWithAccessChecksOn()
}//end class
