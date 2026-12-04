<?php

declare(strict_types=1);

namespace ZiraPHP\Impulse;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Props added to every page, such as the signed-in user. List the class in
 * the "shared" configuration, or pass an instance to Impulse::share().
 */
interface SharedPropsInterface
{
    /** @return array<string, mixed> */
    public function props(ServerRequestInterface $request): array;
}
