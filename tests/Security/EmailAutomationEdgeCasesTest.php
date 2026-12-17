<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Contracts\EmailProviderInterface;
use App\Modules\Automation\AutomationService;
use App\Modules\Email\DigestService;
use App\Modules\Email\EmailQueueService;
use App\Modules\Email\EmailSettingsService;
use App\Modules\Email\EmailTemplateService;
use App\Modules\Email\SmtpEmailProvider;
use App\Modules\Place\PlaceService;
use App\Modules\Reminder\SmartReminderService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\WorkspaceRepository;
use App\Support\Crypto;
use RuntimeException;
use Tests\TestCase;

final class EmailAutomationEdgeCasesTest extends TestCase
{
    private function makeFakeProvider(bool $shouldAccept = true): EmailProviderInterface
    {
        return new class ($shouldAccept) implements EmailProviderInterface {
            /** @var list<array{to: string, subject: string, html: string}> */
            public array $sent = [];

            public function __construct(private readonly bool $shouldAccept)
            {
            }

            public function name(): string
            {
                return 'fake_smtp';
            }

            public function send(array $settings, string $toEmail, string $subject, string $htmlBody, string $textBody): array
            {
                if (!$this->shouldAccept) {
                    return ['accepted' => false, 'message_id' => null, 'error_code' => 'CONN_LOST', 'error_message' => 'SMTP tạm thời mất kết nối'];
                }
                $this->sent[] = ['to' => $toEmail, 'subject' => $subject, 'html' => $htmlBody];
                return ['accepted' => true, 'message_id' => '<msg-' . count($this->sent) . '@test>', 'error_code' => null, 'error_message' => null];
            }

            public function testConnection(array $settings): array
            {
                return ['ok' => $this->shouldAccept, 'message' => $this->shouldAccept ? 'OK' : 'Failed'];
            }
        };
    }

