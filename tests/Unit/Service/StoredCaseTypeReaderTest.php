<?php

/**
 * Tests for the shared stored case-type read.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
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

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CasePlanProjectionService;
use OCA\Dossiq\Service\CaseTypeSlugResolver;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\StoredCaseTypeReader;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An object service that counts its finds.
 */
class CountingCaseTypeObjectService {

	/**
	 * Every find, as [id, render, rbac].
	 *
	 * @var array<int, array{0: string, 1: bool, 2: bool}>
	 */
	public array $finds = [];

	/**
	 * What the next find does: 'row', 'missing' or 'fail'.
	 *
	 * @var string
	 */
	public string $answer = 'row';

	/**
	 * Find one object.
	 *
	 * @param string                 $id             The id.
	 * @param ObjectFindOptions|null $options        The options.
	 * @param bool                   $_rbac          RBAC on.
	 * @param bool                   $_multitenancy  Multitenancy on.
	 *
	 * @return array<string, mixed>
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
		$this->finds[] = [$id, (bool)($options?->render ?? true), $_rbac];
		if ($this->answer === 'missing') {
			throw new DoesNotExistException('no such case type');
		}

		if ($this->answer === 'fail') {
			throw new RuntimeException('database gone');
		}

		return ['identifier' => 'bezwaar', 'handlingModel' => 'bpmn'];
	}//end find()
}//end class

/**
 * The stored case-type read is made once per request and shared.
 */
class StoredCaseTypeReaderTest extends TestCase {

	private const CASE_TYPE = '3c0f5a00-0000-4000-a000-00000000a001';

	private CountingCaseTypeObjectService $objects;

	private SettingsService $settings;

	/**
	 * Set up a settings service that hands out the counting object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new CountingCaseTypeObjectService();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'case_type_schema' => 'caseType'][$key] ?? ''
		);
		$this->settings = $settings;
	}//end setUp()

	/**
	 * Two reads of one case type ask OpenRegister once, stored and unscoped.
	 *
	 * @return void
	 */
	public function testASecondReadIsServedFromTheFirst(): void {
		$reader = new StoredCaseTypeReader($this->settings);

		$this->assertSame('bezwaar', $reader->read(self::CASE_TYPE)['identifier']);
		$this->assertSame('bezwaar', $reader->read(self::CASE_TYPE)['identifier']);
		$this->assertSame([[self::CASE_TYPE, false, false]], $this->objects->finds);
	}//end testASecondReadIsServedFromTheFirst()

	/**
	 * An empty id, or a missing register or case type setting, asks OpenRegister nothing and answers null.
	 *
	 * @return void
	 */
	public function testNothingIsAskedWithoutAnIdOrTheSettings(): void {
		$reader = new StoredCaseTypeReader($this->settings);
		$this->assertNull($reader->read(''));

		foreach (['register', 'case_type_schema'] as $missing) {
			$settings = $this->createMock(SettingsService::class);
			$settings->method('getObjectService')->willReturn($this->objects);
			$settings->method('getConfigValue')->willReturnCallback(
				static fn (string $key): string => ($key === $missing) ? '' : 'set'
			);

			$this->assertNull((new StoredCaseTypeReader($settings))->read(self::CASE_TYPE));
		}

		$this->assertSame([], $this->objects->finds);
	}//end testNothingIsAskedWithoutAnIdOrTheSettings()

	/**
	 * A case type that is not there is asked for once.
	 *
	 * @return void
	 */
	public function testAMissIsKept(): void {
		$this->objects->answer = 'missing';
		$reader = new StoredCaseTypeReader($this->settings);

		$this->assertNull($reader->read(self::CASE_TYPE));
		$this->assertNull($reader->read(self::CASE_TYPE));
		$this->assertCount(1, $this->objects->finds);
	}//end testAMissIsKept()

	/**
	 * A failed read is thrown and not kept, so the next read asks again.
	 *
	 * @return void
	 */
	public function testAFailureIsNotKept(): void {
		$this->objects->answer = 'fail';
		$reader = new StoredCaseTypeReader($this->settings);

		try {
			$reader->read(self::CASE_TYPE);
			$this->fail('The failed read was not thrown.');
		} catch (RuntimeException $e) {
			$this->assertSame('database gone', $e->getMessage());
		}

		$this->objects->answer = 'row';
		$this->assertSame('bezwaar', $reader->read(self::CASE_TYPE)['identifier']);
		$this->assertCount(2, $this->objects->finds);
	}//end testAFailureIsNotKept()

	/**
	 * After forget() the next read asks OpenRegister again.
	 *
	 * @return void
	 */
	public function testForgetDropsTheRead(): void {
		$reader = new StoredCaseTypeReader($this->settings);
		$reader->read(self::CASE_TYPE);
		$reader->forget(self::CASE_TYPE);
		$reader->read(self::CASE_TYPE);

		$this->assertCount(2, $this->objects->finds);
	}//end testForgetDropsTheRead()

	/**
	 * The slug resolver and the case plan projection share one read of the
	 * case type behind a new case.
	 *
	 * @return void
	 */
	public function testTheSlugResolverAndTheProjectionShareOneRead(): void {
		$reader = new StoredCaseTypeReader($this->settings);
		$logger = $this->createMock(LoggerInterface::class);
		$resolver = new CaseTypeSlugResolver($this->settings, $logger, null, $reader);
		$projection = new CasePlanProjectionService($this->settings, $logger, null, $reader);

		$this->assertSame('bezwaar', $resolver->toSlug(self::CASE_TYPE));
		$this->assertSame('case_not_cmmn_managed', $projection->projectForCase(caseId: 'case-1', caseTypeId: self::CASE_TYPE)['reason']);
		$this->assertCount(1, $this->objects->finds);
	}//end testTheSlugResolverAndTheProjectionShareOneRead()
}//end class
