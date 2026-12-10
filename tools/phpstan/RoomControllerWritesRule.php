<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A room's controllers don't write: every change goes through one of the room's actions, which
 * checks the policy, validates and sends the push, so the web and an assistant (MCP) do the
 * same thing. Matched by method name, so it is a tripwire rather than a proof.
 *
 * @implements Rule<Node\Expr>
 */
final class RoomControllerWritesRule implements Rule
{
    private const WRITES = [
        'save', 'update', 'delete', 'forceDelete', 'restore', 'create', 'forceCreate', 'insert',
        'insertOrIgnore', 'upsert', 'increment', 'decrement', 'touch', 'attach', 'detach', 'sync',
        'updateOrCreate', 'firstOrCreate', 'updateOrInsert', 'transaction',
    ];

    public function getNodeType(): string
    {
        return Node\Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof MethodCall && ! $node instanceof NullsafeMethodCall && ! $node instanceof StaticCall) {
            return [];
        }

        if (! $node->name instanceof Identifier || ! in_array($node->name->toString(), self::WRITES, true)) {
            return [];
        }

        if (preg_match('#/app/MiniApps/([^/]+)/Controllers/#', $scope->getFile()) !== 1) {
            return [];
        }

        return [
            RuleErrorBuilder::message("A room controller writes ({$node->name->toString()}()): move it into one of the room's actions, so an assistant's tool can call it too.")
                ->identifier('ghar.controllerWrites')
                ->build(),
        ];
    }
}
