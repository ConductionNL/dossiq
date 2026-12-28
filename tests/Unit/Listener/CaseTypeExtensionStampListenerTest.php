<?php

/**
 * CaseTypeExtensionStampListener unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CaseTypeExtensionStampListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\CaseTypeExtensionStampListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\CaseOnSave::class)]
class CaseTypeExtensionStampListenerTest extends TestCase {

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
		'ct-extend' => ['extensionAllowed' => true, 'extensionPeriod' => 'P42D'],
		'ct-closed' => ['extensionAllowed' => false, 'extensionPeriod' => 'P42D'],
		'ct-none' => ['title' => 'Melding'],
	];

	/**
	 * The listener over a resolver that answers TYPES, or throws.
	 *
	 * @param bool                 $fails  Whether reading a case type fails.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return CaseTypeExtensionStampListener
	 */
	private function listener(bool $fails = false, ?LoggerInterface $logger = null): CaseTypeExtensionStampListener {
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

		return new CaseTypeExtensionStampListener(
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
	 * A new case takes its type's rule, next to what the save already changes.
	 *
	 * @return void
	 */
	public function testANewCaseTakesItsTypesRule(): void {
		$created = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-extend']));
		$created->setModifiedData(['title' => 'Dakkapel']);
		$this->listener()->handle($created);
		$this->assertSame(
			expected: ['title' => 'Dakkapel', 'extensionAllowed' => true, 'extensionPeriod' => 'P42D'],
			actual: $created->getModifiedData()
		);
	}//end testANewCaseTakesItsTypesRule()

	/**
	 * A type that allows no extension, or says nothing, stamps false and no period; a case that carries its rule is left alone.
	 *
	 * @return void
	 */
	public function testTheRuleFollowsTheType(): void {
		foreach (['ct-closed', 'ct-none'] as $type) {
			$moved = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => $type, 'extensionAllowed' => true, 'extensionPeriod' => 'P42D']));
			$this->listener()->handle($moved);
			$this->assertSame(expected: ['extensionAllowed' => false, 'extensionPeriod' => null], actual: $moved->getModifiedData());
		}

		// Only the allowance differs: the rule is written all the same.
		$allowance = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-closed', 'extensionAllowed' => true, 'extensionPeriod' => null]));
		$this->listener()->handle($allowance);
		$this->assertSame(expected: ['extensionAllowed' => false, 'extensionPeriod' => null], actual: $allowance->getModifiedData());

		$same = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-extend', 'extensionAllowed' => true, 'extensionPeriod' => 'P42D']));
		$this->listener()->handle($same);
		$this->assertSame(expected: [], actual: $same->getModifiedData());
	}//end testTheRuleFollowsTheType()

	/**
	 * Another schema, a case without a type and an unreadable type leave the save as it was.
	 *
	 * @return void
	 */
	public function testNothingToStampLeavesTheSaveAlone(): void {
		$other = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-extend'], schema: 'permit-schema-id'));
		$this->listener()->handle($other);
		$this->assertSame(expected: [], actual: $other->getModifiedData());

		$untyped = new ObjectCreatingEvent($this->entity(payload: ['title' => 'Zonder type']));
		$this->listener()->handle($untyped);
		$this->assertSame(expected: [], actual: $untyped->getModifiedData());

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$failed = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-extend']));
		$this->listener(fails: true, logger: $logger)->handle($failed);
		$this->assertSame(expected: [], actual: $failed->getModifiedData());
	}//end testNothingToStampLeavesTheSaveAlone()
}//end class
