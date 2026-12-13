<?php

declare(strict_types=1);

namespace IndianOpinion\AltTextFill;

use IndianOpinion\AltTextFill\Model\Entry;
use IndianOpinion\AltTextFill\Model\RunReport;
use IndianOpinion\AltTextFill\Model\Suggestion;

/**
 * Personal data exporter and eraser (Tools, Export / Erase Personal Data).
 *
 * The plugin links three kinds of row to a user: history entries (who
 * approved, edited, wrote or undid an alt text), runs (who started one) and
 * decided suggestions (who decided, plus any reject note they typed).
 * Export lists them. Erase removes the link: the user id becomes 0 and the
 * reject note is emptied. The alt text values stay, because they describe
 * images on the site and undo needs them; the erase message says so.
 */
final class Privacy
{
    public const ID = 'alt-text-fill';
    public const PAGE = 100;

    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers']);
    }

    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public static function exporters(array $exporters): array
    {
        $exporters[self::ID] = [
            'exporter_friendly_name' => __('Alt text fill', 'alt-text-fill'),
            'callback' => [self::class, 'export'],
        ];

        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public static function erasers(array $erasers): array
    {
        $erasers[self::ID] = [
            'eraser_friendly_name' => __('Alt text fill', 'alt-text-fill'),
            'callback' => [self::class, 'erase'],
        ];

        return $erasers;
    }

    /**
     * @return array{data: list<array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: string}>}>, done: bool}
     */
    public static function export(string $email, int $page = 1): array
    {
        $userId = self::userId($email);
        if ($userId === 0) {
            return ['data' => [], 'done' => true];
        }
        $repo = Plugin::container()->repository;
        $offset = max(0, $page - 1) * self::PAGE;
        $entries = $repo->findEntries(['user_id' => $userId], self::PAGE, $offset);
        $runs = $repo->runsByUser($userId, self::PAGE, $offset);
        $suggestions = $repo->findSuggestions(['decided_by' => $userId], 'created', 'DESC', self::PAGE, $offset);

        $data = [];
        foreach ($entries as $e) {
            $data[] = self::item('entries', __('Alt text fill: alt text changes', 'alt-text-fill'), 'entry-' . $e->id, self::entryFields($e));
        }
        foreach ($runs as $r) {
            $data[] = self::item('runs', __('Alt text fill: runs started', 'alt-text-fill'), 'run-' . $r->id, self::runFields($r));
        }
        foreach ($suggestions as $s) {
            $data[] = self::item('decisions', __('Alt text fill: review decisions', 'alt-text-fill'), 'suggestion-' . $s->id, self::suggestionFields($s));
        }
        $done = count($entries) < self::PAGE && count($runs) < self::PAGE && count($suggestions) < self::PAGE;

        return ['data' => $data, 'done' => $done];
    }

    /**
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public static function erase(string $email, int $page = 1): array
    {
        $userId = self::userId($email);
        if ($userId === 0) {
            return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        }
        $changed = Plugin::container()->repository->forgetUser($userId);
        $total = $changed['entries'] + $changed['runs'] + $changed['suggestions'];
        $messages = [];
        if ($changed['entries'] > 0) {
            $messages[] = __('Alt text fill: alt text this user wrote stays on the images as site content; the record of who wrote it was removed.', 'alt-text-fill');
        }

        return ['items_removed' => $total > 0, 'items_retained' => false, 'messages' => $messages, 'done' => true];
    }

    private static function userId(string $email): int
    {
        if ($email === '') {
            return 0;
        }
        $user = get_user_by('email', $email);

        return $user instanceof \WP_User ? (int) $user->ID : 0;
    }

    /**
     * @param list<array{name: string, value: string}> $fields
     * @return array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: string}>}
     */
    private static function item(string $group, string $label, string $id, array $fields): array
    {
        return ['group_id' => self::ID . '-' . $group, 'group_label' => $label, 'item_id' => self::ID . '-' . $id, 'data' => $fields];
    }

    private static function time(int $ts): string
    {
        return $ts > 0 ? gmdate('Y-m-d H:i:s', $ts) . ' UTC' : '';
    }

    /** @return list<array{name: string, value: string}> */
    private static function entryFields(Entry $e): array
    {
        return [
            ['name' => __('Attachment ID', 'alt-text-fill'), 'value' => (string) $e->attachmentId],
            ['name' => __('Action', 'alt-text-fill'), 'value' => $e->action],
            ['name' => __('Alt text before', 'alt-text-fill'), 'value' => $e->previousExists ? (string) $e->previousValue : ''],
            ['name' => __('Alt text after', 'alt-text-fill'), 'value' => $e->newExists ? (string) $e->newValue : ''],
            ['name' => __('Time', 'alt-text-fill'), 'value' => self::time($e->created)],
            ['name' => __('Run', 'alt-text-fill'), 'value' => $e->runId],
        ];
    }

    /** @return list<array{name: string, value: string}> */
    private static function runFields(RunReport $r): array
    {
        return [
            ['name' => __('Run', 'alt-text-fill'), 'value' => $r->id],
            ['name' => __('Mode', 'alt-text-fill'), 'value' => $r->mode],
            ['name' => __('Trigger', 'alt-text-fill'), 'value' => $r->trigger],
            ['name' => __('Started', 'alt-text-fill'), 'value' => self::time($r->started)],
        ];
    }

    /** @return list<array{name: string, value: string}> */
    private static function suggestionFields(Suggestion $s): array
    {
        return [
            ['name' => __('Attachment ID', 'alt-text-fill'), 'value' => (string) $s->attachmentId],
            ['name' => __('Decision', 'alt-text-fill'), 'value' => $s->status],
            ['name' => __('Final text', 'alt-text-fill'), 'value' => $s->finalText],
            ['name' => __('Reject note', 'alt-text-fill'), 'value' => $s->rejectNote],
            ['name' => __('Decided', 'alt-text-fill'), 'value' => self::time($s->decided)],
        ];
    }
}
