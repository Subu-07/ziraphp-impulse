# ziraphp/impulse

Server-driven Vue pages for [ZiraPHP](https://github.com/Subu-07/ZiraPHP).
Controllers name a Vue page component and pass it props. The first visit gets
a full HTML page; later clicks on `<ZiraLink>` fetch only the next page as
JSON and swap the component, with no full reload and no client-side router or
API to write.

The package holds the PHP side and a small Vue client
(`resources/js/index.js`).

## Install

```shell
composer require ziraphp/impulse
npm install vue vite @vitejs/plugin-vue
```

With [`ziraphp/service-provider`](https://github.com/Subu-07/ziraphp-service-provider),
`ImpulseServiceProvider` is discovered automatically. Otherwise register it:

```php
$app->register(new ZiraPHP\Impulse\ImpulseServiceProvider([
    'title' => 'My app',
    'scripts' => ['/build/assets/app.js'],
]));
```

## Rendering pages

```php
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\Impulse\Impulse;
use ZiraPHP\Router\Attribute\Get;

final class UserController
{
    public function __construct(private readonly Impulse $impulse)
    {
    }

    #[Get('/users/{id:\d+}')]
    public function show(ServerRequestInterface $request, int $id): ResponseInterface
    {
        return $this->impulse->render($request, 'Users/Show', [
            'user' => $this->users->find($id),
            'posts' => fn () => $this->posts->forUser($id), // called only when rendering
        ]);
    }
}
```

`render()` builds the page object:

```json
{ "component": "Users/Show", "props": { "user": { ... } }, "url": "/users/5" }
```

- **First visit:** a full HTML document, with the page object in the mount
  element's `data-page` attribute (HTML-escaped).
- **Client visits:** requests with `X-Zira-Impulse: true` get the page object
  as JSON, with `X-Zira-Impulse: true` on the response.

Both carry `Vary: X-Zira-Impulse`, so caches keep the two apart. Optional
`$status` and `$headers` arguments set the status code and extra headers.

### Shared props

Props that every page needs, such as the signed-in user:

```php
$impulse->share('appName', 'Acme');
$impulse->share('auth', fn (ServerRequestInterface $request) => $request->getAttribute('user'));
$impulse->share(new AuthProps()); // implements SharedPropsInterface
```

You can also list `SharedPropsInterface` classes in the `shared` setting; they
are built from the container. Props passed to `render()` override shared props
with the same name. Props that are closures are called with the request.

### Leaving the app

```php
return $this->impulse->location($request, '/login');
```

A client visit gets `409 Conflict` with an `X-Zira-Location: /login` header,
which makes the client do a full page load of that URL. Other requests get an
ordinary `302` redirect. Middleware that stops a request, such as an
authentication check, should answer this way.

## The Vue client

```js
// resources/js/app.js
import { createZiraApp } from '../../vendor/ziraphp/impulse/resources/js/index.js';

const pages = import.meta.glob('./Pages/**/*.vue');

createZiraApp({
    resolve: (name) => pages[`./Pages/${name}.vue`](),
    setup: (app) => { /* app.use(plugins) */ },
    onPage: (page, { initial }) => { /* after each page is shown */ },
});
```

Each page component receives its props:

```vue
<!-- resources/js/Pages/Users/Show.vue -->
<template>
  <h1>{{ user.name }}</h1>
  <ZiraLink href="/users">All users</ZiraLink>
</template>

<script setup>
defineProps({ user: Object });
</script>
```

| Export | |
| --- | --- |
| `createZiraApp(options)` | Mounts the app. Options: `resolve` (required), `id` (default `zira-app`), `setup`, `onPage`. Resolves to `{ app, visit, page }`. |
| `ZiraLink` | Registered globally. `<a>` that visits its `href` without a reload; `replace` and `preserve-scroll` props. Modifier clicks, `target`, `download` and links to other sites behave normally. |
| `useZiraPage()` | The current page object as a ref. |
| `useZiraVisit()` | `visit(url, { replace, preserveScroll })`, for navigating from code. |

Back and forward restore pages from history without a request. When a visit
gets something other than a page (an error, a plain HTML response), the
client falls back to a full page load of that URL.

A Vite configuration that builds one predictable file for the root view:

```js
// vite.config.js
import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
  plugins: [vue()],
  publicDir: false,
  base: '/build/',
  build: {
    outDir: 'public/build',
    rollupOptions: {
      input: 'resources/js/app.js',
      output: { entryFileNames: 'assets/app.js', assetFileNames: 'assets/[name][extname]' },
    },
  },
});
```

## Configuration

`config/impulse.php`:

```php
return [
    'template' => null,                   // a Twig template for the first visit; see below
    'root_id' => 'zira-app',              // the element the Vue app mounts on
    'title' => 'My app',                  // these apply when there is no template
    'lang' => 'en',
    'scripts' => ['/build/assets/app.js'],
    'styles' => ['/build/assets/app.css'],
    'head' => '',                         // trusted HTML added to <head>
    'version' => null,                    // asset version, added as ?v=...
    'version_file' => 'public/build/assets/app.js', // or: this file's modification time is the version
    'shared' => [],                       // SharedPropsInterface classes
];
```

Relative paths are relative to the application's base path.

### Your own root template

With [`ziraphp/templating`](https://github.com/Subu-07/ziraphp-templating)
installed, set `template` to render the first visit from Twig. The template
receives `page` (the page object as an array), `page_payload` (the page as
HTML-safe JSON), `asset_version` and `root_id`:

```twig
{# templates/app.html.twig #}
<!DOCTYPE html>
<html lang="en">
<head>
    <title>{{ page.props.title ?? 'My app' }}</title>
    <link href="/build/assets/app.css?v={{ asset_version|e('url') }}" rel="stylesheet">
    <script type="module" src="/build/assets/app.js?v={{ asset_version|e('url') }}"></script>
</head>
<body>
    <div id="{{ root_id }}" data-page="{{ page_payload|e('html_attr') }}"></div>
</body>
</html>
```

Any other renderer can implement `RootView\RootViewInterface`; bind it in the
container.

## License

MIT. See [LICENSE](LICENSE).
