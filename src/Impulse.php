<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Impulse\Exception\ImpulseException;
use ZiraPHP\Impulse\RootView\RootViewInterface;

/**
 * Renders Vue page components from route handlers:
 *
 *     final class UserController
 *     {
 *         public function __construct(private readonly Impulse $impulse) {}
 *
 *         #[Get('/users')]
 *         public function index(ServerRequestInterface $request): ResponseInterface
 *         {
 *             return $this->impulse->render($request, 'Users/Index', ['users' => $this->users->all()]);
 *         }
 *     }
 *
 * The first visit gets a full HTML document from the root view, with the page
 * object in the mount element's data-page attribute. Later visits made by the
 * client (resources/js/index.js) send "X-Zira-Impulse: true" and get the page
 * object as JSON, so the browser swaps the component without a full reload.
 */
final class Impulse
{
    /** Sent by the client on its visits, and echoed on page responses. */
    public const HEADER = 'X-Zira-Impulse';

    /** Tells the client to leave the app and load this URL with a full page load. */
    public const LOCATION_HEADER = 'X-Zira-Location';

    /** @var array<string, mixed> */
    private array $shared = [];

    /** @var list<SharedPropsInterface> */
    private array $sharedProviders = [];

    /** @param string|Closure(): ?string|null $version The asset version passed to the root view. */
    public function __construct(
        private readonly Responder $responder,
        private readonly RootViewInterface $rootView,
        private readonly string|Closure|null $version = null,
    ) {
    }

    /**
     * Respond with a page: JSON for the client's visits, HTML otherwise.
     *
     * Props that are closures are called with the request, so work for props
     * the page does not need can be skipped. Props given here override shared
     * props with the same name.
     *
     * @param string $component The page component, such as "Users/Index"; slashes around it are ignored.
     * @param array<string, mixed> $props
     * @param array<string, string|list<string>> $headers
     * @throws ImpulseException When the component name is empty or a prop cannot be encoded as JSON.
     */
    public function render(
        ServerRequestInterface $request,
        string $component,
        array $props = [],
        int $status = 200,
        array $headers = [],
    ): ResponseInterface {
        $page = $this->page($request, $component, $props);
        $headers = ['Vary' => self::HEADER, ...$headers];

        if ($this->isImpulseRequest($request)) {
            return $this->responder->text($page->toJson(), $status, [
                'Content-Type' => 'application/json; charset=utf-8',
                self::HEADER => 'true',
                ...$headers,
            ]);
        }

        return $this->responder->html($this->rootView->render($page, $this->version()), $status, $headers);
    }

    /**
     * Send the browser to $url. The client's visits get 409 with the
     * X-Zira-Location header, which makes it do a full page load of $url;
     * other requests get an ordinary redirect. Use it to leave the app, for
     * example to the sign-in page, and in middleware that stops a request.
     */
    public function location(ServerRequestInterface $request, string $url): ResponseInterface
    {
        if (!$this->isImpulseRequest($request)) {
            return $this->responder->redirect($url);
        }

        return $this->responder->json(['redirect' => $url], 409, [self::LOCATION_HEADER => $url]);
    }

    /** Whether the request is a visit made by the client, which expects JSON. */
    public function isImpulseRequest(ServerRequestInterface $request): bool
    {
        return strtolower(trim($request->getHeaderLine(self::HEADER))) === 'true';
    }

    /**
     * Add props to every page: share('appName', 'Acme'), share('user', fn ($request) => ...),
     * or share(new AuthProps()) for an object that implements SharedPropsInterface.
     */
    public function share(string|SharedPropsInterface $key, mixed $value = null): self
    {
        if ($key instanceof SharedPropsInterface) {
            $this->sharedProviders[] = $key;
        } else {
            $this->shared[$key] = $value;
        }

        return $this;
    }

    /**
     * Build the page object without a response.
     *
     * @param array<string, mixed> $props
     * @throws ImpulseException When the component name is empty.
     */
    public function page(ServerRequestInterface $request, string $component, array $props = []): Page
    {
        $name = trim($component, " \t\n\r\0\x0B/");
        if ($name === '') {
            throw new ImpulseException('A page needs a component name, such as "Users/Index".');
        }

        $resolved = [];
        foreach ($this->shared as $key => $value) {
            $resolved[$key] = $value;
        }
        foreach ($this->sharedProviders as $provider) {
            foreach ($provider->props($request) as $key => $value) {
                $resolved[$key] = $value;
            }
        }
        foreach ($props as $key => $value) {
            $resolved[$key] = $value;
        }
        foreach ($resolved as $key => $value) {
            if ($value instanceof Closure) {
                $resolved[$key] = $value($request);
            }
        }

        return new Page($name, $resolved, self::url($request));
    }

    private function version(): ?string
    {
        $version = $this->version instanceof Closure ? ($this->version)() : $this->version;

        return $version === '' ? null : $version;
    }

    private static function url(ServerRequestInterface $request): string
    {
        $uri = $request->getUri();
        $path = $uri->getPath() === '' ? '/' : $uri->getPath();
        $query = $uri->getQuery();

        return $query === '' ? $path : $path . '?' . $query;
    }
}
