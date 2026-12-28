<?php

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoDatasetChoices;
use OCA\LaunchPad\Service\DemoSeedFolder;
use OCA\LaunchPad\Service\DemoSeedService;
use OCA\LaunchPad\Service\ShippedTemplateService;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * example-set-wizard-step: the demo seeds and shipped templates as choices of
 * the setup wizard's dataset step.
 */
class DemoDatasetChoicesTest extends TestCase {
	private $seeds;
	private $templates;
	private $random;
	private $locks;

	protected function setUp(): void {
		$this->seeds = $this->createMock(DemoSeedService::class);
		$this->templates = $this->createMock(ShippedTemplateService::class);
		$this->random = $this->createMock(ISecureRandom::class);
		$this->random->method('generate')->willReturn('RANDOMRANDOMRANDOM12');
		$this->locks = $this->createMock(ILockingProvider::class);
		$this->templates->method('listTemplates')->willReturn([
			['id' => 'conduction', 'name' => 'Conduction'],
		]);
	}

	private function choices(): DemoDatasetChoices {
		return new DemoDatasetChoices($this->seeds, $this->templates, $this->random, $this->locks);
	}

	public function testEveryShippedSeedAndTemplateIsAChoice(): void {
		// Listing the cards loads nothing.
		$this->seeds->expects($this->never())->method('load');
		$this->templates->expects($this->never())->method('install');

		$ids = array_column($this->choices()->listChoices(), 'id');

		foreach (DemoSeedFolder::seedIds() as $seedId) {
			$this->assertContains('seed:' . $seedId, $ids);
		}

		$this->assertContains('template:conduction', $ids);
		// Nothing here is the shipped mock dataset or "none": those stay DemoDataService's.
		$this->assertNotContains('demo', $ids);
		$this->assertNotContains('none', $ids);
	}

	public function testAnUnreadableSeedIsNotOffered(): void {
		$this->seeds->method('definition')->willThrowException(new \InvalidArgumentException('broken'));

		$ids = array_column($this->choices()->listChoices(), 'id');

		$this->assertSame(['template:conduction'], $ids);
	}

	public function testASeedLoadsWithAGeneratedPasswordShownForTheAccountsItCreated(): void {
		$this->seeds->expects($this->once())->method('load')
			->with('kvk-boards', 'RANDOMRANDOMRANDOM12-Aa1')
			->willReturn(['createdUsers' => ['annie', 'bert'], 'createdGroups' => []]);
		$this->locks->expects($this->once())->method('acquireLock');
		$this->locks->expects($this->once())->method('releaseLock');

		$result = $this->choices()->install('seed:kvk-boards');

		$this->assertSame(
			['annie' => 'RANDOMRANDOMRANDOM12-Aa1', 'bert' => 'RANDOMRANDOMRANDOM12-Aa1'],
			$result['passwords']
		);
		// The wizard shows only `message`, so the password must be in it.
		$this->assertStringContainsString('RANDOMRANDOMRANDOM12-Aa1', $result['message']);
		$this->assertStringContainsString('annie', $result['message']);
	}

	public function testASeedThatCreatesNoAccountsShowsNoPassword(): void {
		$this->seeds->method('load')->willReturn(['createdUsers' => [], 'createdGroups' => []]);

		$result = $this->choices()->install('seed:kvk-boards');

		$this->assertSame([], $result['passwords']);
		$this->assertStringNotContainsString('RANDOM', $result['message']);
	}

	public function testATemplateInstallsAsAnAdminTemplate(): void {
		$this->templates->expects($this->once())->method('install')
			->with('conduction', ['userId' => 'setup-wizard'])
			->willReturn(['alreadyInstalled' => false]);
		$this->seeds->expects($this->never())->method('load');

		$result = $this->choices()->install('template:conduction');

		$this->assertSame([], $result['passwords']);
	}

	public function testATemplateThatWasAlreadyInstalledSaysSo(): void {
		$this->templates->method('install')->willReturn(['alreadyInstalled' => true]);

		$result = $this->choices()->install('template:conduction');

		$this->assertSame('The start page template was already installed.', $result['message']);
		$this->assertSame(0, $result['objects']);
	}

	public function testATemplateInstalledNowSaysSo(): void {
		$this->templates->method('install')->willReturn(['alreadyInstalled' => false]);

		$this->assertSame('The start page template is installed.', $this->choices()->install('template:conduction')['message']);
	}

	public function testATemplateListThatCannotBeReadOffersOnlyTheSeeds(): void {
		$templates = $this->createMock(ShippedTemplateService::class);
		$templates->method('listTemplates')->willThrowException(new \RuntimeException('templates unreadable'));
		$choices = new DemoDatasetChoices($this->seeds, $templates, $this->random, $this->locks);

		$ids = array_column($choices->listChoices(), 'id');

		foreach ($ids as $id) {
			$this->assertStringStartsWith('seed:', $id);
		}
	}

	public function testAnUnknownChoiceIsRefusedAndNothingLoads(): void {
		$this->seeds->expects($this->never())->method('load');
		$this->templates->expects($this->never())->method('install');

		$this->expectException(RuntimeException::class);
		$this->choices()->install('seed:does-not-exist');
	}

	public function testAConcurrentLoadIsRefused(): void {
		$this->locks->method('acquireLock')->willThrowException(new LockedException('launchpad/setup-demo-dataset'));
		$this->seeds->expects($this->never())->method('load');

		$this->expectException(RuntimeException::class);
		$this->choices()->install('seed:kvk-boards');
	}

	public function testAFailedLoadStillReleasesTheLock(): void {
		$this->seeds->method('load')->willThrowException(new RuntimeException('user backend refused'));
		$this->locks->expects($this->once())->method('releaseLock');

		$this->expectException(RuntimeException::class);
		$this->choices()->install('seed:kvk-boards');
	}
}