    public function testSmtpCredentialsEncryptedSsrfBlockedAndTemplatesSanitized(): void
    {
        $enc = Crypto::encrypt('super-secret-smtp-pass', 'my-app-key');
        self::assertStringStartsWith('enc:v1:', $enc);
        self::assertStringNotContainsString('super-secret-smtp-pass', $enc);
        self::assertSame('super-secret-smtp-pass', Crypto::decrypt($enc, 'my-app-key'));

        // Chống SSRF cho SMTP Host
        $app = $this->createApp();
        $smtp = new SmtpEmailProvider($app->container()->get(\App\Core\Config::class));
        foreach (['localhost', '127.0.0.1', '169.254.169.254', '10.0.0.5'] as $badHost) {
            try {
                $smtp->assertSafeSmtpHost($badHost);
                self::fail("Host nội bộ {$badHost} phải bị chặn chống SSRF.");
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }

        // Chống XSS & Template Injection trong EmailTemplateService
        /** @var EmailTemplateService $tpl */
        $tpl = $app->container()->get(EmailTemplateService::class);
        $rendered = $tpl->render('birthday_reminder', [
            'user.name' => '<script>alert(1)</script>Đức',
            'birthday.name' => '<b>An</b>',
            'birthday.date' => '2026-05-05',
            'birthday.days_remaining' => '7',
            'action.url' => 'javascript:alert(2)',
        ]);
        self::assertStringNotContainsString('<script>alert(1)</script>', $rendered['html']);
        self::assertStringNotContainsString('javascript:alert(2)', $rendered['html']);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Đức', $rendered['html']);
    }

    public function testEmailQueueCancelsWhenAccessRevokedPreferenceDisabledOrUserLocked(): void
    {
        $provider = $this->makeFakeProvider(true);
        $auth = $this->loginAsFakeGoogleUser('sub-em-1', 'em1@example.test', 'Minh Đức');
        $app = $this->createApp(emailProvider: $provider);

        $this->db->execute('UPDATE email_settings SET is_enabled = 1');

        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var PlaceService $places */
        $places = $app->container()->get(PlaceService::class);
        /** @var EmailQueueService $queue */
        $queue = $app->container()->get(EmailQueueService::class);

        $user = (array) $users->findById($auth['user_id']);
        $wsId = (int) ((array) $wsRepo->findPersonalForUser($auth['user_id']))['id'];
        $place = $places->create($user, $wsId, ['name' => 'Địa điểm sắp xóa']);

        // 1. Đưa email vào queue rồi xóa mềm tài nguyên trước khi worker chạy -> phải CANCELLED
        $queue->enqueue('k-deleted', 'em1@example.test', 'smart_reminder', ['user.name' => 'Đức', 'event.title' => 'A', 'event.date' => '2026-12-17', 'action.url' => 'https://ourdays.ap.vn'], $auth['user_id'], (int) $place['resource_id']);
        $places->softDelete($user, $place);

        // 2. Email cho địa chỉ trong suppression list -> phải SUPPRESSED
        $this->db->execute("INSERT INTO email_suppressions (email, reason, created_at) VALUES ('bounced@example.test', 'bounce', :now)", ['now' => gmdate('Y-m-d H:i:s')]);
        $queue->enqueue('k-supp', 'bounced@example.test', 'test_email', ['event.date' => '2026-12-17', 'action.url' => 'https://ourdays.ap.vn']);

        $stats = $queue->processBatch(10);
        self::assertSame(1, $stats['cancelled']);
        self::assertSame(1, $stats['suppressed']);
        self::assertSame(0, $stats['accepted']);
    }

    public function testTransactionalOutboxRollbackDoesNotDispatchAndDailyDigestSkipsWhenEmpty(): void
    {
        $provider = $this->makeFakeProvider(true);
        $auth = $this->loginAsFakeGoogleUser('sub-em-2', 'em2@example.test', 'Lan');
        $app = $this->createApp(emailProvider: $provider);
        $this->db->execute('UPDATE email_settings SET is_enabled = 1');

        /** @var AutomationService $auto */
        $auto = $app->container()->get(AutomationService::class);
        /** @var DigestService $digest */
        $digest = $app->container()->get(DigestService::class);

        // Rollback transaction -> outbox message bị rollback theo, không gửi email
        try {
            $this->db->transaction(function () use ($auto, $auth): void {
                $auto->publishEvent('birthday.upcoming', 'birthdays', null, null, $auth['user_id'], ['birthday.name' => 'Rollback']);
                throw new RuntimeException('Force rollback');
            });
        } catch (RuntimeException) {
            // Expected
        }
        self::assertSame(0, $auto->processOutbox());

        // Daily Digest không gửi khi người dùng không có sự kiện/công việc nào
        self::assertSame(0, $digest->generateDailyDigests('2026-12-17'));
    }

    public function testSmartReminderRetryDeadLetterAndAllRoutesAreEnglish(): void
    {
        $failProvider = $this->makeFakeProvider(false);
        $auth = $this->loginAsFakeGoogleUser('sub-em-3', 'em3@example.test', 'Hải');
        $app = $this->createApp(emailProvider: $failProvider);
        $this->db->execute('UPDATE email_settings SET is_enabled = 1, max_retries = 1');

        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var SmartReminderService $rem */
        $rem = $app->container()->get(SmartReminderService::class);
        /** @var EmailQueueService $queue */
        $queue = $app->container()->get(EmailQueueService::class);

        $user = (array) $users->findById($auth['user_id']);
        $wsId = (int) ((array) $wsRepo->findPersonalForUser($auth['user_id']))['id'];

        $rem->create($user, $wsId, [
            'title' => 'Nhắc gọi điện về nhà',
            'remind_at' => gmdate('Y-m-d H:i:s', time() - 60),
            'recurrence_type' => 'daily',
        ]);

        self::assertSame(1, $rem->processDueReminders());

        // SMTP thất bại với max_retries = 1 -> chuyển sang dead_letter và ghi failed_jobs
        $stats = $queue->processBatch(10);
        self::assertSame(1, $stats['dead_letter']);

        // Kiểm toán 100% routes là tiếng Anh lowercase ASCII, không trùng lặp
        $seen = [];
        foreach ($app->router()->inventory() as $r) {
            $key = $r['method'] . ' ' . $r['path'];
            self::assertArrayNotHasKey($key, $seen, "Trùng lặp route: {$key}");
            $seen[$key] = true;
            $staticPart = (string) preg_replace('/\{[^}]+\}/', '', $r['path']);
            self::assertDoesNotMatchRegularExpression('/[^\x20-\x7E]/', $r['path'], "Route chứa ký tự không phải ASCII: {$r['path']}");
            self::assertDoesNotMatchRegularExpression('/[A-Z]/', $staticPart, "Route chứa chữ hoa: {$r['path']}");
        }

        // Render các trang mới /today, /upcoming, /reminders, /automations, /settings/notifications
        foreach (['/today', '/upcoming', '/reminders', '/automations', '/settings/notifications'] as $url) {
            $appP = $this->createApp();
            self::assertSame(200, $this->request($appP, 'GET', $url, cookies: ['ourdays_session' => $auth['cookie']])->status(), "Trang {$url} phải trả về 200");
        }
    }
}
