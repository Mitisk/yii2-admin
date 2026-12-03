<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\components;

use Mitisk\Yii2Admin\components\SeoManager;
use Mitisk\Yii2Admin\models\SeoRule;
use Mitisk\Yii2Admin\tests\TestCase;

final class SeoRulesTest extends TestCase
{
    public function testInspectorUsesTheSameWinnerAsSeoManager(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $this->createRule('^/seo-check/', 'Общее правило', 10);
        $winner = $this->createRule('#^/seo-check/items\?view=grid$#', 'Приоритетное правило', 20);
        $this->createRule('^/seo-check/', 'Правило с тем же приоритетом', 20);
        $this->createRule('^/seo-check/', 'Отключённое правило', 50, false);

        $url = '/seo-check/items?view=grid';
        self::assertSame((int)$winner->id, (int)(new SeoManager())->findRule($url)['id']);

        $html = $this->runAction('admin/seo-rule/index', ['inspect' => 'https://example.test' . $url . '#section']);
        self::assertIsString($html);
        self::assertSame(1, preg_match('~<div class="seo-result">.*?<span class="seo-pill seo-pill--success">Применится</span>\s*<h3>Приоритетное правило</h3>.*?</details>~s', $html, $result));
        self::assertStringContainsString($url, $result[0]);
        self::assertStringContainsString('Другие совпадения', $result[0]);
        self::assertStringNotContainsString('Отключённое правило', $result[0]);
        self::assertMatchesRegularExpression('~href="[^"]*/admin/seo-rule/[^"]*"[^>]*>\s*<div class="icon"><i class="icon-search">~', $html);
    }

    public function testPatternFilterAcceptsPartialPatternsAndIncludesDisabledRulesByDefault(): void
    {
        $this->createRule('#^/seo-check/search$#', 'Правило для поиска', 10);
        $disabled = $this->createRule('#^/seo-check/search/disabled$#', 'Выключенное правило для поиска', 20, false);

        $provider = (new SeoRule())->search(['SeoRule' => ['pattern' => '#^/seo-check/search']]);
        self::assertSame(2, $provider->getTotalCount());

        $filtered = (new SeoRule())->search(['SeoRule' => ['pattern' => '#^/seo-check/search', 'is_active' => '0']]);
        self::assertSame(1, $filtered->getTotalCount());
        self::assertSame((int)$disabled->id, (int)$filtered->getModels()[0]->id);
    }

    public function testInspectorOffersAnExactRuleForAnUnmatchedAddress(): void
    {
        $this->loginAs(self::ADMIN_ID);

        $html = $this->runAction('admin/seo-rule/index', ['inspect' => '/unique-seo-check?item=2']);
        self::assertIsString($html);
        self::assertSame(1, preg_match('~href="([^"]*)"[^>]*>Создать правило для URL</a>~', $html, $link));
        parse_str((string)parse_url(html_entity_decode($link[1]), PHP_URL_QUERY), $params);
        self::assertSame('^' . preg_quote('/unique-seo-check?item=2', '#') . '$', $params['pattern']);

        $invalid = $this->runAction('admin/seo-rule/index', ['inspect' => '//example.test/path']);
        self::assertIsString($invalid);
        self::assertStringContainsString('id="seo-inspect-error"', $invalid);
    }

    private function createRule(string $pattern, string $title, int $priority, bool $isActive = true): SeoRule
    {
        $rule = new SeoRule(['pattern' => $pattern, 'title' => $title, 'priority' => $priority, 'is_active' => $isActive]);
        self::assertTrue($rule->save(), implode(' ', $rule->getFirstErrors()));
        return $rule;
    }
}
