<?php

/**
 * Structural guard: CitizenLookupGuard is not a second evaluator of OpenRegister's declaration.
 *
 * Which fields a group may read is declared on the `contactmoment` schema and
 * enforced by OpenRegister. A guard that read that declaration itself would be a
 * second answer to the same question, and would sooner or later disagree with
 * the first. The guard may only take a fixed list of keys OUT of a payload; it
 * may not read a schema, a property or an `authorization` block to decide.
 *
 * Comments are stripped before the scan: the class documentation explains the
 * declaration at length, and naming it is not reading it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/security-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The guard's code names no schema, property or authorization block.
 */
#[CoversNothing]
class CitizenLookupGuardReadsNoDeclarationTest extends TestCase {
	/**
	 * The guard under scan.
	 *
	 * @var string
	 */
	private const GUARD = __DIR__.'/../../../lib/Service/CitizenLookupGuard.php';

	/**
	 * Words whose presence in code means the guard reads the declaration.
	 *
	 * @var list<string>
	 */
	private const DECLARATION_WORDS = ['schema', 'authorization', 'properties', 'getProperty', 'ObjectService', 'Mapper'];

	/**
	 * The guard's executable code reads no part of the schema declaration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-hardening/spec.md#scenario-the-guard-no-longer-decides
	 */
	public function testTheGuardReadsNoSchemaPropertyOrAuthorizationBlock(): void {
		$code = $this->codeWithoutComments(file: self::GUARD);

		$this->assertStringContainsString(needle: 'class CitizenLookupGuard', haystack: $code);
		foreach (self::DECLARATION_WORDS as $word) {
			$this->assertStringNotContainsStringIgnoringCase(
				needle: $word,
				haystack: $code,
				message: "CitizenLookupGuard code mentions '$word': it may not read the field declaration itself"
			);
		}
	}//end testTheGuardReadsNoSchemaPropertyOrAuthorizationBlock()

	/**
	 * The file's PHP source with every comment and docblock removed.
	 *
	 * @param string $file The PHP file
	 *
	 * @return string
	 */
	private function codeWithoutComments(string $file): string {
		$code = '';
		foreach (token_get_all((string) file_get_contents(filename: $file)) as $token) {
			if (is_array(value: $token) === false) {
				$code .= $token;
				continue;
			}

			if ($token[0] !== T_COMMENT && $token[0] !== T_DOC_COMMENT) {
				$code .= $token[1];
			}
		}

		return $code;
	}//end codeWithoutComments()
}//end class
