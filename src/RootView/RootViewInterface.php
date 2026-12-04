<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\RootView;

use ZiraPHP\Impulse\Page;

/**
 * Renders the HTML document for the first visit. The document must contain
 * the mount element with the page object in its data-page attribute:
 *
 *     <div id="zira-app" data-page="{page JSON, HTML-escaped}"></div>
 */
interface RootViewInterface
{
    /** @param string|null $version The asset version, for cache-busting script and style URLs. */
    public function render(Page $page, ?string $version): string;
}
