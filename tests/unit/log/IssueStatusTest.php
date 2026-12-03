<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\log;

use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\log\FileTarget;

final class IssueStatusTest extends TestCase
{
    public function testIssueCanBeResolvedAndReopensEvenWhenSearchHidesTheNewOccurrence(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $path = Yii::getAlias('@runtime') . '/issue-test-' . bin2hex(random_bytes(6)) . '.log';
        $log = Yii::$app->getLog();
        $original = $log->targets;
        $log->targets = [new FileTarget(['logFile' => $path, 'enabled' => false])];
        $entry = '2026-11-25 09:00:00 [-][-][-][error][test] Test error';
        try {
            file_put_contents($path, $entry . "\nfirst_case_marker\n");
            $open = ['issue_status' => 'open'];
            $item = $this->runAction('admin/log/system-log', $open)['items'][0];
            self::assertSame('new', $item['status']);
            $selection = ['id' => $item['id'], 'revision' => $item['revision']];
            self::assertTrue($this->runAction('admin/log/issue-status', [], $selection + ['status' => 'in_progress'])['ok']);
            self::assertSame('in_progress', $this->runAction('admin/log/system-log', $open)['items'][0]['status']);
            self::assertTrue($this->runAction('admin/log/issue-status', [], $selection + ['status' => 'resolved'])['ok']);
            self::assertSame([], $this->runAction('admin/log/system-log', $open)['items']);
            self::assertSame('resolved', $this->runAction('admin/log/system-log', ['issue_status' => 'resolved'])['items'][0]['status']);

            file_put_contents($path, $entry . "\n", FILE_APPEND);
            clearstatcache(true, $path);
            $reopened = $this->runAction('admin/log/system-log', $open + ['search' => 'first_case_marker'])['items'][0];
            self::assertSame('new', $reopened['status']);
            self::assertTrue($reopened['reopened']);
            self::assertSame(1, $reopened['count'], 'Новый случай скрыт поиском, но учтён при открытии проблемы');
            self::assertFalse($this->runAction('admin/log/issue-status', [], $selection + ['status' => 'resolved'])['ok']);
            self::assertSame(409, Yii::$app->response->statusCode);
        } finally {
            $log->targets = $original;
            unlink($path);
        }
    }
}
