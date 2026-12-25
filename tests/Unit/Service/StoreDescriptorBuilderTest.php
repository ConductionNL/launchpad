<?php

/**
 * StoreDescriptorBuilderTest
 *
 * The descriptor LaunchPad hands the engine for its dashboard store names this
 * app, the dashboard-template schema, the card map and the publish fields.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Service\StoreDescriptorBuilder;
use OCA\LaunchPad\Service\StoreService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\StoreDescriptorBuilder::class)]
class StoreDescriptorBuilderTest extends TestCase {
	/**
	 * Against an engine with the split descriptor, the listing names this app,
	 * the store schema, the default register and the card map; the sharing part
	 * has no configuration types and carries the publish fields and groups.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-store/spec.md
	 */
	public function testTheSplitDescriptorCarriesTheListingAndTheSharingPart(): void {
		if (class_exists('OCA\\OpenRegister\\AppHost\\Service\\StoreListing') === false) {
			$this->markTestSkipped(message: 'The installed OpenRegister predates the split store descriptor.');
		}

		$descriptor = (new StoreDescriptorBuilder())->build();

		$this->assertSame(expected: Application::APP_ID, actual: $descriptor->listing->appId);
		$this->assertSame(expected: StoreService::REMOTE_SCHEMA, actual: $descriptor->listing->schema);
		$this->assertSame(expected: StoreService::DEFAULT_REGISTER, actual: $descriptor->listing->defaultRegister);
		$this->assertSame(expected: StoreService::CARD_FIELDS, actual: $descriptor->listing->cardFields);
		$this->assertSame(expected: [], actual: $descriptor->sharing->types);
		$this->assertSame(expected: StoreService::PUBLISH_FIELDS, actual: $descriptor->sharing->publishFields);
		$this->assertSame(expected: StoreService::PUBLISH_GROUPS, actual: $descriptor->sharing->publishGroups);
	}//end testTheSplitDescriptorCarriesTheListingAndTheSharingPart()
}//end class
