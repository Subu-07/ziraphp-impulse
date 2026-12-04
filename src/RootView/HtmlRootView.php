<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\RootView;

use ZiraPHP\Impulse\Page;

/**
 * A complete HTML document without a template engine:
 *
 *     new HtmlRootView(
 *         title: 'My app',
 *         scripts: ['/build/assets/app.js'],
 *         styles: ['/build/assets/app.css'],
 *     );
 *
 * Scripts load as ES modules. Relative URLs get "?v=<version>" when the asset
 * version is known. $head is trusted HTML added to the end of <head>.
 */
final class HtmlRootView implements RootViewInterface
{
    /**
     * @param list<string> $scripts
     * @param list<string> $styles
     */
    public function __construct(
        private readonly string $title = '',
        private readonly array $scripts = [],
        private readonly array $styles = [],
        private readonly string $rootId = 'zira-app',
        private readonly string $lang = 'en',
        private readonly string $head = '',
    ) {
    }

    public function render(Page $page, ?string $version): string
    {
        $head = [
            '<meta charset="UTF-8">',
            '<meta name="viewport" content="width=device-width, initial-scale=1">',
            '<title>' . self::escape($this->title) . '</title>',
        ];
        foreach ($this->styles as $href) {
            $head[] = '<link rel="stylesheet" href="' . self::escape(self::versioned($href, $version)) . '">';
        }
        foreach ($this->scripts as $src) {
            $head[] = '<script type="module" src="' . self::escape(self::versioned($src, $version)) . '"></script>';
        }
        if ($this->head !== '') {
            $head[] = $this->head;
        }

        return '<!DOCTYPE html>' . "\n"
            . '<html lang="' . self::escape($this->lang) . '">' . "\n"
            . "<head>\n    " . implode("\n    ", $head) . "\n</head>\n"
            . "<body>\n"
            . '    <div id="' . self::escape($this->rootId) . '" data-page="'
            . self::escape($page->toJson(Page::HTML_SAFE)) . '"></div>' . "\n"
            . "</body>\n</html>\n";
    }

    private static function versioned(string $url, ?string $version): string
    {
        if ($version === null || $version === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $url) === 1) {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . 'v=' . rawurlencode($version);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
