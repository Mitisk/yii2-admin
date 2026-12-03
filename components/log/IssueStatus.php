<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components\log;

use Yii;
use yii\db\Query;

final class IssueStatus
{
    public const NEW = 'new';
    public const IN_PROGRESS = 'in_progress';
    public const RESOLVED = 'resolved';
    public const LABELS = [
        self::NEW => 'Новая',
        self::IN_PROGRESS => 'В работе',
        self::RESOLVED => 'Решена',
    ];

    private const TABLE = '{{%admin_log_issue_status}}';

    /** @param string[] $ids */
    public function find(array $ids): array
    {
        $statuses = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $statuses += (new Query())->from(self::TABLE)->where(['id' => $chunk])->indexBy('id')->all();
        }
        return $statuses;
    }

    /**
     * Последнее время и число случаев в ту же секунду. При поиске по логу учитываются
     * все случаи проблемы, включая строки, которые не попали под условия поиска.
     *
     * @param array<int, array<string, mixed>> $entries
     * @param string[] $ids
     * @return array<string, array{0: int, 1: int}>
     */
    public function latestOccurrences(array $entries, array $ids): array
    {
        $wanted = array_fill_keys($ids, true);
        $latest = [];
        foreach ($entries as $entry) {
            $id = LogParser::groupId($entry['key']);
            if (!isset($wanted[$id])) {
                continue;
            }
            $at = (int)$entry['ts'];
            [$lastAt, $count] = $latest[$id] ?? [0, 0];
            if ($at > $lastAt) {
                $latest[$id] = [$at, 1];
            } elseif ($at === $lastAt) {
                $latest[$id] = [$at, $count + 1];
            }
        }
        return $latest;
    }

    /** @param array{0: int, 1: int} $latest */
    public function describe(?array $saved, array $latest): array
    {
        $status = $saved['status'] ?? self::NEW;
        $reopened = $status === self::RESOLVED && $latest > [(int)$saved['last_at'], (int)$saved['last_count']];
        return [
            'status' => $reopened ? self::NEW : $status,
            'reopened' => $reopened,
            'revision' => implode(':', $latest),
        ];
    }

    /** @param array{0: int, 1: int} $latest */
    public function save(string $id, string $status, array $latest): void
    {
        $command = Yii::$app->db->createCommand();
        if ($status === self::NEW) {
            $command->delete(self::TABLE, ['id' => $id])->execute();
            return;
        }
        $command->upsert(self::TABLE, [
            'id' => $id,
            'status' => $status,
            'last_at' => $latest[0],
            'last_count' => $latest[1],
        ])->execute();
    }
}
