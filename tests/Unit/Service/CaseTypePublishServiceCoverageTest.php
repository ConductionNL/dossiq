<?php

/**
 * CaseTypePublishService with a rule projector, and the writes that cannot be made.
 *
 * A case type with conditional rules has its entry requirements derived onto it
 * and the rules' own publish warnings appended to the answer. A missing object
 * store refuses the publish, and a template write that fails publishes the
 * case type without a version.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Access\CaseFieldRoleProjector;
use OCA\Dossiq\Service\CaseType\CaseTypeRuleProjector;
use OCA\Dossiq\Service\CaseType\CaseTypeVersionWindow;
use OCA\Dossiq\Service\CaseType\PublicationChecks;
use OCA\Dossiq\Service\CaseTypePublishService;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Status\CaseStateFieldRuleProjector;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Publishing through mocked collaborators.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTypePublishService::class)]
final class CaseTypePublishServiceCoverageTest extends TestCase {

	/**
	 * The settings double.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService&MockObject $settings;

	/**
	 * The store double.
	 *
	 * @var CaseTypeStore&MockObject
	 */
	private CaseTypeStore&MockObject $store;

	/**
	 * The rule projector double.
	 *
	 * @var CaseTypeRuleProjector&MockObject
	 */
	private CaseTypeRuleProjector&MockObject $rules;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'register' ? 'dossiq' : $key)
		);
		$this->store = $this->createMock(CaseTypeStore::class);
		$this->store->method('readCaseType')->willReturn(['id' => 'ct', 'isDraft' => true, 'version' => 2]);
		$this->rules = $this->createMock(CaseTypeRuleProjector::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over the doubles.
	 *
	 * @return CaseTypePublishService
	 */
	private function service(): CaseTypePublishService {
		$checks = $this->createMock(PublicationChecks::class);
		$checks->method('validate')->willReturn([]);
		$checks->method('warnings')->willReturn(['Awb 4:3a']);
		$window = $this->createMock(CaseTypeVersionWindow::class);
		$window->method('today')->willReturn('2026-12-10');
		$window->method('open')->willReturnArgument(0);

		return new CaseTypePublishService(
			settingsService: $this->settings,
			store: $this->store,
			checks: $checks,
			fieldRules: $this->createMock(CaseStateFieldRuleProjector::class),
			fieldRoles: $this->createMock(CaseFieldRoleProjector::class),
			window: $window,
			logger: $this->logger,
			rules: $this->rules,
		);
	}//end service()

	/**
	 * The rules derive the entry requirements and add their warnings; a failing template write drops the version.
	 *
	 * @return void
	 */
	public function testRulesAreProjectedAndAFailedTemplateWriteHasNoVersion(): void {
		$saved = [];
		$objectService = new class($saved) {
			/**
			 * @param array<int, array<string, mixed>> $saved The writes, by reference.
			 */
			public function __construct(private array &$saved) {
			}

			/**
			 * Accept the case type, refuse the template.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null): array {
				if (($object['id'] ?? '') === 'wf') {
					throw new RuntimeException('template unwritable');
				}

				$this->saved[] = $object;
				return $object;
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->store->method('activeTemplate')->willReturn(['id' => 'wf', 'version' => 4]);
		$this->rules->expects($this->once())->method('entryRequirements')
			->willReturn(['requires' => ['kvk']]);
		$this->rules->expects($this->once())->method('publish')->with('ct')
			->willReturn(['Rule 3 has no action']);
		$this->logger->expects($this->once())->method('error')
			->with('Case type publish: save failed', ['exception' => 'template unwritable', 'schema' => 'workflow_template_schema']);

		$result = $this->service()->publish(caseTypeId: 'ct', changeNote: 'v2');

		$this->assertTrue($result['published']);
		$this->assertNull($result['version']);
		$this->assertSame(['Awb 4:3a', 'Rule 3 has no action'], $result['warnings']);
		$this->assertSame(['requires' => ['kvk']], $saved[0]['entryRequirements']);
		$this->assertFalse($saved[0]['isDraft']);
	}//end testRulesAreProjectedAndAFailedTemplateWriteHasNoVersion()

	/**
	 * Without an object store the case type is not saved and the publish is refused.
	 *
	 * @return void
	 */
	public function testNoObjectStoreRefusesThePublish(): void {
		$this->settings->method('getObjectService')->willReturn(null);
		$this->rules->expects($this->never())->method('publish');
		$this->store->expects($this->never())->method('activeTemplate');

		$result = $this->service()->publish(caseTypeId: 'ct', changeNote: '');

		$this->assertSame(
			['published' => false, 'findings' => ['The case type could not be saved.'], 'warnings' => ['Awb 4:3a'], 'version' => null],
			$result
		);
	}//end testNoObjectStoreRefusesThePublish()
}//end class
