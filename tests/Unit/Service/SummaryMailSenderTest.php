<?php

/**
 * SummaryMailSenderTest
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-personal-settings-dialog/specs/personal-settings/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\SummaryMailSender;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\L10N\IFactory;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The summary mail: its subject follows the frequency, it lists only what there is, and a mail
 * the mailer refuses is logged and answered with false.
 *
 * @spec openspec/changes/archive/2026-11-25-personal-settings-dialog/specs/personal-settings/spec.md
 */
#[CoversClass(SummaryMailSender::class)]
class SummaryMailSenderTest extends TestCase {

	/**
	 * The words the template was given, in order, as "kind:text".
	 *
	 * @var array<int, string>
	 */
	private array $written = [];

	/**
	 * The sender over fakes, and the message it will send.
	 *
	 * @param IMailer         $mailer The mailer.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return SummaryMailSender
	 */
	private function sender(IMailer $mailer, LoggerInterface $logger): SummaryMailSender {
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createStub(type: IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$factory->method('getUserLanguage')->willReturn('nl');
		$urls = $this->createStub(type: IURLGenerator::class);
		$urls->method('linkToRoute')->willReturn('/launchpad');
		$urls->method('getAbsoluteURL')->willReturn('https://cloud.example/launchpad');

		return new SummaryMailSender(mailer: $mailer, l10n: $factory, urls: $urls, logger: $logger);
	}//end sender()

	/**
	 * A mailer whose template records what it is given.
	 *
	 * @param IMessage     $message The message the mailer hands out.
	 * @param IMailer|null $double  The mailer double to configure; a stub when null.
	 *
	 * @return IMailer
	 */
	private function mailer(IMessage $message, ?IMailer $double=null): IMailer {
		$template = $this->createStub(type: IEMailTemplate::class);
		$template->method('setSubject')->willReturnCallback(function (string $subject): void {
			$this->written[] = 'subject:' . $subject;
		});
		$template->method('addBodyText')->willReturnCallback(function (string $text): void {
			$this->written[] = 'text:' . $text;
		});
		$template->method('addBodyListItem')->willReturnCallback(function (string $item): void {
			$this->written[] = 'item:' . $item;
		});
		$template->method('addBodyButton')->willReturnCallback(function (string $label, string $url): void {
			$this->written[] = 'button:' . $label . '=' . $url;
		});
		$mailer = ($double ?? $this->createStub(type: IMailer::class));
		$mailer->method('createMessage')->willReturn($message);
		$mailer->method('createEMailTemplate')->willReturn($template);

		return $mailer;
	}//end mailer()

	/**
	 * A person with an address.
	 *
	 * @return IUser
	 */
	private function user(): IUser {
		$user = $this->createStub(type: IUser::class);
		$user->method('getEMailAddress')->willReturn('anna@example.org');
		$user->method('getDisplayName')->willReturn('Anna');
		$user->method('getUID')->willReturn('anna');

		return $user;
	}//end user()

	/**
	 * A weekly summary is sent to the person, lists the announcements and the changes, and links back.
	 *
	 * @return void
	 */
	public function testWeeklySummaryListsWhatThereIsAndLinksBack(): void {
		$message = $this->createMock(type: IMessage::class);
		$message->expects($this->once())->method('setTo')->with(['anna@example.org' => 'Anna']);
		$mailer = $this->mailer(message: $message, double: $this->createMock(type: IMailer::class));
		$mailer->expects($this->once())->method('send')->with($message);

		$sent = $this->sender(mailer: $mailer, logger: $this->createStub(type: LoggerInterface::class))->send(
			user: $this->user(),
			summary: ['frequency' => 'weekly', 'announcements' => ['Launch day'], 'changes' => ['Sales board', 'HR board']]
		);

		$this->assertTrue(condition: $sent);
		$this->assertSame(
			expected: [
				'subject:Your weekly Launchpad summary',
				'text:New announcements',
				'item:Launch day',
				'text:What changed on your dashboards',
				'item:Sales board',
				'item:HR board',
				'button:Open Launchpad=https://cloud.example/launchpad',
			],
			actual: $this->written
		);
	}//end testWeeklySummaryListsWhatThereIsAndLinksBack()

	/**
	 * A daily summary with nothing to say says so and lists no headings.
	 *
	 * @return void
	 */
	public function testDailyEmptySummarySaysNothingNew(): void {
		$mailer = $this->mailer(message: $this->createStub(type: IMessage::class));

		$sent = $this->sender(mailer: $mailer, logger: $this->createStub(type: LoggerInterface::class))->send(
			user: $this->user(),
			summary: ['frequency' => 'daily', 'announcements' => [], 'changes' => []]
		);

		$this->assertTrue(condition: $sent);
		$this->assertSame(expected: 'subject:Your daily Launchpad summary', actual: $this->written[0]);
		$this->assertContains(needle: 'text:Nothing new was published and nothing changed on your dashboards.', haystack: $this->written);
		$this->assertNotContains(needle: 'text:New announcements', haystack: $this->written);
		$this->assertNotContains(needle: 'text:What changed on your dashboards', haystack: $this->written);
	}//end testDailyEmptySummarySaysNothingNew()

	/**
	 * A mail the mailer refuses is logged for the person and answered with false.
	 *
	 * @return void
	 */
	public function testRefusedMailIsLoggedAndAnsweredWithFalse(): void {
		$mailer = $this->mailer(message: $this->createStub(type: IMessage::class));
		$mailer->method('send')->willThrowException(new RuntimeException(message: 'smtp down'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'summary mail to {user} failed'),
			['user' => 'anna', 'message' => 'smtp down']
		);

		$sent = $this->sender(mailer: $mailer, logger: $logger)->send(
			user: $this->user(),
			summary: ['frequency' => 'daily', 'announcements' => [], 'changes' => ['x']]
		);

		$this->assertFalse(condition: $sent);
	}//end testRefusedMailIsLoggedAndAnsweredWithFalse()
}//end class
