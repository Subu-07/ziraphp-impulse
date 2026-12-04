<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse\Tests\Fixtures;

use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\Impulse\SharedPropsInterface;

final class UserProps implements SharedPropsInterface
{
    /** @return array<string, mixed> */
    public function props(ServerRequestInterface $request): array
    {
        return ['user' => ['name' => 'Ada'], 'path' => $request->getUri()->getPath()];
    }
}
