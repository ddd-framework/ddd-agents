<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentToolCallFork;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Infrastructure\Libs\Config;
use DDD\Symfony\Commands\Agents\AgentExecuteToolCallCommand;
use DDD\Tests\Agents\Support\UnitTestCase;
use LogicException;
use ReflectionProperty;

/**
 * The module ships the command a child runs (`app:agent:execute-tool-call`): a tool call runs in a process of its
 * own BY DEFAULT with the project's `bin/console` where that file exists, or with the script the application names in
 * `config/app/AI/agentToolCallChildProcess.php` (`null` or `false` = off); a file that names no command gets the
 * module's. An application's file replaces the module's file whole, so the tests that are
 * about such a file register a real application config root holding it (searched before the module's root).
 */
class AgentToolCallForkJoinServiceChildProcessCommandTest extends UnitTestCase
{
    /** @var string The config file of the application, below its config root */
    public const string APPLICATION_CONFIG_FILE_BELOW_ROOT = 'AI/agentToolCallChildProcess.php';

    /** @var array<string, mixed>|null the config values read so far, restored after every test */
    protected ?array $configTreeBefore = null;

    /** @var string[] the application config roots before the test, restored after it */
    protected array $applicationConfigRootsBefore = [];

    /** @var string[] the project directories a test created; removed after it */
    protected array $projectDirectories = [];

    /** @var string|null the application config root a test created; removed after it */
    protected ?string $applicationConfigRoot = null;

    protected function setUp(): void
    {
        parent::setUp();
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $this->configTreeBefore = $configTree->isInitialized() ? $configTree->getValue() : null;
        $this->applicationConfigRootsBefore = (new ReflectionProperty(Config::class, 'appRootDirectories'))->getValue();
    }

    protected function tearDown(): void
    {
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $configTree->setValue(null, $this->configTreeBefore ?? []);
        (new ReflectionProperty(Config::class, 'appRootDirectories'))->setValue(null, $this->applicationConfigRootsBefore);
        foreach ($this->projectDirectories as $projectDirectory) {
            @unlink($projectDirectory . '/bin/console');
            @rmdir($projectDirectory . '/bin');
            @rmdir($projectDirectory);
        }
        $this->projectDirectories = [];
        if ($this->applicationConfigRoot !== null) {
            @unlink($this->applicationConfigRoot . '/' . self::APPLICATION_CONFIG_FILE_BELOW_ROOT);
            @rmdir($this->applicationConfigRoot . '/AI');
            @rmdir($this->applicationConfigRoot);
            $this->applicationConfigRoot = null;
        }
        parent::tearDown();
    }

    public function testThePackageForksWithTheProjectsBinConsoleWhereItExists(): void
    {
        // the package's own file (the suite's kernel switches the children off)
        $this->declareChildProcessCommandOfTheApplication(require dirname(__DIR__, 5) . '/config/app/AI/agentToolCallChildProcess.php');
        $projectDirectory = $this->createProjectDirectory(withBinConsole: true);
        $agentToolCallForkJoinService = new AgentToolCallForkJoinServiceInProjectDouble($projectDirectory);

        self::assertSame('bin/console', $agentToolCallForkJoinService->getChildProcessConsoleScript());
        self::assertSame('app:agent:execute-tool-call', $agentToolCallForkJoinService->getChildProcessCommandName());
        self::assertSame($projectDirectory . '/bin/console', $agentToolCallForkJoinService->findChildProcessConsoleScriptPath());
        self::assertTrue($agentToolCallForkJoinService->canStartChildProcesses());
        self::assertFalse($agentToolCallForkJoinService->isForkingSwitchedOffByConfig());
    }

    public function testWithoutTheScriptFileNothingForksAndStartingChildrenIsRefused(): void
    {
        // the package's own file (the suite's kernel switches the children off)
        $this->declareChildProcessCommandOfTheApplication(require dirname(__DIR__, 5) . '/config/app/AI/agentToolCallChildProcess.php');
        $agentToolCallForkJoinService = new AgentToolCallForkJoinServiceInProjectDouble($this->createProjectDirectory(withBinConsole: false));
        /** @var AIConversation $conversation */
        $conversation = self::instantiateWithoutConstructor(AIConversation::class);

        self::assertTrue($agentToolCallForkJoinService->isChildProcessCommandDeclared(), 'the default script is declared');
        self::assertFalse($agentToolCallForkJoinService->canStartChildProcesses(), 'but its file is missing');
        self::assertSame([], $agentToolCallForkJoinService->selectForkableToolCalls([new ToolCall(), new ToolCall()], $conversation));
        $this->expectException(LogicException::class);
        $agentToolCallForkJoinService->startChildren(new AgentToolCallFork(), $conversation);
    }

    public function testAnApplicationFileWithoutTheKeyGetsTheDefaultScript(): void
    {
        $this->writeConfigFileOfTheApplication(['commandName' => 'shop:agent:execute-tool-call']);
        $agentToolCallForkJoinService = new AgentToolCallForkJoinServiceInProjectDouble($this->createProjectDirectory(withBinConsole: true));

        self::assertSame(AgentToolCallForkJoinService::DEFAULT_CONSOLE_SCRIPT, $agentToolCallForkJoinService->getChildProcessConsoleScript());
        self::assertTrue($agentToolCallForkJoinService->canStartChildProcesses());
    }

    public function testFalseSwitchesTheChildProcessesOff(): void
    {
        $this->writeConfigFileOfTheApplication(['consoleScript' => false]);
        $agentToolCallForkJoinService = new AgentToolCallForkJoinServiceInProjectDouble($this->createProjectDirectory(withBinConsole: true));

        self::assertTrue($agentToolCallForkJoinService->isForkingSwitchedOffByConfig());
        self::assertFalse($agentToolCallForkJoinService->canStartChildProcesses());
    }

