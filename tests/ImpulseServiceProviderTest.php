<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;
use ZiraPHP\Core\Application;
use ZiraPHP\Impulse\Exception\ConfigurationException;
use ZiraPHP\Impulse\Impulse;
use ZiraPHP\Impulse\ImpulseServiceProvider;
use ZiraPHP\Impulse\RootView\HtmlRootView;
use ZiraPHP\Impulse\RootView\RootViewInterface;
use ZiraPHP\Impulse\RootView\TwigRootView;
use ZiraPHP\Impulse\Tests\Fixtures\Requests;
use ZiraPHP\Impulse\Tests\Fixtures\TempDirectory;
use ZiraPHP\Impulse\Tests\Fixtures\UserProps;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\ServiceProvider\Config\Repository;
use ZiraPHP\Templating\TemplatingServiceProvider;

final class ImpulseServiceProviderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempDirectory::create([
            'public/build/app.js' => 'console.log(1);',
            'templates/app.html.twig' => '<main id="{{ root_id }}" data-page="{{ page_payload|e(\'html_attr\') }}">'
                . '{{ asset_version }}</main>',
        ]);
        touch($this->directory . '/public/build/app.js', 1700000000);
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->directory);
    }

    public function testRendersPagesThroughTheRouter(): void
    {
        $application = $this->application([
            'title' => 'Acme',
            'scripts' => ['/build/app.js'],
            'version_file' => 'public/build/app.js',
            'shared' => [UserProps::class],
        ]);
        $application->getRouter()->get(
            '/users/{id}',
            static fn (ServerRequestInterface $request, Impulse $impulse, string $id): ResponseInterface
                => $impulse->render($request, 'Users/Show', ['id' => (int) $id]),
        );
        $application->boot();

        $html = (string) $application->handle(Requests::get('/users/5'))->getBody();
        self::assertStringContainsString('<title>Acme</title>', $html);
        self::assertStringContainsString('src="/build/app.js?v=1700000000"', $html);

        $json = $application->handle(Requests::get('/users/5?tab=posts', true));
        self::assertSame('true', $json->getHeaderLine('X-Zira-Impulse'));
        self::assertSame([
            'component' => 'Users/Show',
            'props' => ['user' => ['name' => 'Ada'], 'path' => '/users/5', 'id' => 5],
            'url' => '/users/5?tab=posts',
        ], json_decode((string) $json->getBody(), true));
    }

    public function testReadsTheImpulseConfiguration(): void
    {
        $application = new Application($this->directory);
        $application->getContainer()->set(ConfigInterface::class, new Repository([
            'impulse' => ['root_id' => 'app', 'version' => 3],
        ]));
        $application->register(new ImpulseServiceProvider());
        $container = $application->getContainer();

        self::assertInstanceOf(HtmlRootView::class, $container->get(RootViewInterface::class));
        $impulse = $container->get(Impulse::class);
        self::assertInstanceOf(Impulse::class, $impulse);
        self::assertSame($impulse, $container->get(Impulse::class));
        $html = (string) $impulse->render(Requests::get('/'), 'Home')->getBody();
        self::assertStringContainsString('<div id="app" data-page=', $html);
    }

    public function testWorksWithoutConfiguration(): void
    {
        $application = new Application($this->directory);
        $application->register(new ImpulseServiceProvider());

        $impulse = $application->getContainer()->get(Impulse::class);
        self::assertInstanceOf(Impulse::class, $impulse);
        $html = (string) $impulse->render(Requests::get('/'), 'Home')->getBody();
        self::assertStringContainsString('<div id="zira-app" data-page=', $html);
    }

    public function testUsesATwigTemplate(): void
    {
        $application = new Application($this->directory);
        $application->register(new TemplatingServiceProvider(['cache' => false]));
        $application->register(new ImpulseServiceProvider([
            'template' => 'app.html.twig',
            'version_file' => $this->directory . '/public/build/app.js',
        ]));
        $container = $application->getContainer();

        self::assertInstanceOf(TwigRootView::class, $container->get(RootViewInterface::class));
        $impulse = $container->get(Impulse::class);
        self::assertInstanceOf(Impulse::class, $impulse);
        self::assertStringEndsWith(
            '&#x7D;">1700000000</main>',
            (string) $impulse->render(Requests::get('/'), 'Home')->getBody(),
        );
    }

    public function testAMissingVersionFileMeansNoVersion(): void
    {
        $impulse = $this->application(['scripts' => ['/app.js'], 'version_file' => 'missing.js'])
            ->getContainer()->get(Impulse::class);
        self::assertInstanceOf(Impulse::class, $impulse);

        $html = (string) $impulse->render(Requests::get('/'), 'A')->getBody();
        self::assertStringContainsString('src="/app.js"', $html);
    }

    public function testATemplateNeedsTheTemplatingPackage(): void
    {
        $container = $this->application(['template' => 'app.html.twig'])->getContainer();

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('needs ziraphp/templating');
        $container->get(Impulse::class);
    }

    public function testSharedClassesMustImplementTheInterface(): void
    {
        $container = $this->application(['shared' => [stdClass::class]])->getContainer();

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('must implement');
        $container->get(Impulse::class);
    }

    public function testTheConfigurationMustBeAnArray(): void
    {
        $application = new Application($this->directory);
        $application->getContainer()->set(ConfigInterface::class, new Repository(['impulse' => 'yes']));
        $application->register(new ImpulseServiceProvider());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The "impulse" configuration must be an array.');
        $application->getContainer()->get(Impulse::class);
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('invalidConfigurations')]
    public function testRejectsInvalidSettings(array $config, string $message): void
    {
        $container = $this->application($config)->getContainer();

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);
        $container->get(Impulse::class);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'template' => [['template' => ''], '"template" must be a template name or null.'];
        yield 'title' => [['title' => 5], '"title" must be a string.'];
        yield 'scripts' => [['scripts' => '/app.js'], '"scripts" must be a list of strings.'];
        yield 'styles' => [['styles' => ['']], '"styles" must be a list of strings.'];
        yield 'version' => [['version' => ['1']], '"version" must be a string or null.'];
        yield 'version_file' => [['version_file' => false], '"version_file" must be a file path or null.'];
    }

    /** @param array<string, mixed> $config */
    private function application(array $config): Application
    {
        $application = new Application($this->directory);
        $application->register(new ImpulseServiceProvider($config));

        return $application;
    }
}
