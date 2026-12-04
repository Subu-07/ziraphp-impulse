<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\RootView;

use ZiraPHP\Impulse\Page;
use ZiraPHP\Templating\TemplateRendererInterface;

/**
 * Renders the first visit with your own template (needs ziraphp/templating).
 * The template receives:
 *
 *     page           the page object as an array
 *     page_payload   the page as HTML-safe JSON, for the data-page attribute
 *     asset_version  the asset version, or an empty string
 *     root_id        the id of the mount element
 *
 * A minimal templates/app.html.twig:
 *
 *     <!DOCTYPE html>
 *     <html lang="en">
 *     <head>
 *         <script type="module" src="/build/assets/app.js?v={{ asset_version|e('url') }}"></script>
 *     </head>
 *     <body>
 *         <div id="{{ root_id }}" data-page="{{ page_payload|e('html_attr') }}"></div>
 *     </body>
 *     </html>
 */
final class TwigRootView implements RootViewInterface
{
    public function __construct(
        private readonly TemplateRendererInterface $renderer,
        private readonly string $template,
        private readonly string $rootId = 'zira-app',
    ) {
    }

    public function render(Page $page, ?string $version): string
    {
        return $this->renderer->render($this->template, [
            'page' => $page->toArray(),
            'page_payload' => $page->toJson(Page::HTML_SAFE),
            'asset_version' => $version ?? '',
            'root_id' => $this->rootId,
        ]);
    }
}
