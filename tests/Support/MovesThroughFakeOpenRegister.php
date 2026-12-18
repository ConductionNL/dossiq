<?php

/**
 * One in-memory OpenRegister per test, for tests that build the status-transition engine.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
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

namespace OCA\Dossiq\Tests\Support;

/**
 * Hands out the same fake OpenRegister for the whole test.
 */
trait MovesThroughFakeOpenRegister {

	/**
	 * The fake, made on first use.
	 *
	 * @var FakeOpenRegisterMoves|null
	 */
	private ?FakeOpenRegisterMoves $fakeOpenRegisterMoves = null;

	/**
	 * The test's fake OpenRegister.
	 *
	 * @return FakeOpenRegisterMoves
	 */
	protected function fakeOpenRegister(): FakeOpenRegisterMoves {
		if ($this->fakeOpenRegisterMoves === null) {
			$this->fakeOpenRegisterMoves = new FakeOpenRegisterMoves();
		}

		return $this->fakeOpenRegisterMoves;
	}//end fakeOpenRegister()
}//end trait
