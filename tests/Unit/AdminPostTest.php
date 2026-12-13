<?php

declare(strict_types=1);

namespace IndianOpinion\AltTextFill\Tests\Unit;

use IndianOpinion\AltTextFill\Admin\Screens;
use IndianOpinion\AltTextFill\Model\Suggestion;
use IndianOpinion\AltTextFill\Tests\TestCase;

/**
 * The admin forms as WordPress runs them: wp-admin/admin-post.php fires
 * do_action("admin_post_{$action}") with no arguments, and core pads that
 * empty list with ''. These tests go through Screens::register() and
 * do_action(), never through the handlers directly, so a callback signature
 * that cannot take the real call shape fails here.
 */
final class AdminPostTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedPost = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedPost = $_POST;
        Screens::register();
    }

    protected function tearDown(): void
    {
        $_POST = $this->savedPost;
        parent::tearDown();
    }

    /**
     * Fires the hook exactly as admin-post.php does and returns where the
     * handler redirected to.
     *
     * @param array<string, mixed> $post
     */
    private function submit(string $action, array $post): string
    {
        $_POST = array_merge(['action' => $action], $post);
        try {
            do_action('admin_post_' . $action);
        } catch (\WP_Stub_Redirect $redirect) {
            return $redirect->url;
        }
        self::fail('The handler for ' . $action . ' finished without redirecting.');
    }

    /** @return list<string> */
    private function flash(): array
    {
        $messages = get_transient('alt_text_fill_flash_' . get_current_user_id());

        return is_array($messages) ? array_values(array_map('strval', $messages)) : [];
    }

    public function testEveryAdminPostHandlerAcceptsTheNoArgumentDispatch(): void
    {
        $hooks = array_values(array_filter(array_keys(\WP::$hooks), static fn (string $h): bool => str_starts_with($h, 'admin_post_')));
        self::assertSame(['admin_post_alt_text_fill_review', 'admin_post_alt_text_fill_settings', 'admin_post_alt_text_fill_undo'], $hooks);

        foreach ($hooks as $hook) {
            // A forged nonce stops each handler at its first check, which is
            // only reached once the call itself has been accepted.
            $_POST = ['_wpnonce' => 'forged'];
            try {
                do_action($hook);
                self::fail($hook . ' accepted a forged nonce.');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('The form expired', $e->getMessage(), $hook);
            }
        }
    }

    public function testSettingsFormSavesThroughTheHook(): void
    {
        $url = $this->submit('alt_text_fill_settings', [
            '_wpnonce' => wp_create_nonce(Screens::NONCE_SETTINGS),
            'op' => 'save',
            'settings' => ['adapter' => 'fake', 'per_run_cap' => '7'],
        ]);

        self::assertSame('https://example.org/wp-admin/options-general.php?page=alt-text-fill', $url);
        self::assertSame(['Settings saved.'], $this->flash());
        self::assertSame(7, $this->c->settings->get('per_run_cap'));
    }

    public function testSettingsPauseWorksThroughTheHook(): void
    {
        $this->submit('alt_text_fill_settings', ['_wpnonce' => wp_create_nonce(Screens::NONCE_SETTINGS), 'op' => 'pause']);

        self::assertSame('manual', $this->c->switches->reason());
        self::assertSame(['Paused. No calls will be made.'], $this->flash());
    }

    public function testReviewApproveWritesThroughTheHook(): void
    {
        $this->attachment(10, ['width' => 800, 'height' => 600]);
        $id = $this->repo->insertSuggestion([
            'attachment_id' => 10, 'run_id' => 'r1', 'kind' => 'text', 'suggested_text' => 'A red bus on a bridge',
            'original_text' => '{}', 'final_text' => '', 'previous_alt' => '', 'flags' => '[]', 'confidence' => 0.9,
            'status' => Suggestion::PENDING, 'reject_reason' => '', 'reject_note' => '', 'context_post_id' => 0,
            'file_hash' => '', 'adapter' => 'fake', 'model' => 'fake-model', 'created' => $this->clock->now,
            'decided' => 0, 'decided_by' => 0,
        ]);

        $url = $this->submit('alt_text_fill_review', ['_wpnonce' => wp_create_nonce(Screens::NONCE_REVIEW), 'op' => 'approve', 'id' => (string) $id]);

        self::assertSame('https://example.org/wp-admin/upload.php?page=alt-text-fill-review', $url);
        self::assertSame('A red bus on a bridge', $this->alt(10));
        self::assertSame(['Approved and written.'], $this->flash());
    }

    public function testUndoFormRunsThroughTheHook(): void
    {
        $url = $this->submit('alt_text_fill_undo', ['_wpnonce' => wp_create_nonce(Screens::NONCE_UNDO), 'entry' => '999']);

        self::assertSame('https://example.org/wp-admin/options-general.php?page=alt-text-fill&tab=history', $url);
        $flash = $this->flash();
        self::assertNotSame([], $flash);
        self::assertStringNotContainsString('expired', implode(' ', $flash));
    }

    public function testAnArrayForASingleValueFieldKeepsTheStoredValueAndSaysSo(): void
    {
        $this->settings(['currency' => 'GBP']);
        $nonce = wp_create_nonce(Screens::NONCE_SETTINGS);
        $warnings = [];
        set_error_handler(static function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = $msg;

            return true;
        });
        try {
            $this->submit('alt_text_fill_settings', [
                '_wpnonce' => $nonce,
                'settings' => ['adapter' => 'fake', 'currency' => ['h15k' => 'H15ARR'], 'per_run_cap' => '7', 'exclude_mimes' => ['image/gif', ['x']]],
            ]);
        } finally {
            restore_error_handler();
        }

        $stored = get_option(\IndianOpinion\AltTextFill\Settings::OPTION);
        self::assertSame([], $warnings);
        self::assertSame('GBP', $stored['currency']);
        self::assertSame(7, $stored['per_run_cap']);
        self::assertSame(['image/gif'], $stored['exclude_mimes']);
        $flash = $this->flash();
        self::assertContains('Settings saved.', $flash);
        self::assertContains('Not saved: currency takes a single value, so the previous value was kept.', $flash);
    }

    public function testAnArrayForAnAdapterFieldKeepsTheStoredValue(): void
    {
        $this->settings(['adapter' => 'openai-compatible', 'adapter_settings' => ['openai-compatible' => ['base_url' => 'https://api.example.com/v1', 'model' => 'm1', 'api_key' => 'k-0001']]]);
        $this->submit('alt_text_fill_settings', [
            '_wpnonce' => wp_create_nonce(Screens::NONCE_SETTINGS),
            'settings' => ['adapter' => 'openai-compatible', 'adapter_settings' => ['openai-compatible' => ['base_url' => 'https://api.example.com/v1', 'model' => ['x' => 'y']]]],
        ]);

        $stored = get_option(\IndianOpinion\AltTextFill\Settings::OPTION);
        self::assertSame('m1', $stored['adapter_settings']['openai-compatible']['model']);
        self::assertSame('k-0001', $stored['adapter_settings']['openai-compatible']['api_key']);
        self::assertContains('Not saved: adapter_settings[openai-compatible][model] takes a single value, so the previous value was kept.', $this->flash());
    }
}
