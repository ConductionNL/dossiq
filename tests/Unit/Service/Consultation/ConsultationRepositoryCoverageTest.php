<?php

/**
 * Dossiq ConsultationRepositoryCoverageTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The case number an inbox row names, read from the case it opens.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
 */
#[CoversClass(ConsultationRepository::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
class ConsultationRepositoryCoverageTest extends TestCase {

	/**
	 * The case is read in the configured register and case schema and its identifier answered.
	 *
	 * @return void
	 */
	public function testTheCaseIdentifierIsReadFromTheCase(): void {
		$objects = $this->objects(cases: ['case-1' => ['id' => 'case-1', 'identifier' => 'ZAAK-2026-0001'], 'case-2' => ['id' => 'case-2']]);
		$repository = $this->repository(objects: $objects, config: ['register' => '5', 'case_schema' => '9']);

		self::assertSame(expected: 'ZAAK-2026-0001', actual: $repository->caseIdentifier(caseId: 'case-1'));
		self::assertSame(expected: '', actual: $repository->caseIdentifier(caseId: 'case-2'), message: 'a case without a number');
		self::assertSame(expected: '', actual: $repository->caseIdentifier(caseId: 'gone'), message: 'a case that does not exist');
		self::assertSame(expected: [['case-1', '5', '9'], ['case-2', '5', '9'], ['gone', '5', '9']], actual: $objects->finds);
	}//end testTheCaseIdentifierIsReadFromTheCase()

	/**
	 * Without a case id, OpenRegister, a register or a case schema nothing is read and the number is empty.
	 *
	 * @return void
	 */
	public function testWithoutAnythingToReadTheIdentifierIsEmpty(): void {
		$objects = $this->objects(cases: ['case-1' => ['identifier' => 'ZAAK-1']]);
		$full    = ['register' => '5', 'case_schema' => '9'];

		self::assertSame(expected: '', actual: $this->repository(objects: $objects, config: $full)->caseIdentifier(caseId: ''));
		self::assertSame(expected: '', actual: $this->repository(objects: null, config: $full)->caseIdentifier(caseId: 'case-1'));
		self::assertSame(expected: '', actual: $this->repository(objects: $objects, config: ['case_schema' => '9'])->caseIdentifier(caseId: 'case-1'));
		self::assertSame(expected: '', actual: $this->repository(objects: $objects, config: ['register' => '5'])->caseIdentifier(caseId: 'case-1'));
		self::assertSame(expected: [], actual: $objects->finds);
	}//end testWithoutAnythingToReadTheIdentifierIsEmpty()

	/**
	 * The repository over the given object service and settings.
	 *
	 * @param object|null           $objects The object service, null without OpenRegister.
	 * @param array<string, string> $config  The settings.
	 *
	 * @return ConsultationRepository
	 */
	private function repository(?object $objects, array $config): ConsultationRepository {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default=''): string => ($config[$key] ?? $default)
		);

		return new ConsultationRepository(settingsService: $settings, logger: $this->createMock(LoggerInterface::class));
	}//end repository()

	/**
	 * An object service holding the given cases, recording each find as [id, register, schema].
	 *
	 * @param array<string, array<string, mixed>> $cases The cases by id.
	 *
	 * @return object
	 */
	private function objects(array $cases): object {
		return new class($cases) {

			/**
			 * The finds made.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $finds = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, array<string, mixed>> $cases The cases by id.
			 */
			public function __construct(private readonly array $cases) {
			}//end __construct()

			/**
			 * Find one object.
			 *
			 * @param string $id      The id.
			 * @param object $options The register and schema.
			 *
			 * @return array<string, mixed>
			 *
			 * @throws DoesNotExistException When there is no such case.
			 */
			public function find(string $id, object $options): array {
				$this->finds[] = [$id, (string)$options->register, (string)$options->schema];
				if (isset($this->cases[$id]) === false) {
					throw new DoesNotExistException('gone');
				}

				return $this->cases[$id];
			}//end find()
		};
	}//end objects()
}//end class
