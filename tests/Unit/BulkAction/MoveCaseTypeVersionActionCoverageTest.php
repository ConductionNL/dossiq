<?php

/**
 * MoveCaseTypeVersionAction label and description tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\BulkAction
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
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BulkAction;

use OCA\Dossiq\BulkAction\MoveCaseTypeVersionAction;
use OCA\Dossiq\Kernel\Contracts\CaseVersionMoveInterface;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The action's label and description are translated.
 */
#[CoversClass(\OCA\Dossiq\BulkAction\MoveCaseTypeVersionAction::class)]
class MoveCaseTypeVersionActionCoverageTest extends TestCase {

	/**
	 * The label and the description go through the translator.
	 *
	 * @return void
	 */
	public function testTheLabelAndDescriptionAreTranslated(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->expects($this->exactly(count: 2))
			->method('t')
			->willReturnCallback(static fn (string $text): string => 'NL: ' . $text);

		$action = new MoveCaseTypeVersionAction(move: $this->createMock(originalClassName: CaseVersionMoveInterface::class), l10n: $l10n);

		$this->assertSame(expected: 'NL: Move the cases to another version of their case type', actual: $action->getLabel());
		$this->assertStringStartsWith(prefix: 'NL: Moves every selected case onto the named version', string: $action->getDescription());
	}//end testTheLabelAndDescriptionAreTranslated()
}//end class
