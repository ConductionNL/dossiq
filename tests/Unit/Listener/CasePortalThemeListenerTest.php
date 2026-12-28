<?php

/**
 * CasePortalThemeListener unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CasePortalThemeListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\CasePortalThemeListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Portal\CaseTypeTheme::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\CaseOnSave::class)]
class CasePortalThemeListenerTest extends TestCase {

	/**
	 * The case schema id.
	 */
	private const SCHEMA = 'case-schema-id';

	/**
	 * The case types by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const TYPES = [
		'ct-own' => ['portalTheme' => 'afval', 'issuesPermit' => ['theme' => 'parkeren']],
		'ct-permit' => ['issuesPermit' => ['kind' => 'parkeren-bewoner', 'theme' => 'parkeren']],
		'ct-none' => ['title' => 'Melding'],
	];

	/**
	 * The listener over a resolver that answers TYPES, or throws.
	 *
	 * @param bool                 $fails  Whether reading a case type fails.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return CasePortalThemeListener
	 */
	private function listener(bool $fails = false, ?LoggerInterface $logger = null): CasePortalThemeListener {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'case_schema' => self::SCHEMA,
				default => '',
			}
		);

		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		if ($fails === true) {
			$resolver->method('effectiveCaseType')->willThrowException(new RuntimeException('store down'));
		} else {
			$resolver->method('effectiveCaseType')->willReturnCallback(static fn (string $id): array => (self::TYPES[$id] ?? []));
		}

		return new CasePortalThemeListener(
			settingsService: $settings,
			resolver: $resolver,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end listener()

	/**
	 * A saved object.
	 *
	 * @param array<string, mixed> $payload The fields.
	 * @param string               $schema  The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schema = self::SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid('case-1');

		return $entity;
	}//end entity()

	/**
	 * A new case of a permit type takes the permit's theme; the type's own theme wins over it.
	 *
	 * @return void
	 */
	public function testANewCaseTakesItsTypesTheme(): void {
		$permit = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-permit']));
		$this->listener()->handle($permit);
		$this->assertSame(expected: ['portalTheme' => 'parkeren'], actual: $permit->getModifiedData());

		$own = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-own']));
		$own->setModifiedData(['title' => 'Container']);
		$this->listener()->handle($own);
		$this->assertSame(expected: ['title' => 'Container', 'portalTheme' => 'afval'], actual: $own->getModifiedData());
	}//end testANewCaseTakesItsTypesTheme()

	/**
	 * A case moved to a type without a theme loses it; a case that already carries its theme is left alone.
	 *
	 * @return void
	 */
	public function testTheThemeFollowsTheType(): void {
		$moved = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-none', 'portalTheme' => 'parkeren']));
		$this->listener()->handle($moved);
		$this->assertSame(expected: ['portalTheme' => null], actual: $moved->getModifiedData());

		$same = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-permit', 'portalTheme' => 'parkeren']));
		$this->listener()->handle($same);
		$this->assertSame(expected: [], actual: $same->getModifiedData());
	}//end testTheThemeFollowsTheType()

	/**
	 * Another schema, a case without a type and an unreadable type leave the save as it was.
	 *
	 * @return void
	 */
	public function testNothingToStampLeavesTheSaveAlone(): void {
		$other = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-permit'], schema: 'permit-schema-id'));
		$this->listener()->handle($other);
		$this->assertSame(expected: [], actual: $other->getModifiedData());

		$untyped = new ObjectCreatingEvent($this->entity(payload: ['title' => 'Zonder type']));
		$this->listener()->handle($untyped);
		$this->assertSame(expected: [], actual: $untyped->getModifiedData());

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$failed = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-permit']));
		$this->listener(fails: true, logger: $logger)->handle($failed);
		$this->assertSame(expected: [], actual: $failed->getModifiedData());
	}//end testNothingToStampLeavesTheSaveAlone()
}//end class
