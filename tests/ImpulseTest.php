<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\Impulse\Exception\ImpulseException;
use ZiraPHP\Impulse\Impulse;
use ZiraPHP\Impulse\RootView\HtmlRootView;
use ZiraPHP\Impulse\Tests\Fixtures\Requests;
use ZiraPHP\Impulse\Tests\Fixtures\UserProps;

final class ImpulseTest extends TestCase
{
    public function testClientVisitsGetThePageAsJson(): void
    {
        $impulse = self::impulse();

        $response = $impulse->render(Requests::get('/users?page=3', true), '/Users/Index/', ['title' => 'Users']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('true', $response->getHeaderLine('X-Zira-Impulse'));
        self::assertSame('X-Zira-Impulse', $response->getHeaderLine('Vary'));
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            ['component' => 'Users/Index', 'props' => ['title' => 'Users'], 'url' => '/users?page=3'],
            json_decode((string) $response->getBody(), true),
        );
    }

    public function testFirstVisitsGetTheRootDocument(): void
    {
        $impulse = self::impulse(version: '42');

        $response = $impulse->render(Requests::get('/'), 'Home', ['quote' => '<b>"Hi" & \'bye\'</b>']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('X-Zira-Impulse', $response->getHeaderLine('Vary'));
        self::assertFalse($response->hasHeader('X-Zira-Impulse'));
        $html = (string) $response->getBody();
        self::assertStringContainsString('<script type="module" src="/app.js?v=42"></script>', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertSame(
            ['component' => 'Home', 'props' => ['quote' => '<b>"Hi" & \'bye\'</b>'], 'url' => '/'],
            self::pageFromHtml($html),
        );
    }

    public function testTheHeaderValueIsCaseInsensitive(): void
    {
        $impulse = self::impulse();
        $request = Requests::get('/')->withHeader('X-Zira-Impulse', ' TRUE ');

        self::assertTrue($impulse->isImpulseRequest($request));
        self::assertFalse($impulse->isImpulseRequest(Requests::get('/')->withHeader('X-Zira-Impulse', 'false')));
        self::assertFalse($impulse->isImpulseRequest(Requests::get('/')));
    }

    public function testStatusAndHeadersCanBeSet(): void
    {
        $response = self::impulse()->render(
            Requests::get('/missing', true),
            'Errors/NotFound',
            status: 404,
            headers: ['Cache-Control' => 'no-store'],
        );

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('true', $response->getHeaderLine('X-Zira-Impulse'));
    }

    public function testSharedPropsAreAddedToEveryPage(): void
    {
        $impulse = self::impulse()
            ->share('app', 'Acme')
            ->share('title', 'Default title')
            ->share('query', static fn (ServerRequestInterface $request): string => $request->getUri()->getQuery())
            ->share(new UserProps());

        $page = $impulse->page(Requests::get('/users?sort=name'), 'Users/Index', ['title' => 'Users']);

        self::assertSame([
            'app' => 'Acme',
            'title' => 'Users',
            'query' => 'sort=name',
            'user' => ['name' => 'Ada'],
            'path' => '/users',
        ], $page->props);
    }

    public function testClosurePropsAreCalledWithTheRequest(): void
    {
        $seen = null;
        $page = self::impulse()->page(Requests::get('/a'), 'A', [
            'lazy' => static function (ServerRequestInterface $request) use (&$seen): int {
                $seen = $request->getUri()->getPath();

                return 7;
            },
        ]);

        self::assertSame(['lazy' => 7], $page->props);
        self::assertSame('/a', $seen);
    }

    public function testThePageUrlIsThePathAndQuery(): void
    {
        $impulse = self::impulse();

        self::assertSame('/', $impulse->page(Requests::get('https://example.com'), 'A')->url);
        self::assertSame('/a/b?x=1', $impulse->page(Requests::get('https://example.com/a/b?x=1#top'), 'A')->url);
    }

    public function testAComponentNameIsRequired(): void
    {
        $this->expectException(ImpulseException::class);
        $this->expectExceptionMessage('A page needs a component name');

        self::impulse()->page(Requests::get('/'), ' / ');
    }

    public function testPropsThatCannotBeEncodedFail(): void
    {
        $this->expectException(ImpulseException::class);
        $this->expectExceptionMessage('The props of page "Broken" cannot be encoded as JSON');

        self::impulse()->render(Requests::get('/', true), 'Broken', ['bad' => "\xB1\x31"]);
    }

    public function testLocationAsksTheClientForAFullPageLoad(): void
    {
        $response = self::impulse()->location(Requests::get('/admin', true), '/login');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('X-Zira-Location'));
        self::assertSame(['redirect' => '/login'], json_decode((string) $response->getBody(), true));
    }

    public function testLocationRedirectsOtherRequests(): void
    {
        $response = self::impulse()->location(Requests::get('/admin'), '/login');

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('Location'));
        self::assertFalse($response->hasHeader('X-Zira-Location'));
    }

    public function testTheVersionCanBeComputedPerRequest(): void
    {
        $version = '1';
        $impulse = self::impulse(version: static function () use (&$version): string {
            return $version;
        });

        $render = static fn (): string => (string) $impulse->render(Requests::get('/'), 'A')->getBody();

        self::assertStringContainsString('src="/app.js?v=1"', $render());
        $version = '2';
        self::assertStringContainsString('src="/app.js?v=2"', $render());
        $version = '';
        self::assertStringContainsString('src="/app.js"', $render());
    }

    /** @param string|\Closure(): ?string|null $version */
    private static function impulse(string|\Closure|null $version = null): Impulse
    {
        return new Impulse(Requests::responder(), new HtmlRootView('Test', ['/app.js']), $version);
    }

    /** @return array<mixed> */
    private static function pageFromHtml(string $html): array
    {
        self::assertSame(1, preg_match('~<div id="zira-app" data-page="([^"]*)"></div>~', $html, $match));
        $page = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), true);
        self::assertIsArray($page);

        return $page;
    }
}
