<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\Tests\Fixtures;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\Core\Http\Responder;

final class Requests
{
    public static function get(string $uri, bool $impulse = false): ServerRequestInterface
    {
        $request = (new Psr17Factory())->createServerRequest('GET', $uri);

        return $impulse ? $request->withHeader('X-Zira-Impulse', 'true') : $request;
    }

    public static function responder(): Responder
    {
        $factory = new Psr17Factory();

        return new Responder($factory, $factory);
    }
}
