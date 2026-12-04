<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\Tests\RootView;

use PHPUnit\Framework\TestCase;
use ZiraPHP\Impulse\Page;
use ZiraPHP\Impulse\RootView\HtmlRootView;

final class HtmlRootViewTest extends TestCase
{
    public function testRendersACompleteDocument(): void
    {
        $view = new HtmlRootView(
            title: 'Acme & Co',
            scripts: ['/build/app.js', 'https://cdn.example.com/lib.js'],
            styles: ['/build/app.css?theme=dark', '//cdn.example.com/lib.css'],
            rootId: 'app',
            lang: 'de',
            head: '<link rel="icon" href="/favicon.svg">',
        );

        $html = $view->render(new Page('Home', ['a' => 1], '/'), '7');

        $payload = '{&quot;component&quot;:&quot;Home&quot;,&quot;props&quot;:{&quot;a&quot;:1},'
            . '&quot;url&quot;:&quot;/&quot;}';
        self::assertSame(<<<HTML
            <!DOCTYPE html>
            <html lang="de">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>Acme &amp; Co</title>
                <link rel="stylesheet" href="/build/app.css?theme=dark&amp;v=7">
                <link rel="stylesheet" href="//cdn.example.com/lib.css">
                <script type="module" src="/build/app.js?v=7"></script>
                <script type="module" src="https://cdn.example.com/lib.js"></script>
                <link rel="icon" href="/favicon.svg">
            </head>
            <body>
                <div id="app" data-page="{$payload}"></div>
            </body>
            </html>

            HTML, $html);
    }

    public function testDefaultsWithoutAVersion(): void
    {
        $html = (new HtmlRootView(scripts: ['/app.js']))->render(new Page('Home', [], '/'), null);

        self::assertStringContainsString('<html lang="en">', $html);
        self::assertStringContainsString('<title></title>', $html);
        self::assertStringContainsString('<script type="module" src="/app.js"></script>', $html);
        self::assertStringContainsString('<div id="zira-app" data-page="', $html);
    }

    public function testThePayloadCannotCloseTheAttributeOrTheElement(): void
    {
        $html = (new HtmlRootView())->render(new Page('Home', ['x' => '"></div><script>alert(1)</script>'], '/'), null);

        self::assertStringNotContainsString('<script>', $html);
        self::assertSame(1, substr_count($html, '"></div>'));
        self::assertSame(1, preg_match('~data-page="([^"]*)"~', $html, $match));
        $page = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), true);
        self::assertIsArray($page);
        self::assertSame(['x' => '"></div><script>alert(1)</script>'], $page['props']);
    }
}
