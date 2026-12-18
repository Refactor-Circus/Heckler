<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Keystone\Mcp\Server;

#[Name('Heckler')]
#[Version('1.0.0')]
#[Instructions(
    'Product feedback. Log what the signed-in user says about the product (a bug, an idea, a question, praise) once per distinct '.
    'problem, and tell them the reference it was logged as; it is a receipt, not a fix. They can ask for its status by that reference '.
    'at any time. Never invent details they did not give, and leave out passwords, card numbers and other secrets.',
)]
final class HecklerServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [];

    /**
     * @var array<int, class-string<Tool>|Tool>
     */
    protected array $tools = self::TOOLS;
}
