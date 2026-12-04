<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse;

use Closure;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Impulse\Exception\ConfigurationException;
use ZiraPHP\Impulse\RootView\HtmlRootView;
use ZiraPHP\Impulse\RootView\RootViewInterface;
use ZiraPHP\Impulse\RootView\TwigRootView;
use ZiraPHP\Interfaces\ApplicationInterface;
use ZiraPHP\Interfaces\Container\ContainerInterface;
use ZiraPHP\Interfaces\Container\ServiceProviderInterface;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\Templating\TemplateRendererInterface;

/**
 * Registers Impulse in a ZiraPHP application.
 *
 * Configuration comes from the constructor, or from the "impulse" key of
 * ziraphp/service-provider's configuration (config/impulse.php):
 *
 *     [
 *         'template' => null,             // Twig template for the first visit (needs ziraphp/templating)
 *         'root_id' => 'zira-app',        // id of the element the Vue app mounts on
 *         'title' => 'My app',            // the rest apply when there is no template
 *         'lang' => 'en',
 *         'scripts' => ['/build/assets/app.js'],
 *         'styles' => ['/build/assets/app.css'],
 *         'head' => '',                   // trusted HTML added to <head>
 *         'version' => null,              // asset version for cache-busting
 *         'version_file' => 'public/build/assets/app.js', // or: its modification time is the version
 *         'shared' => [AuthProps::class], // SharedPropsInterface classes, built from the container
 *     ]
 *
 * Binds Impulse and RootViewInterface. Relative paths are relative to the
 * application's base path.
 */
final class ImpulseServiceProvider implements ServiceProviderInterface
{
    /** @param array<string, mixed>|null $config Overrides the "impulse" configuration. */
    public function __construct(private readonly ?array $config = null)
    {
    }

    public function register(ContainerInterface $container): void
    {
        $container->singleton(RootViewInterface::class, function (ContainerInterface $c): RootViewInterface {
            $config = $this->config($c);
            $rootId = self::string($config, 'root_id', 'zira-app');
            $template = $config['template'] ?? null;
            if ($template !== null) {
                if (!is_string($template) || $template === '') {
                    throw new ConfigurationException('"template" must be a template name or null.');
                }
                if (!$c->bound(TemplateRendererInterface::class)) {
                    throw new ConfigurationException(
                        'The "template" setting needs ziraphp/templating; install it or remove the setting.',
                    );
                }

                return new TwigRootView(self::typed($c, TemplateRendererInterface::class), $template, $rootId);
            }

            return new HtmlRootView(
                self::string($config, 'title', ''),
                self::strings($config, 'scripts'),
                self::strings($config, 'styles'),
                $rootId,
                self::string($config, 'lang', 'en'),
                self::string($config, 'head', ''),
            );
        });
        $container->singleton(Impulse::class, function (ContainerInterface $c): Impulse {
            $config = $this->config($c);
            $impulse = new Impulse(
                self::typed($c, Responder::class),
                self::typed($c, RootViewInterface::class),
                self::version($c, $config),
            );
            foreach (self::strings($config, 'shared') as $class) {
                $provider = $c->get($class);
                if (!$provider instanceof SharedPropsInterface) {
                    throw new ConfigurationException(sprintf(
                        'Shared props class "%s" must implement %s.',
                        $class,
                        SharedPropsInterface::class,
                    ));
                }
                $impulse->share($provider);
            }

            return $impulse;
        });
    }

    public function boot(ApplicationInterface $application): void
    {
    }

    /** @return array<string, mixed> */
    private function config(ContainerInterface $container): array
    {
        if ($this->config !== null) {
            return $this->config;
        }
        if (!$container->bound(ConfigInterface::class)) {
            return [];
        }
        $config = $container->get(ConfigInterface::class);
        if (!$config instanceof ConfigInterface) {
            return [];
        }
        $impulse = $config->get('impulse', []);
        if (!is_array($impulse)) {
            throw new ConfigurationException('The "impulse" configuration must be an array.');
        }

        /** @var array<string, mixed> $impulse */
        return $impulse;
    }

    /**
     * @param array<string, mixed> $config
     * @return string|Closure(): ?string|null
     */
    private static function version(ContainerInterface $container, array $config): string|Closure|null
    {
        $version = $config['version'] ?? null;
        if ($version !== null) {
            if (!is_string($version) && !is_int($version)) {
                throw new ConfigurationException('"version" must be a string or null.');
            }

            return (string) $version;
        }

        $file = $config['version_file'] ?? null;
        if ($file === null) {
            return null;
        }
        if (!is_string($file) || $file === '') {
            throw new ConfigurationException('"version_file" must be a file path or null.');
        }
        $path = self::absolute($container, $file);

        return static function () use ($path): ?string {
            $time = is_file($path) ? filemtime($path) : false;

            return $time === false ? null : (string) $time;
        };
    }

    private static function absolute(ContainerInterface $container, string $path): string
    {
        if (preg_match('~^([a-z]:)?[/\\\\]~i', $path) === 1 || !$container->bound(ApplicationInterface::class)) {
            return $path;
        }
        $application = $container->get(ApplicationInterface::class);

        return $application instanceof ApplicationInterface ? $application->basePath($path) : $path;
    }

    /** @param array<string, mixed> $config */
    private static function string(array $config, string $key, string $default): string
    {
        $value = $config[$key] ?? $default;
        if (!is_string($value)) {
            throw new ConfigurationException(sprintf('"%s" must be a string.', $key));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<string>
     */
    private static function strings(array $config, string $key): array
    {
        $values = $config[$key] ?? [];
        if (!is_array($values)) {
            throw new ConfigurationException(sprintf('"%s" must be a list of strings.', $key));
        }
        $list = [];
        foreach ($values as $value) {
            if (!is_string($value) || $value === '') {
                throw new ConfigurationException(sprintf('"%s" must be a list of strings.', $key));
            }
            $list[] = $value;
        }

        return $list;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    private static function typed(ContainerInterface $container, string $id): object
    {
        $service = $container->get($id);
        if (!$service instanceof $id) {
            throw new ConfigurationException(sprintf('Container entry "%s" is not a %s.', $id, $id));
        }

        return $service;
    }
}
