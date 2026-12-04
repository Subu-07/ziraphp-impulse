<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\Tests\RootView;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use ZiraPHP\Impulse\Page;
use ZiraPHP\Impulse\RootView\TwigRootView;
use ZiraPHP\Templating\TwigRenderer;

final class TwigRootViewTest extends TestCase
{
    public function testRendersTheTemplateWithThePage(): void
    {
        $renderer = new TwigRenderer(new Environment(new ArrayLoader([
            'app.html.twig' => '<script src="/app.js?v={{ asset_version }}"></script>'
                . '<div id="{{ root_id }}" data-page="{{ page_payload|e(\'html_attr\') }}"></div>'
                . '{{ page.component }}',
        ])));
        $view = new TwigRootView($renderer, 'app.html.twig', 'root');

        $html = $view->render(new Page('Users/Index', ['name' => '<Ada>'], '/users'), '9');

        self::assertStringStartsWith('<script src="/app.js?v=9"></script><div id="root" data-page="', $html);
        self::assertStringEndsWith('"></div>Users/Index', $html);
        self::assertStringNotContainsString('<Ada>', $html);
        self::assertSame(1, preg_match('~data-page="([^"]*)"~', $html, $match));
        self::assertSame(
            ['component' => 'Users/Index', 'props' => ['name' => '<Ada>'], 'url' => '/users'],
            json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), true),
        );
    }

    public function testAMissingVersionIsAnEmptyString(): void
    {
        $renderer = new TwigRenderer(new Environment(new ArrayLoader(['app.html.twig' => '[{{ asset_version }}]'])));

        self::assertSame('[]', (new TwigRootView($renderer, 'app.html.twig'))->render(new Page('A', [], '/'), null));
    }
}
