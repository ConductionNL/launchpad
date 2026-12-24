<?php

/**
 * AdminSettingMapperTest
 *
 * Unit tests for AdminSettingMapper: key lookup, the decoded settings map,
 * the update-or-insert write and the default for an absent key.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\AdminSettingMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Db\AdminSettingMapper::class)]
#[UsesTrait(\OCA\LaunchPad\Db\ColumnMatchQueries::class)]
#[UsesClass(\OCA\LaunchPad\Db\AdminSetting::class)]
class AdminSettingMapperTest extends TestCase {

	/**
	 * A setting is looked up by its key column.
	 *
	 * @return void
	 */
	public function testFindByKeyMatchesTheKeyColumn(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 4, 'setting_key' => 'theme', 'setting_value' => '"dark"']];

		$setting = (new AdminSettingMapper($recorder->connection()))->findByKey('theme');

		$this->assertSame('theme', $setting->getSettingKey());
		$this->assertContains('qb1.from("launchpad_admin_settings", null)', $recorder->calls);
		$this->assertContains('qb1.expr.eq("setting_key", ":p1", null)', $recorder->calls);
	}//end testFindByKeyMatchesTheKeyColumn()

	/**
	 * An absent key is a DoesNotExistException from the lookup.
	 *
	 * @return void
	 */
	public function testFindByKeyOfAnAbsentKeyThrows(): void {
		$recorder = new QueryRecorder(test: $this);

		$this->expectException(DoesNotExistException::class);

		(new AdminSettingMapper($recorder->connection()))->findByKey('missing');
	}//end testFindByKeyOfAnAbsentKeyThrows()

	/**
	 * Every row is returned keyed by its setting key, with the JSON value decoded.
	 *
	 * @return void
	 */
	public function testGetAllAsArrayDecodesEveryValue(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [
			['id' => 1, 'setting_key' => 'theme', 'setting_value' => '"dark"'],
			['id' => 2, 'setting_key' => 'limits', 'setting_value' => '{"tiles":12}'],
			['id' => 3, 'setting_key' => 'unset', 'setting_value' => null],
		];

		$all = (new AdminSettingMapper($recorder->connection()))->getAllAsArray();

		$this->assertSame(['theme' => 'dark', 'limits' => ['tiles' => 12], 'unset' => null], $all);
	}//end testGetAllAsArrayDecodesEveryValue()

	/**
	 * A stored value is returned decoded; an absent key answers the default.
	 *
	 * @return void
	 */
	public function testGetValueFallsBackToTheDefault(): void {
		$found = new QueryRecorder(test: $this);
		$found->rows = [['id' => 1, 'setting_key' => 'limit', 'setting_value' => '25']];
		$this->assertSame(25, (new AdminSettingMapper($found->connection()))->getValue('limit', 10));

		$absent = new QueryRecorder(test: $this);
		$this->assertSame(10, (new AdminSettingMapper($absent->connection()))->getValue('limit', 10));
	}//end testGetValueFallsBackToTheDefault()

	/**
	 * Writing an existing key updates that row with the encoded value.
	 *
	 * @return void
	 */
	public function testSetSettingUpdatesAnExistingKey(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 4, 'setting_key' => 'theme', 'setting_value' => '"light"']];

		$setting = (new AdminSettingMapper($recorder->connection()))->setSetting('theme', ['mode' => 'dark']);

		$this->assertSame('{"mode":"dark"}', $setting->getSettingValue());
		$this->assertSame(['mode' => 'dark'], $setting->getValueDecoded());
		$this->assertNotNull($setting->getUpdatedAt());
		$this->assertContains('qb2.update("launchpad_admin_settings", null)', $recorder->calls);
		$this->assertContains('qb2.set("setting_value", ":p2")', $recorder->calls);
		$this->assertContains('qb2.expr.eq("id", ":p4", null)', $recorder->calls);
		$this->assertSame([], preg_grep('/\.insert\(/', $recorder->calls));
	}//end testSetSettingUpdatesAnExistingKey()

	/**
	 * Writing a new key inserts a row carrying the key and the encoded value.
	 *
	 * @return void
	 */
	public function testSetSettingInsertsANewKey(): void {
		$recorder = new QueryRecorder(test: $this);

		$setting = (new AdminSettingMapper($recorder->connection()))->setSetting('limit', 25);

		$this->assertSame('limit', $setting->getSettingKey());
		$this->assertSame('25', $setting->getSettingValue());
		$this->assertNotNull($setting->getUpdatedAt());
		$this->assertContains('qb2.insert("launchpad_admin_settings")', $recorder->calls);
	}//end testSetSettingInsertsANewKey()

	/**
	 * Many reads in one request cost one query: the settings are read once.
	 *
	 * @return void
	 */
	public function testManyReadsCostOneQuery(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [
			['id' => 1, 'setting_key' => 'limit', 'setting_value' => '25'],
			['id' => 2, 'setting_key' => 'unset', 'setting_value' => null],
		];
		$mapper = new AdminSettingMapper($recorder->connection());

		$this->assertSame(expected: 25, actual: $mapper->getValue(key: 'limit', default: 10));
		$this->assertNull(actual: $mapper->getValue(key: 'unset', default: 'fallback'));
		$this->assertSame(expected: 'fallback', actual: $mapper->getValue(key: 'missing', default: 'fallback'));
		$this->assertSame(expected: ['limit' => 25, 'unset' => null], actual: $mapper->getAllAsArray());

		$this->assertCount(expectedCount: 1, haystack: preg_grep(pattern: '/\.executeQuery\(/', array: $recorder->calls));
	}//end testManyReadsCostOneQuery()

	/**
	 * A write empties the read settings, so the next read sees the database again.
	 *
	 * @return void
	 */
	public function testAWriteMakesTheNextReadQueryAgain(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['id' => 1, 'setting_key' => 'limit', 'setting_value' => '25']];
		$mapper = new AdminSettingMapper($recorder->connection());

		$this->assertSame(expected: 25, actual: $mapper->getValue(key: 'limit'));
		$mapper->setSetting(key: 'limit', value: 40);
		$recorder->rows = [['id' => 1, 'setting_key' => 'limit', 'setting_value' => '40']];

		$this->assertSame(expected: 40, actual: $mapper->getValue(key: 'limit'));
	}//end testAWriteMakesTheNextReadQueryAgain()
}//end class
