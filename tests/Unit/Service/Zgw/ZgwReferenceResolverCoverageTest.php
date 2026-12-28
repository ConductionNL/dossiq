<?php

/**
 * ZgwReferenceResolver URL refusal tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md#task-decomp-041
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\FieldValidator;
use OCA\Dossiq\Service\Zgw\ZgwReferenceResolver;
use OCA\Dossiq\Service\Zgw\ZgwRuleLookups;
use OCA\Dossiq\Service\Zgw\ZgwRuleResults;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A URL that names no resource is refused with the field's refusal.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwReferenceResolver::class)]
class ZgwReferenceResolverCoverageTest extends TestCase {

	/**
	 * The rule results.
	 *
	 * @var ZgwRuleResults&MockObject
	 */
	private ZgwRuleResults $results;

	/**
	 * The field validator.
	 *
	 * @var FieldValidator&MockObject
	 */
	private FieldValidator $validator;

	/**
	 * The resolver under test.
	 *
	 * @var ZgwReferenceResolver
	 */
	private ZgwReferenceResolver $resolver;

	/**
	 * Build the resolver; every URL is well formed.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->results = $this->createMock(originalClassName: ZgwRuleResults::class);
		$this->results->method('fieldRefusal')->willReturnCallback(
			static fn (string $fieldName, string $code, string $detail, string $reason): array => [$fieldName, $code, $reason]
		);
		$this->validator = $this->createMock(originalClassName: FieldValidator::class);
		$this->validator->method('isValidUrl')->willReturn(true);
		$this->resolver = new ZgwReferenceResolver(
			results: $this->results,
			lookups: $this->createMock(originalClassName: ZgwRuleLookups::class),
			fieldValidator: $this->validator,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * An informatieobject URL without a UUID is refused as such.
	 *
	 * @return void
	 */
	public function testAnInformatieobjectUrlWithoutAUuidIsRefused(): void {
		$this->validator->method('extractUuid')->willReturn(null);

		$this->assertSame(
			expected: ['informatieobject', 'bad-url', 'De informatieobject URL bevat geen geldig UUID.'],
			actual: $this->resolver->informatieobjectUrlError(ioUrl: 'https://drc.example/api/v1/enkelvoudiginformatieobjecten/')
		);
	}//end testAnInformatieobjectUrlWithoutAUuidIsRefused()

	/**
	 * An external URL whose path ends in no UUID, or in nothing at all, is an invalid resource.
	 *
	 * @return void
	 */
	public function testAnExternalUrlWithoutAResourceIsRefused(): void {
		$asked = [];
		$this->validator->method('isUuid')->willReturnCallback(
			static function (string $value) use (&$asked): bool {
				$asked[] = $value;
				return false;
			}
		);

		$bare = $this->resolver->externalUrlError(url: 'https://zrc.example/', fieldName: 'zaak');
		$named = $this->resolver->externalUrlError(url: 'https://zrc.example/api/zaken/not-a-uuid', fieldName: 'zaak');

		$this->assertSame(expected: ['', 'not-a-uuid'], actual: $asked);
		$this->assertSame(expected: 'invalid-resource', actual: $bare[1]);
		$this->assertSame(expected: 'invalid-resource', actual: $named[1]);
		$this->assertSame(expected: 'zaak', actual: $named[0]);
	}//end testAnExternalUrlWithoutAResourceIsRefused()
}//end class
