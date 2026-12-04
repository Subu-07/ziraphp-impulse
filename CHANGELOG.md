# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-12-05

### Added

- `Impulse::render()`: render a Vue page component with props, as a full HTML
  document on the first visit and as JSON on client visits
  (`X-Zira-Impulse: true`).
- Shared props (values, closures and `SharedPropsInterface` classes), props
  that are closures evaluated per request, and `Impulse::location()` for full
  page loads (`409` with `X-Zira-Location`).
- `HtmlRootView`, plus `TwigRootView` for your own Twig template
  (with `ziraphp/templating`), and asset versioning.
- `ImpulseServiceProvider`, configured from `config/impulse.php`.
- The Vue client in `resources/js/index.js`: `createZiraApp()`, `<ZiraLink>`,
  `useZiraPage()` and `useZiraVisit()`, with history support.

[0.1.0]: https://github.com/Subu-07/ziraphp-impulse/releases/tag/v0.1.0
