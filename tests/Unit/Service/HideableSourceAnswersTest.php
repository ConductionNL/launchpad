<?php

/**
 * HideableSourceAnswers Test
 *
 * The page answers "not here" for a hideable source whose register does not
 * exist, and says nothing about any other source.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\HideableSourceAnswers;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Unit tests for HideableSourceAnswers.
 *
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
 */
class HideableSourceAnswersTest extends TestCase {
	/**
	 * A register mapper that knows the given registers and records each find().
	 *
	 * @param list<string> $known  The registers that exist.
	 * @param string|null  $broken A register whose lookup fails another way.
	 *
	 * @return object The mapper.
	 */
	private static function mapper(array $known, ?string $broken=null): object {
		return new class($known, $broken) {
			/** @var list<array{string, bool, bool}> */
			public array $asked = [];

			/**
			 * @param list<string> $known  The registers that exist.
			 * @param string|null  $broken A register whose lookup fails another way.
			 */
			public function __construct(private array $known, private ?string $broken) {
			}

			/**
			 * @param string|int $id            The register.
			 * @param bool       $_rbac         The rights filter.
			 * @param bool       $_multitenancy The organisation filter.
			 *
			 * @return object The register.
			 */
			public function find(string|int $id, bool $_rbac=true, bool $_multitenancy=true): object {
				$this->asked[] = [(string) $id, $_rbac, $_multitenancy];
				if ($id === $this->broken) {
					throw new RuntimeException('database gone');
				}

				if (in_array($id, $this->known, true) === false) {
					throw new DoesNotExistException('Register not found: ' . $id);
				}

				return new \stdClass();
			}
		};
	}//end mapper()

	/**
	 * The answers under test, with the given mapper behind the container.
	 *
	 * @param object|null $mapper The mapper, or null when the container cannot give one.
	 *
	 * @return HideableSourceAnswers The service.
	 */
	private function answers(?object $mapper): HideableSourceAnswers {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($mapper === null) {
			$container->method('get')->willThrowException(new RuntimeException('no OpenRegister'));
		} else {
			$container->method('get')->with('OCA\\OpenRegister\\Db\\RegisterMapper')->willReturn($mapper);
		}

		return new HideableSourceAnswers(container: $container);
	}//end answers()

	/**
	 * A hideable list placement.
	 *
	 * @param string $register The register.
	 * @param string $schema   The schema.
	 * @param bool   $hides    Whether it sets hideWhenUnavailable.
	 *
	 * @return array The placement.
	 */
	private static function list(string $register, string $schema, bool $hides=true): array {
		return ['widgetId' => 'object-list', 'content' => ['register' => $register, 'schema' => $schema, 'hideWhenUnavailable' => $hides]];
	}//end list()

	/**
	 * A source whose register does not exist is answered false; one that
	 * exists is not answered; each register is looked up once, unfiltered.
	 *
	 * @return void
	 */
	public function testAnAbsentRegisterIsAnsweredAndAPresentOneIsLeftToTheBrowser(): void {
		$mapper = self::mapper(known: ['dossiq']);

		$answers = $this->answers(mapper: $mapper)->absent(placements: [
			self::list(register: 'dossiq', schema: 'case'),
			self::list(register: 'decidiq', schema: 'decision'),
			self::list(register: 'decidiq', schema: 'vote'),
			['widgetId' => 'stat', 'content' => ['source' => ['register' => 'decidiq', 'schema' => 'decision'], 'hideWhenUnavailable' => true]],
		]);

		self::assertSame(expected: ['decidiq/decision' => false, 'decidiq/vote' => false], actual: $answers);
		self::assertSame(expected: [['dossiq', false, false], ['decidiq', false, false]], actual: $mapper->asked);
	}//end testAnAbsentRegisterIsAnsweredAndAPresentOneIsLeftToTheBrowser()

	/**
	 * A chart, a meter and an object table of board conduction/LpCommercial
	 * hide like a list: a chart by its `dataSource`, a meter that sums
	 * segments by its first segment, a table by its `source`.
	 *
	 * @return void
	 */
	public function testAChartMeterAndTableOfAnAbsentAppAreAnswered(): void {
		$mapper = self::mapper(known: ['pipelinq']);

		$answers = $this->answers(mapper: $mapper)->absent(placements: [
			['widgetId' => 'chart', 'content' => ['dataSource' => ['register' => 'shillinq', 'schema' => 'ARInvoice'], 'hideWhenUnavailable' => true]],
			['widgetId' => 'gauge', 'content' => ['segments' => [['source' => ['register' => 'shillinq', 'schema' => 'Payment']], ['source' => ['register' => 'pipelinq', 'schema' => 'lead']]], 'hideWhenUnavailable' => true]],
			['widgetId' => 'object-table', 'content' => ['source' => ['register' => 'pipelinq', 'schema' => 'lead'], 'hideWhenUnavailable' => true]],
		]);

		self::assertSame(expected: ['shillinq/ARInvoice' => false, 'shillinq/Payment' => false], actual: $answers);
		self::assertSame(expected: [['shillinq', false, false], ['pipelinq', false, false]], actual: $mapper->asked);
	}//end testAChartMeterAndTableOfAnAbsentAppAreAnswered()

	/**
	 * Placements that do not hide, other widget types and incomplete sources
	 * ask nothing.
	 *
	 * @return void
	 */
	public function testOnlyHideablePlacementsAreLookedUp(): void {
		$mapper = self::mapper(known: []);

		$answers = $this->answers(mapper: $mapper)->absent(placements: [
			self::list(register: 'gone', schema: 'x', hides: false),
			['widgetId' => 'news', 'content' => ['register' => 'gone', 'schema' => 'x', 'hideWhenUnavailable' => true]],
			['widgetId' => 'object-list', 'content' => ['register' => 'gone', 'hideWhenUnavailable' => true]],
			['widgetId' => 'object-list', 'content' => []],
			'not a placement',
		]);

		self::assertSame(expected: [], actual: $answers);
		self::assertSame(expected: [], actual: $mapper->asked);
	}//end testOnlyHideablePlacementsAreLookedUp()

	/**
	 * A lookup that fails another way says nothing: the browser asks.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsNotAnAnswer(): void {
		$answers = $this->answers(mapper: self::mapper(known: [], broken: 'pipelinq'))->absent(placements: [
			self::list(register: 'pipelinq', schema: 'ticket'),
			self::list(register: 'decidiq', schema: 'decision'),
		]);

		self::assertSame(expected: ['decidiq/decision' => false], actual: $answers);
	}//end testAFailedLookupIsNotAnAnswer()

	/**
	 * Without OpenRegister (or without a container) nothing is answered.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsAnswered(): void {
		self::assertSame(expected: [], actual: $this->answers(mapper: null)->absent(placements: [self::list(register: 'gone', schema: 'x')]));
		self::assertSame(expected: [], actual: (new HideableSourceAnswers())->absent(placements: [self::list(register: 'gone', schema: 'x')]));
	}//end testWithoutOpenRegisterNothingIsAnswered()

	/**
	 * A container entry that is no register mapper answers nothing.
	 *
	 * @return void
	 */
	public function testAMapperWithoutFindAnswersNothing(): void {
		self::assertSame(expected: [], actual: $this->answers(mapper: new \stdClass())->absent(placements: [self::list(register: 'gone', schema: 'x')]));
	}//end testAMapperWithoutFindAnswersNothing()
}//end class
