<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\Tests;

use PHPUnit\Framework\TestCase;
use ZiraPHP\Impulse\Page;

final class PageTest extends TestCase
{
    public function testSerializesToTheProtocolShape(): void
    {
        $page = new Page('Users/Show', ['id' => 5, 'url' => 'https://example.com/a'], '/users/5');

        $expected = [
            'component' => 'Users/Show',
            'props' => ['id' => 5, 'url' => 'https://example.com/a'],
            'url' => '/users/5',
        ];
        self::assertSame($expected, $page->toArray());
        self::assertSame($expected, $page->jsonSerialize());
        self::assertSame(
            '{"component":"Users/Show","props":{"id":5,"url":"https://example.com/a"},"url":"/users/5"}',
            $page->toJson(),
        );
    }

    public function testHtmlSafeJsonEscapesMarkup(): void
    {
        $value = '</script>&' . "'" . '"';
        $json = (new Page('A', ['x' => $value], '/'))->toJson(Page::HTML_SAFE);

        foreach (['<', '>', '&', "'"] as $character) {
            self::assertStringNotContainsString($character, $json);
        }
        self::assertStringNotContainsString('""', $json);
        $decoded = json_decode($json, true);
        self::assertIsArray($decoded);
        self::assertSame(['x' => $value], $decoded['props']);
    }

    public function testEmptyPropsEncodeAsAnObject(): void
    {
        $page = new Page('A', [], '/');

        self::assertSame([], $page->toArray()['props']);
        self::assertStringContainsString('"props":{}', $page->toJson());
    }
}