    public function testTheCommandOfTheApplicationIsReadFromItsConfigFile(): void
    {
        $this->declareChildProcessCommandOfTheApplication(['consoleScript' => '/bin/console-of-the-shop', 'commandName' => ' shop:agent:execute-tool-call ']);
        /** @var AgentToolCallForkJoinService $agentToolCallForkJoinService */
        $agentToolCallForkJoinService = self::instantiateWithoutConstructor(AgentToolCallForkJoinService::class);

        self::assertSame('bin/console-of-the-shop', $agentToolCallForkJoinService->getChildProcessConsoleScript());
        self::assertSame('shop:agent:execute-tool-call', $agentToolCallForkJoinService->getChildProcessCommandName());
        self::assertTrue($agentToolCallForkJoinService->isChildProcessCommandDeclared());
    }

    public function testAnApplicationFileWithoutACommandGetsTheModulesCommandFromTheCode(): void
    {
        $this->writeConfigFileOfTheApplication(['consoleScript' => 'bin/console-of-the-shop']);
        /** @var AgentToolCallForkJoinService $agentToolCallForkJoinService */
        $agentToolCallForkJoinService = self::instantiateWithoutConstructor(AgentToolCallForkJoinService::class);

        self::assertSame('bin/console-of-the-shop', $agentToolCallForkJoinService->getChildProcessConsoleScript(), 'the application\'s file is the one read');
        self::assertNull(Config::get(AgentToolCallForkJoinService::CHILD_PROCESS_CONFIG_NAME . '.commandName'), 'the application\'s file names no command');
        self::assertSame(AgentToolCallForkJoinService::DEFAULT_CHILD_PROCESS_COMMAND_NAME, $agentToolCallForkJoinService->getChildProcessCommandName());
        self::assertTrue($agentToolCallForkJoinService->isChildProcessCommandDeclared());
    }

    public function testAnApplicationFileWithANullCommandGetsTheModulesCommandToo(): void
    {
        $this->writeConfigFileOfTheApplication(['consoleScript' => 'bin/console-of-the-shop', 'commandName' => null]);
        /** @var AgentToolCallForkJoinService $agentToolCallForkJoinService */
        $agentToolCallForkJoinService = self::instantiateWithoutConstructor(AgentToolCallForkJoinService::class);

        self::assertSame(AgentToolCallForkJoinService::DEFAULT_CHILD_PROCESS_COMMAND_NAME, $agentToolCallForkJoinService->getChildProcessCommandName());
        self::assertTrue($agentToolCallForkJoinService->isChildProcessCommandDeclared());
    }

    public function testAnApplicationThatDeclaresNoConsoleScriptForksNothing(): void
    {
        $this->writeConfigFileOfTheApplication(['consoleScript' => null, 'commandName' => 'shop:agent:execute-tool-call']);
        /** @var AgentToolCallForkJoinService $agentToolCallForkJoinService */
        $agentToolCallForkJoinService = self::instantiateWithoutConstructor(AgentToolCallForkJoinService::class);

        self::assertFalse($agentToolCallForkJoinService->isChildProcessCommandDeclared());
    }

    public function testTheDefaultIsTheNameOfTheModulesCommand(): void
    {
        self::assertSame(AgentToolCallForkJoinService::DEFAULT_CHILD_PROCESS_COMMAND_NAME, (new AgentExecuteToolCallCommand())->getName());
    }

    /** A fresh project directory, with an empty `bin/console` when asked; removed after the test */
    protected function createProjectDirectory(bool $withBinConsole): string
    {
        $projectDirectory = sys_get_temp_dir() . '/agent-tool-call-child-project-' . bin2hex(random_bytes(6));
        mkdir($projectDirectory . '/bin', 0777, true);
        if ($withBinConsole) {
            file_put_contents($projectDirectory . '/bin/console', "<?php\n");
        }
        $this->projectDirectories[] = $projectDirectory;
        return $projectDirectory;
    }

    /**
     * Writes the application's config file into a fresh application config root, registers the root (application
     * roots are searched before module roots, a newer one first) and drops the values already read, so the next
     * {@see Config::get()} searches the roots and reads exactly this file. A key the file lacks then stays a miss.
     *
     * @param array<string, string|bool|null> $configValuesOfTheApplication
     */
    protected function writeConfigFileOfTheApplication(array $configValuesOfTheApplication): void
    {
        $this->applicationConfigRoot = sys_get_temp_dir() . '/agent-tool-call-child-config-' . bin2hex(random_bytes(6));
        mkdir($this->applicationConfigRoot . '/AI', 0777, true);
        file_put_contents(
            $this->applicationConfigRoot . '/' . self::APPLICATION_CONFIG_FILE_BELOW_ROOT,
            "<?php\n\nreturn " . var_export($configValuesOfTheApplication, true) . ";\n"
        );
        Config::addConfigDirectory($this->applicationConfigRoot);
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $configValues = $configTree->isInitialized() ? $configTree->getValue() : [];
        unset($configValues['AI']['agentToolCallChildProcess']);
        $configTree->setValue(null, $configValues);
    }

    /**
     * Writes the application's declaration where {@see Config::get()} reads it first: the values it has already read.
     *
     * @param array<string, string|bool|null> $childProcessCommandOfTheApplication
     */
    protected function declareChildProcessCommandOfTheApplication(array $childProcessCommandOfTheApplication): void
    {
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $configValues = $configTree->isInitialized() ? $configTree->getValue() : [];
        $configValues['AI']['agentToolCallChildProcess'] = $childProcessCommandOfTheApplication;
        $configTree->setValue(null, $configValues);
    }
}
