<?php

/**
 * CaseOpeningDefaultsListener edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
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
use OCA\Dossiq\Listener\CaseOpeningDefaultsListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An unreadable or empty case type fills nothing; a blank field the writer sent is filled.
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseOpeningDefaultsListener::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CaseOpeningDefaults::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
class CaseOpeningDefaultsListenerCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Wire the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Run the listener over one new case of type `woo`.
	 *
	 * @param CaseTypeResolverInterface $resolver The resolver.
	 * @param array<string, mixed>      $payload  The new case.
	 *
	 * @return array<string, mixed> The modified data.
	 */
	private function create(CaseTypeResolverInterface $resolver, array $payload): array {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['case_schema' => 'case-schema-id'][$key] ?? $default)
		);

		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema('case-schema-id');
		$entity->setUuid('case-1');
		$event = new ObjectCreatingEvent($entity);

		(new CaseOpeningDefaultsListener(settingsService: $settings, resolver: $resolver, logger: $this->logger))->handle(event: $event);

		return $event->getModifiedData();
	}//end create()

	/**
	 * A case type that cannot be read is logged at debug and fills nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeFillsNothing(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->with('woo')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('debug')->with(
			'Dossiq: the case type of a new case could not be read for its opening defaults',
			['caseType' => 'woo', 'error' => 'gone']
		);

		self::assertSame(expected: [], actual: $this->create(resolver: $resolver, payload: ['caseType' => 'woo']));
	}//end testAnUnreadableCaseTypeFillsNothing()

	/**
	 * A case type that resolves to nothing fills nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyCaseTypeFillsNothing(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->expects($this->once())->method('effectiveCaseType')->with('woo')->willReturn([]);

		self::assertSame(expected: [], actual: $this->create(resolver: $resolver, payload: ['caseType' => 'woo', 'assignedGroup' => '']));
	}//end testAnEmptyCaseTypeFillsNothing()

	/**
	 * A blank field the writer sent is replaced by the case type's default; a filled one is kept.
	 *
	 * @return void
	 */
	public function testABlankFieldIsFilled(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->willReturn(['id' => 'woo', 'confidentiality' => 'intern']);

		self::assertSame(
			expected: ['confidentiality' => 'intern'],
			actual: $this->create(resolver: $resolver, payload: ['caseType' => 'woo', 'confidentiality' => ' ', 'title' => 'Kept'])
		);
	}//end testABlankFieldIsFilled()
}//end class
