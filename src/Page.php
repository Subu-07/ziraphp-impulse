<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse;

use JsonException;
use JsonSerializable;
use stdClass;
use ZiraPHP\Impulse\Exception\ImpulseException;

/**
 * The page object sent to the browser: which Vue component to show, its
 * props, and the URL to show in the address bar.
 */
final class Page implements JsonSerializable
{
    /** Escapes <, >, &, ' and " so the JSON is safe inside HTML. */
    public const HTML_SAFE = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    /** @param array<string, mixed> $props */
    public function __construct(
        public readonly string $component,
        public readonly array $props,
        public readonly string $url,
    ) {
    }

    /** @return array{component: string, props: array<string, mixed>, url: string} */
    public function toArray(): array
    {
        return ['component' => $this->component, 'props' => $this->props, 'url' => $this->url];
    }

    /**
     * Like toArray(), but empty props become an object so they encode as {}.
     *
     * @return array{component: string, props: array<string, mixed>|stdClass, url: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'component' => $this->component,
            'props' => $this->props === [] ? new stdClass() : $this->props,
            'url' => $this->url,
        ];
    }

    /**
     * @param int $flags Extra json_encode() flags, such as Page::HTML_SAFE.
     * @throws ImpulseException When a prop cannot be encoded as JSON.
     */
    public function toJson(int $flags = 0): string
    {
        try {
            $flags |= JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

            // JSON_THROW_ON_ERROR means json_encode() never returns false here.
            return (string) json_encode($this->jsonSerialize(), $flags);
        } catch (JsonException $exception) {
            throw new ImpulseException(sprintf(
                'The props of page "%s" cannot be encoded as JSON: %s',
                $this->component,
                $exception->getMessage(),
            ), 0, $exception);
        }
    }
}
