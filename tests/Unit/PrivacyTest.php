<?php

declare(strict_types=1);

namespace IndianOpinion\AltTextFill\Tests\Unit;

use IndianOpinion\AltTextFill\Model\Suggestion;
use IndianOpinion\AltTextFill\Plugin;
use IndianOpinion\AltTextFill\Tests\TestCase;

/**
 * The personal data exporter and eraser, called the way core's privacy
 * tools call them: through the registered callbacks, by email and page.
 */
final class PrivacyTest extends TestCase
{
    private function seed(int $userId, string $alt): void
    {
        $this->repo->insertEntry([
            'attachment_id' => 13, 'previous_exists' => false, 'previous_value' => null, 'new_exists' => true,
            'new_value' => $alt, 'marker_before' => false, 'marker_after' => true, 'action' => 'approve',
            'user_id' => $userId, 'created' => $this->clock->now, 'run_id' => 'run-' . $userId, 'suggestion_id' => 0,
        ]);
        $this->repo->saveRun([
            'id' => 'run-' . $userId, 'started' => $this->clock->now, 'finished' => $this->clock->now, 'mode' => 'real',
            'run_trigger' => 'screen', 'counts' => [], 'skipped' => [], 'stop_reason' => 'done', 'user_id' => $userId,
        ]);
        $this->repo->insertSuggestion([
            'attachment_id' => 13, 'run_id' => 'run-' . $userId, 'kind' => 'text', 'suggested_text' => 'x',
            'original_text' => '{}', 'final_text' => '', 'previous_alt' => '', 'flags' => '[]', 'confidence' => 0.9,
            'status' => Suggestion::REJECTED, 'reject_reason' => 'wrong', 'reject_note' => 'note by ' . $userId,
            'context_post_id' => 0, 'file_hash' => '', 'adapter' => 'fake', 'model' => 'm', 'created' => $this->clock->now,
            'decided' => $this->clock->now, 'decided_by' => $userId,
        ]);
    }

    /** @return array<string, mixed> */
    private function registered(string $filter): array
    {
        Plugin::boot(dirname(__DIR__, 2) . '/alt-text-fill.php');
        $all = apply_filters($filter, []);
        self::assertIsArray($all);
        self::assertArrayHasKey('alt-text-fill', $all);

        return $all['alt-text-fill'];
    }

    public function testExporterReturnsTheUsersEntriesRunsAndDecisions(): void
    {
        \WP::$users = ['victim@example.test' => 2, 'other@example.test' => 3];
        $this->seed(2, 'victim alt text');
        $this->seed(3, 'other alt text');
        $exporter = $this->registered('wp_privacy_personal_data_exporters');

        $out = ($exporter['callback'])('victim@example.test', 1);

        self::assertTrue($out['done']);
        $groups = array_count_values(array_column($out['data'], 'group_id'));
        self::assertSame(['alt-text-fill-entries' => 1, 'alt-text-fill-runs' => 1, 'alt-text-fill-decisions' => 1], $groups);
        $flat = (string) json_encode($out['data']);
        self::assertStringContainsString('victim alt text', $flat);
        self::assertStringContainsString('note by 2', $flat);
        self::assertStringNotContainsString('other alt text', $flat);
        self::assertSame(['data' => [], 'done' => true], ($exporter['callback'])('nobody@example.test', 1));
    }

    public function testEraserUnlinksTheUserAndKeepsAltTextAndOtherUsers(): void
    {
        \WP::$users = ['victim@example.test' => 2, 'other@example.test' => 3];
        $this->seed(2, 'victim alt text');
        $this->seed(3, 'other alt text');
        $eraser = $this->registered('wp_privacy_personal_data_erasers');

        $out = ($eraser['callback'])('victim@example.test', 1);

        self::assertTrue($out['items_removed']);
        self::assertFalse($out['items_retained']);
        self::assertTrue($out['done']);
        self::assertCount(1, $out['messages']);
        self::assertSame([], $this->repo->findEntries(['user_id' => 2]));
        self::assertSame([], $this->repo->runsByUser(2));
        self::assertSame([], $this->repo->findSuggestions(['decided_by' => 2]));
        self::assertSame('victim alt text', $this->repo->getEntry(1)?->newValue);
        self::assertSame(0, $this->repo->getEntry(1)?->userId);
        self::assertSame('', $this->repo->getSuggestion(1)?->rejectNote);
        self::assertCount(1, $this->repo->findEntries(['user_id' => 3]));
        self::assertSame('note by 3', $this->repo->getSuggestion(2)?->rejectNote);

        // A second pass finds nothing left to remove; the export is empty.
        $again = ($eraser['callback'])('victim@example.test', 1);
        self::assertFalse($again['items_removed']);
        $export = $this->registered('wp_privacy_personal_data_exporters');
        self::assertSame([], ($export['callback'])('victim@example.test', 1)['data']);
    }

    public function testExportPagesThroughLongHistories(): void
    {
        \WP::$users = ['busy@example.test' => 4];
        for ($i = 0; $i < 150; $i++) {
            $this->repo->insertEntry([
                'attachment_id' => 20 + $i, 'previous_exists' => false, 'previous_value' => null, 'new_exists' => true,
                'new_value' => 'alt ' . $i, 'marker_before' => false, 'marker_after' => true, 'action' => 'approve',
                'user_id' => 4, 'created' => $this->clock->now + $i, 'run_id' => '', 'suggestion_id' => 0,
            ]);
        }
        $exporter = $this->registered('wp_privacy_personal_data_exporters');

        $first = ($exporter['callback'])('busy@example.test', 1);
        $second = ($exporter['callback'])('busy@example.test', 2);

        self::assertCount(100, $first['data']);
        self::assertFalse($first['done']);
        self::assertCount(50, $second['data']);
        self::assertTrue($second['done']);
    }
}
