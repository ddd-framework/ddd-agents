<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Contract;

use DDD\Tests\Agents\Support\AgentPackageSourceRoots;
use DDD\Tests\Agents\Support\UnitTestCase;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * No class of the package passes a call result, a `new`, a `clone` or any other expression to `add()`, `remove()`,
 * `replace()` or `addChildren()`.
 *
 * Core's `ObjectSet` takes its elements by reference: an expression that is no variable raises "Only variables should
 * be passed by reference" — a notice in production, an exception in a debug kernel (a Slack post with files failed
 * that way in development only). The element goes into a variable first; a spread of an array is fine.
 *
 * Calls on a chained call (a JSON update builder: `->jsonUpdate(…)->remove(…)`) are no set and are not read; the
 * receivers in {@see RECEIVERS_THAT_ARE_NO_OBJECT_SET} are named exceptions.
 */
class ObjectSetElementsArePassedAsVariablesTest extends UnitTestCase
{
    /** @var string[] The methods of a set that take their elements by reference */
    public const array BY_REFERENCE_METHOD_NAMES = ['add', 'remove', 'replace', 'addChildren'];

    /** @var string[] `<relative path>: <receiver>` of calls whose receiver is no ObjectSet (a header bag) */
    public const array RECEIVERS_THAT_ARE_NO_OBJECT_SET = [
        'Presentation/Mcp/Services/MCPToolExecutorService.php: $dtoRequest->headers',
    ];

    public function testNoPackageClassPassesAnExpressionThatIsNoVariableToASetThatTakesItsElementsByReference(): void
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $nodeFinder = new NodeFinder();
        $callsWithExpressions = [];
        foreach (AgentPackageSourceRoots::findPhpFiles() as $relativePath => $absolutePath) {
            $sourceCode = (string)file_get_contents($absolutePath);
            $syntaxTree = $parser->parse($sourceCode) ?? [];
            /** @var Node\Expr\MethodCall[] $methodCalls */
            $methodCalls = $nodeFinder->find($syntaxTree, static fn (Node $node): bool => ($node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\NullsafeMethodCall)
                && $node->name instanceof Node\Identifier
                && in_array($node->name->toString(), self::BY_REFERENCE_METHOD_NAMES, true)
                && !$node->var instanceof Node\Expr\MethodCall
                && !$node->var instanceof Node\Expr\StaticCall);
            foreach ($methodCalls as $methodCall) {
                $receiver = substr($sourceCode, $methodCall->var->getStartFilePos(), $methodCall->var->getEndFilePos() - $methodCall->var->getStartFilePos() + 1);
                if (in_array($relativePath . ': ' . $receiver, self::RECEIVERS_THAT_ARE_NO_OBJECT_SET, true)) {
                    continue;
                }
                foreach ($methodCall->args as $argument) {
                    if (!$argument instanceof Node\Arg || $argument->unpack || static::isPassableByReference($argument->value)) {
                        continue;
                    }
                    $callsWithExpressions[] = $relativePath . ':' . $methodCall->getStartLine() . ' ' . $receiver . '->' . $methodCall->name->toString() . '()';
                }
            }
        }

        self::assertSame([], $callsWithExpressions, 'put the element into a variable first: ObjectSet::add() and its siblings take their elements by reference');
    }

    public function testACallResultPassedToAddIsFoundAndAVariableIsNot(): void
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $syntaxTree = $parser->parse('<?php $set->add(Foo::create()); $element = Foo::create(); $set->add($element); $set->add(...$other->getElements());') ?? [];
        /** @var Node\Expr\MethodCall[] $methodCalls */
        $methodCalls = (new NodeFinder())->findInstanceOf($syntaxTree, Node\Expr\MethodCall::class);
        $passableArguments = [];
        foreach ($methodCalls as $methodCall) {
            if ($methodCall->name instanceof Node\Identifier && $methodCall->name->toString() === 'add') {
                $argument = $methodCall->args[0];
                $passableArguments[] = $argument instanceof Node\Arg && ($argument->unpack || static::isPassableByReference($argument->value));
            }
        }
        self::assertSame([false, true, true], $passableArguments);
    }

    protected static function isPassableByReference(Node\Expr $expression): bool
    {
        return $expression instanceof Node\Expr\Variable
            || $expression instanceof Node\Expr\ArrayDimFetch
            || $expression instanceof Node\Expr\PropertyFetch
            || $expression instanceof Node\Expr\NullsafePropertyFetch
            || $expression instanceof Node\Expr\StaticPropertyFetch;
    }
}
