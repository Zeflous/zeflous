<?php

declare(strict_types=1);

namespace Zef\Test;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\ApplicationBootstrapper;
use Zef\Framework\CacheStorageWiring;
use Zef\Framework\Config\Cache\ConfigCache;
use Zef\Framework\Config\ConfigException;
use Zef\Framework\Config\Loader\DirectoryInventory;
use Zef\Framework\Config\Merge\EnvSource;
use Zef\Framework\Config\Routing\RoutingRuntime;
use Zef\Framework\Container\Aot\ContainerAotCache;
use Zef\Framework\Database\UnitOfWork;
use Zef\Framework\DatabaseWiring;
use Zef\Framework\EventOutboxWiring;
use Zef\Framework\EventStorageWiring;
use Zef\Framework\FrameworkDefaults;
use Zef\Framework\Health\HealthChecker;
use Zef\Framework\Http\BodyParserMiddleware;
use Zef\Framework\Http\CompressionMiddleware;
use Zef\Framework\Http\HttpException;
use Zef\Framework\Http\Response;
use Zef\Framework\Http\ServerRequest;
use Zef\Framework\Http\SessionMiddleware;
use Zef\Framework\Http\TimingMiddleware;
use Zef\Framework\Http\Uri;
use Zef\Framework\Middleware\AuthFactory;
use Zef\Framework\Middleware\BodyParserFactory;
use Zef\Framework\Middleware\CompressionFactory;
use Zef\Framework\Middleware\CorrelationFactory;
use Zef\Framework\Middleware\CorrelationMiddleware;
use Zef\Framework\Middleware\CsrfFactory;
use Zef\Framework\Middleware\DebugToolbarFactory;
use Zef\Framework\Middleware\DebugToolbarMiddleware;
use Zef\Framework\Middleware\ErrorMappingFactory;
use Zef\Framework\Middleware\ErrorMappingMiddleware;
use Zef\Framework\Middleware\MetricsFactory;
use Zef\Framework\Middleware\MetricsMiddleware;
use Zef\Framework\Middleware\ProcessErrorBoundary;
use Zef\Framework\Middleware\ProcessErrorBoundaryFactory;
use Zef\Framework\Middleware\RateLimitFactory;
use Zef\Framework\Middleware\SecurityHeadersFactory;
use Zef\Framework\Middleware\SessionFactory;
use Zef\Framework\Middleware\SlowRequestFactory;
use Zef\Framework\Middleware\TimingFactory;
use Zef\Framework\Middleware\TracingFactory;
use Zef\Framework\Storage\StorageLane;
use Zef\Framework\Telemetry\CounterMeter;
use Zef\Framework\Telemetry\NoopSpan;
use Zef\Framework\Telemetry\Tracer;
use Zef\Framework\TempStorageWiring;
use Zef\Framework\UploadsStorageWiring;
use Zef\Framework\ViewWiring;
use Zef\Test\Support\Container\Announcer;
use Zef\Test\Support\Http\FixedResponseHandler;
use Zef\Test\Support\Middleware\MiddlewareTrace;

/**
 * The one-call boot, end to end from real configuration files.
 *
 * Every test in this file boots through the same door the shipped
 * application profile uses: a directory of PHP files read through the
 * configuration layer's own loaders, laid over the framework's code-declared
 * defaults, validated and cached by the configuration bootstrapper, and
 * installed into the container -- never an in-memory array in the place of
 * a file.
 *
 * @internal
 */
#[CoversClass(ApplicationBootstrapper::class)]
#[CoversClass(BodyParserFactory::class)]
#[CoversClass(CacheStorageWiring::class)]
#[CoversClass(DirectoryInventory::class)]
#[CoversClass(FrameworkDefaults::class)]
final class ApplicationBootstrapperTest extends TestCase
{
    private const string SHIPPED_CONFIGS = __DIR__ . '/../app/configs';

    private const string FIXTURE_CONFIGS = __DIR__ . '/Kernel/fixtures/configs';

    private const string SCAN_CONFIGS = __DIR__ . '/Kernel/fixtures/scan';

    private ?string $temporaryRoot = null;

    #[Override]
    protected function tearDown(): void
    {
        if ($this->temporaryRoot !== null && is_dir($this->temporaryRoot)) {
            $this->remove($this->temporaryRoot);
        }

        $this->temporaryRoot = null;
    }

    public function testBootsTheShippedApplicationProfile(): void
    {
        $kernel = new ApplicationBootstrapper()->boot(self::SHIPPED_CONFIGS);

        self::assertSame(
            [],
            $kernel->config()->get('services'),
            "the host's declaration surface is empty and stays the host's own",
        );
        self::assertSame(
            [
                'http.errors' => [
                    'factory' => ErrorMappingFactory::class . '::fromConfig',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                        ['service' => 'observability.meter'],
                    ],
                ],
                'http.errors.process_boundary' => [
                    'factory' => ProcessErrorBoundaryFactory::class . '::fromConfig',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                        ['service' => 'observability.meter'],
                    ],
                ],
                'http.debug_toolbar' => [
                    'factory' => DebugToolbarFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'http.compression' => [
                    'factory' => CompressionFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'http.body_parser' => [
                    'factory' => BodyParserFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'http.session' => [
                    'factory' => SessionFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'security.headers' => [
                    'factory' => SecurityHeadersFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'security.rate_limit' => [
                    'factory' => RateLimitFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'security.csrf' => [
                    'factory' => CsrfFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'security.auth' => [
                    'factory' => AuthFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'observability.timing' => [
                    'factory' => TimingFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'observability.tracing' => [
                    'factory' => TracingFactory::class . '::fromConfig',
                    'arguments' => [['service' => FrameworkDefaults::CONFIG_SERVICE]],
                ],
                'observability.correlation' => [
                    'factory' => CorrelationFactory::class . '::fromConfig',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                        ['service' => 'observability.tracing'],
                    ],
                ],
                'observability.meter' => [
                    'factory' => MetricsFactory::class . '::meter',
                    'arguments' => [],
                ],
                'observability.health' => [
                    'class' => HealthChecker::class,
                ],
                'observability.metrics' => [
                    'factory' => MetricsFactory::class . '::fromConfig',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                        ['service' => 'observability.meter'],
                        ['service' => 'observability.health'],
                    ],
                ],
                'observability.slow_request' => [
                    'factory' => SlowRequestFactory::class . '::fromConfig',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                    ],
                ],
                'events.deferred.store' => [
                    'factory' => EventStorageWiring::class . '::store',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                    ],
                    'lifetime' => 'transient',
                ],
                'events.outbox.store' => [
                    'factory' => EventOutboxWiring::class . '::store',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                    ],
                    'lifetime' => 'transient',
                ],
                'uploads.store' => [
                    'factory' => UploadsStorageWiring::class . '::store',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                    ],
                    'lifetime' => 'transient',
                ],
                'temp.store' => [
                    'factory' => TempStorageWiring::class . '::store',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                    ],
                    'lifetime' => 'transient',
                ],
                'views.engine' => [
                    'factory' => ViewWiring::class . '::engine',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                    ],
                    'lifetime' => 'transient',
                ],
                'database.connection' => [
                    'factory' => DatabaseWiring::class . '::connection',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                        ['service' => 'observability.meter'],
                    ],
                    'lazy' => true,
                ],
                'database.transactions' => [
                    'factory' => DatabaseWiring::class . '::transactions',
                    'arguments' => [
                        ['service' => 'database.connection'],
                    ],
                ],
                'database.ambient' => [
                    'factory' => DatabaseWiring::class . '::ambient',
                    'arguments' => [
                        ['service' => 'database.transactions'],
                    ],
                    'lifetime' => 'transient',
                ],
                'database.schema' => [
                    'factory' => DatabaseWiring::class . '::schema',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                        ['service' => 'database.connection'],
                    ],
                    'lazy' => true,
                ],
                'database.unit_of_work' => [
                    'class' => UnitOfWork::class,
                    'lifetime' => 'transient',
                ],
                'database.migrator' => [
                    'factory' => DatabaseWiring::class . '::migrator',
                    'arguments' => [
                        ['service' => FrameworkDefaults::CONFIG_SERVICE],
                        ['service' => 'observability.meter'],
                    ],
                    'lazy' => true,
                ],
            ],
            $kernel->config()->get('framework.services'),
            "the default layer carries the framework's own registrations in its reserved namespace",
        );
        self::assertSame([
            'stack' => [
                ['service' => 'http.errors', 'priority' => 1000],
                ['service' => 'http.debug_toolbar', 'priority' => 900],
            ],
        ], $kernel->config()->get('middleware'));
        self::assertInstanceOf(ErrorMappingMiddleware::class, $kernel->container()->get('http.errors'));
        self::assertInstanceOf(DebugToolbarMiddleware::class, $kernel->container()->get('http.debug_toolbar'));
        self::assertTrue($kernel->container()->has('http.compression'));
        self::assertInstanceOf(
            CompressionMiddleware::class,
            $kernel->container()->get('http.compression'),
            'the compression family resolves through the container ahead of the stack membership',
        );
        self::assertTrue($kernel->container()->has('http.body_parser'));
        self::assertInstanceOf(
            BodyParserMiddleware::class,
            $kernel->container()->get('http.body_parser'),
            'the body-parser family resolves through the container ahead of the stack membership',
        );
        self::assertTrue($kernel->container()->has('http.session'));
        self::assertInstanceOf(
            SessionMiddleware::class,
            $kernel->container()->get('http.session'),
            'the session family resolves through the container ahead of the stack membership',
        );
        self::assertSame([], $kernel->config()->get('routes'));
        self::assertTrue($kernel->container()->has('security.headers'));
        self::assertTrue($kernel->container()->has('observability.timing'));
        self::assertInstanceOf(
            TimingMiddleware::class,
            $kernel->container()->get('observability.timing'),
            'the timing family resolves through the container the stack membership triggers',
        );
        self::assertTrue($kernel->container()->has('observability.tracing'));
        self::assertInstanceOf(
            Tracer::class,
            $kernel->container()->get('observability.tracing'),
            'the tracing family resolves through the container, disarmed by the shipped profile',
        );
        self::assertInstanceOf(
            NoopSpan::class,
            $kernel->container()->get('observability.tracing')->startSpan('boot'),
            'the shipped fail-closed arm answers the void span',
        );
        self::assertTrue($kernel->container()->has('observability.correlation'));
        self::assertInstanceOf(
            CorrelationMiddleware::class,
            $kernel->container()->get('observability.correlation'),
            "the correlation family resolves through the container, wired to the tracing family's own tracer",
        );
        self::assertTrue($kernel->container()->has('observability.meter'));
        self::assertInstanceOf(
            CounterMeter::class,
            $kernel->container()->get('observability.meter'),
            "the shared meter resolves through the container -- the profile's first instance-shape registration",
        );
        self::assertTrue($kernel->container()->has('observability.health'));
        self::assertInstanceOf(
            HealthChecker::class,
            $kernel->container()->get('observability.health'),
            "the health registry resolves through the container, the seam a host's own rebind joins their probes into",
        );
        self::assertTrue($kernel->container()->has('observability.metrics'));
        self::assertInstanceOf(
            MetricsMiddleware::class,
            $kernel->container()->get('observability.metrics'),
            'the metrics family resolves through the container over the two engine services,'
                . ' disarmed by the shipped profile',
        );

        $response = new ApplicationBootstrapper()
            ->pipeline($kernel, new FixedResponseHandler(new Response(200, [], 'answered')))
            ->handle(new ServerRequest('GET', new Uri('https://app.example.com/health')))
        ;

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('answered', (string) $response->getBody());
        self::assertSame(
            '',
            $response->getHeaderLine('traceparent'),
            'the shipped double fail-closed posture keeps the response header-silent',
        );
    }

    public function testBootsTheWholeApplicationFromConfigurationFiles(): void
    {
        $kernel = new ApplicationBootstrapper()->boot(self::FIXTURE_CONFIGS);

        $announcer = $kernel->container()->get('announcer');
        self::assertInstanceOf(Announcer::class, $announcer);
        self::assertSame('[general] Hello Zef!', $announcer->announce('Zef'));
        self::assertSame('made:fixture', $kernel->container()->get('made.subject'));

        $response = new ApplicationBootstrapper()
            ->pipeline($kernel, new FixedResponseHandler(new Response(200, [], 'answered')))
            ->handle(new ServerRequest('GET', new Uri('https://app.example.com/items')))
        ;

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('answered', (string) $response->getBody());

        $trace = $kernel->container()->get('mw.trace');
        self::assertInstanceOf(MiddlewareTrace::class, $trace);
        self::assertSame(
            [
                'outer:enter',
                'inner:enter',
                'inner:exit',
                'outer:exit',
            ],
            $trace->marks(),
            'priority 900 runs outside priority 10, whatever the stack declaration order',
        );

        $runtime = RoutingRuntime::fromConfig($kernel->config());
        $found = $runtime->match('GET', '/users/42');
        self::assertTrue($found->isFound());
        self::assertSame(['id' => '42'], $found->parameters());
        self::assertSame('users.show', $found->route()->name());
        self::assertFalse($runtime->match('GET', '/missing')->isFound());
    }

    public function testTheEnvironmentOverlayWinsOverFileValues(): void
    {
        $kernel = new ApplicationBootstrapper()->boot(
            self::SCAN_CONFIGS,
            new EnvSource('APP_', ['APP_FEATURE__FLAG' => 'from-env', 'APP_EXTRA__LEAF' => 'on']),
        );

        self::assertSame('from-env', $kernel->config()->get('feature.flag'));
        self::assertSame('on', $kernel->config()->get('extra.leaf'));
    }

    public function testOnlyDirectPhpChildrenAreLoaded(): void
    {
        $kernel = new ApplicationBootstrapper()->boot(self::SCAN_CONFIGS);

        self::assertSame('from-file', $kernel->config()->get('feature.flag'));
        self::assertNull($kernel->config()->get('hidden'), 'hidden dotfiles are skipped');
        self::assertNull($kernel->config()->get('upper'), 'the extension check is case-sensitive');
        self::assertNull($kernel->config()->get('notes'), 'non-php entries are skipped');
    }

    public function testADirectoryWithoutPhpChildrenBootsDefaultsOnly(): void
    {
        $kernel = new ApplicationBootstrapper()->boot(__DIR__ . '/Kernel/fixtures/empty');

        self::assertSame(FrameworkDefaults::profile(), $kernel->config()->toArray());
        self::assertTrue($kernel->config()->has('framework.services'));
        self::assertFalse($kernel->container()->has('anything'));
        self::assertTrue($kernel->container()->has('security.headers'));
    }

    public function testAPathThatIsNotADirectoryFailsClosed(): void
    {
        $path = __DIR__ . '/Kernel/fixtures/configs/services.php';

        try {
            new ApplicationBootstrapper()->boot($path);
            self::fail('A configuration path that is not a directory must halt the boot.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The application configuration directory "' . $path . '" is not a directory.',
                $configException->getMessage(),
            );
        }
    }

    public function testAMissingConfigurationDirectoryFailsClosed(): void
    {
        $path = __DIR__ . '/Kernel/fixtures/missing-directory';

        try {
            new ApplicationBootstrapper()->boot($path);
            self::fail('A missing configuration directory must halt the boot.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The application configuration directory "' . $path . '" is not a directory.',
                $configException->getMessage(),
            );
        }
    }

    public function testAMalformedRouteTableHaltsTheBoot(): void
    {
        try {
            new ApplicationBootstrapper()->boot(__DIR__ . '/Kernel/fixtures/invalid-routes');
            self::fail('A malformed route table must halt the boot.');
        } catch (ConfigException $configException) {
            self::assertStringContainsString(
                'Configuration failed schema validation',
                $configException->getMessage(),
            );
        }
    }

    public function testAConfigurationFileThatDoesNotReturnAnArrayHaltsTheBoot(): void
    {
        try {
            new ApplicationBootstrapper()->boot(__DIR__ . '/Kernel/fixtures/broken');
            self::fail('A configuration file without an array return must halt the boot.');
        } catch (ConfigException $configException) {
            self::assertStringContainsString('must return an array', $configException->getMessage());
        }
    }

    public function testAPresentCacheIsLoadedAndNeverRebuiltUntilItIsRemoved(): void
    {
        $root = sys_get_temp_dir() . '/zef-appboot-' . uniqid('', false);
        $this->temporaryRoot = $root;
        $configs = $root . '/configs';
        $cacheDirectory = $root . '/cache';

        mkdir($configs, 0o777, true);
        mkdir($cacheDirectory, 0o777, true);
        foreach (['services.php', 'middleware.php', 'routes.php'] as $fixture) {
            copy(self::FIXTURE_CONFIGS . '/' . $fixture, $configs . '/' . $fixture);
        }

        $cacheFile = $cacheDirectory . '/config.php';
        $applicationBootstrapper = new ApplicationBootstrapper(new ConfigCache($cacheFile));

        $booted = $applicationBootstrapper->boot($configs)->config();
        self::assertTrue($booted->has('services'));
        self::assertFileExists($cacheFile);

        file_put_contents($configs . '/feature.php', '<?php return ["flag" => "on"];');

        $cached = $applicationBootstrapper->boot($configs)->config();
        self::assertFalse(
            $cached->has('feature'),
            'a present cache is loaded, never rebuilt -- KDD-6: rebuilding is explicit',
        );
        self::assertTrue($cached->has('services'));

        unlink($cacheFile);

        $rebuilt = $applicationBootstrapper->boot($configs)->config();
        self::assertSame('on', $rebuilt->get('feature.flag'));
        self::assertTrue($rebuilt->has('services'));
    }

    public function testTheDefaultProfileShipsTheEmptyAutoconfigurationKnob(): void
    {
        self::assertSame(['interfaces' => []], FrameworkDefaults::profile()['tags']);
    }

    public function testADeclaredStorageRootDumpsTheConfigurationArtifactIntoTheCacheLane(): void
    {
        $root = $this->temporaryBootTree([
            'services.php' => '<?php return ["marker" => ["value" => "cold"]];',
        ]);

        $booted = new ApplicationBootstrapper(storageRoot: $root . '/storage')
            ->boot($root . '/configs')
        ;

        self::assertSame('cold', $booted->config()->get('services.marker.value'));
        self::assertFileExists(
            $root . '/storage/cache/zef-config.php',
            'the declared root derives the configuration artifact into the cache lane',
        );
        self::assertFileDoesNotExist(
            $root . '/storage/cache/zef-container-aot.php',
            'the knob, not the layout, decides what the boot accelerates: AOT stays off',
        );
    }

    public function testASecondBootOverADeclaredRootLoadsTheArtifactFromTheCacheLane(): void
    {
        $root = $this->temporaryBootTree([
            'services.php' => '<?php return ["marker" => ["value" => "cold"]];',
        ]);
        $configs = $root . '/configs';
        $applicationBootstrapper = new ApplicationBootstrapper(storageRoot: $root . '/storage');

        $applicationBootstrapper->boot($configs);
        file_put_contents(
            $configs . '/services.php',
            '<?php return ["marker" => ["value" => "changed"]];',
        );

        $cached = $applicationBootstrapper->boot($configs)->config();
        self::assertSame(
            'cold',
            $cached->get('services.marker.value'),
            'the derived artifact is loaded on the second boot, never rebuilt -- KDD-6 rides the layout unchanged',
        );
    }

    public function testADeclaredStorageRootLaysTheContainerAotArtifactIntoTheCacheLane(): void
    {
        $root = $this->temporaryBootTree([
            'services.php' => '<?php return ["answer" => ["value" => "derived"]];',
            'aot.php' => '<?php return ["enabled" => true];',
            'container.php' => '<?php return ["mode" => "production"];',
        ]);

        new ApplicationBootstrapper(storageRoot: $root . '/storage')->boot($root . '/configs');

        self::assertFileExists(
            $root . '/storage/cache/zef-container-aot.php',
            'the declared root derives the container AOT artifact into the cache lane',
        );
    }

    public function testAnExplicitCacheKeepsItsOwnAddressOverTheDeclaredRoot(): void
    {
        $root = $this->temporaryBootTree([
            'services.php' => '<?php return ["marker" => ["value" => "explicit"]];',
        ]);
        mkdir($root . '/elsewhere', 0o777, true);

        $booted = new ApplicationBootstrapper(
            configCache: new ConfigCache($root . '/elsewhere/config.php'),
            storageRoot: $root . '/storage',
        )->boot($root . '/configs');

        self::assertSame('explicit', $booted->config()->get('services.marker.value'));
        self::assertFileExists(
            $root . '/elsewhere/config.php',
            "an explicitly spelled cache keeps the host's own address",
        );
        self::assertFileDoesNotExist(
            $root . '/storage/cache/zef-config.php',
            "the derivation fills the seams the host left unset, never overrides the host's own words",
        );
    }

    public function testABootWithoutADeclaredRootWritesNoArtifacts(): void
    {
        $root = $this->temporaryBootTree([
            'services.php' => '<?php return ["marker" => ["value" => "unprovisioned"]];',
        ]);

        new ApplicationBootstrapper()->boot($root . '/configs');

        self::assertFileDoesNotExist(
            $root . '/storage/cache/zef-config.php',
            "a boot that declares no root derives nothing -- the migration story's honest no-op",
        );
        self::assertFileDoesNotExist($root . '/storage/cache/zef-container-aot.php');
    }

    public function testAMisprovisionedTreeRefusesTheBootBeforeTheConfigurationIsRead(): void
    {
        $root = $this->temporaryBootTree([]);
        rmdir($root . '/storage/cache');

        try {
            new ApplicationBootstrapper(storageRoot: $root . '/storage')
                ->boot($root . '/configs-absent')
            ;
            self::fail('A declared root with a missing cache lane must refuse the boot.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "The storage lane 'cache' must be an existing writable non-symlink directory.",
                $invalidArgumentException->getMessage(),
                'the tree is refused before the configuration directory is ever read',
            );
        }
    }

    public function testBothCachesExplicitBootOverAnUnusableRoot(): void
    {
        $root = $this->temporaryBootTree([
            'services.php' => '<?php return ["answer" => ["value" => "explicit"]];',
        ]);
        mkdir($root . '/elsewhere', 0o777, true);

        $booted = new ApplicationBootstrapper(
            configCache: new ConfigCache($root . '/elsewhere/config.php'),
            containerAotCache: new ContainerAotCache($root . '/elsewhere/aot.php'),
            storageRoot: $root . '/storage-never-created',
        )->boot($root . '/configs');

        self::assertSame(
            'explicit',
            $booted->config()->get('services.answer.value'),
            "the root is the derivation's input, not a promise to validate something nobody consumes",
        );
        self::assertFileExists($root . '/elsewhere/config.php');
    }

    public function testTheDefaultProfileShipsTheUngovernedNamespacesKnob(): void
    {
        // The absent namespace lane boots ungoverned: an empty scope
        // map and the deny-all cross-scope budget, spelled in the
        // default profile itself.
        self::assertSame(
            ['scopes' => [], 'max_cross_scope_refs' => 0],
            FrameworkDefaults::profile()['namespaces'],
        );
    }

    public function testTheProcessBoundaryIsNotInstalledWhenTheKnobStaysSilent(): void
    {
        $kernel = new ApplicationBootstrapper()->boot(self::SHIPPED_CONFIGS);

        $boundary = $kernel->container()->get(FrameworkDefaults::PROCESS_BOUNDARY_SERVICE);

        self::assertInstanceOf(ProcessErrorBoundary::class, $boundary);
        self::assertFalse(
            $boundary->installed(),
            'the knob the shipped profile carries is opt-in: an off spelling installs nothing',
        );
    }

    public function testTheBootSeamInstallsTheProcessBoundaryWhenTheKnobAsksForIt(): void
    {
        $kernel = new ApplicationBootstrapper()->boot($this->temporaryConfigs([
            'http.php' => '<?php return ["error_handling" => ["process_boundary" => true]];',
        ]));

        $boundary = $kernel->container()->get(FrameworkDefaults::PROCESS_BOUNDARY_SERVICE);
        self::assertInstanceOf(ProcessErrorBoundary::class, $boundary);

        try {
            self::assertTrue(
                $boundary->installed(),
                'the one-call boot installs the process-level error face the knob asks for',
            );
        } finally {
            $boundary->restore();
        }
    }

    public function testTheProcessBoundaryKnobRefusesANonsenseSpelling(): void
    {
        try {
            new ApplicationBootstrapper()->boot($this->temporaryConfigs([
                'http.php' => '<?php return ["error_handling" => ["process_boundary" => "maybe"]];',
            ]));
            self::fail('A nonsense toggle spelling must halt the boot.');
        } catch (HttpException $httpException) {
            self::assertSame(
                'The http.error_handling process_boundary knob must be a boolean or one of the boolean string '
                    . 'spellings (true/false, on/off, yes/no, 1/0), string given.',
                $httpException->getMessage(),
            );
        }
    }

    /**
     * The environment overlay's own spellings answer the installation
     * ask through the one vocabulary every config-driven family folds
     * into (#798): a `process_boundary => 'on'` boot asks for the
     * boundary exactly as a native `true` does -- observed through the
     * rebind guard the installation walk runs, which only fires when the
     * knob answered true.
     */
    public function testTheProcessBoundaryKnobFoldsTheEnvironmentOverlaySpellings(): void
    {
        try {
            new ApplicationBootstrapper()->boot($this->temporaryConfigs([
                'http.php' => '<?php return ["error_handling" => ["process_boundary" => "on"]];',
                'services.php' => '<?php return ["http.errors.process_boundary" => ["value" => "not-a-boundary"]];',
            ]));
            self::fail('A knob asking for the boundary cannot be answered by something else.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The "http.errors.process_boundary" service must resolve to a'
                    . ' Zef\Framework\Middleware\ProcessErrorBoundary instance, "string" given.',
                $configException->getMessage(),
            );
        }
    }

    public function testABoundaryKnobAnsweredByAReboundNonBoundaryHaltsTheBoot(): void
    {
        try {
            new ApplicationBootstrapper()->boot($this->temporaryConfigs([
                'http.php' => '<?php return ["error_handling" => ["process_boundary" => true]];',
                'services.php' => '<?php return ["http.errors.process_boundary" => ["value" => "not-a-boundary"]];',
            ]));
            self::fail('A knob asking for the boundary cannot be answered by something else.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The "http.errors.process_boundary" service must resolve to a'
                . ' Zef\Framework\Middleware\ProcessErrorBoundary instance, "string" given.',
                $configException->getMessage(),
            );
        }
    }

    /**
     * Lays a configuration directory down under the temporary root, one
     * file per entry, and answers the directory's path.
     *
     * @param array<string, string> $files the configuration files to write,
     *                                     keyed by basename
     *
     * @return non-empty-string the directory holding them
     */
    private function temporaryConfigs(array $files): string
    {
        $root = sys_get_temp_dir() . '/zef-appboot-' . uniqid('', false);
        $this->temporaryRoot = $root;
        mkdir($root, 0o777, true);

        foreach ($files as $name => $content) {
            file_put_contents($root . '/' . $name, $content);
        }

        return $root;
    }

    /**
     * Lays a boot environment down under the temporary root: a
     * configuration directory (one file per entry) beside a provisioned
     * storage tree (all seven lanes), and answers the parent that holds
     * both -- the boot's input under `configs/`, the declared layout
     * root under `storage/`.
     *
     * @param array<string, string> $files the configuration files to write,
     *                                     keyed by basename
     *
     * @return non-empty-string the parent directory holding the pair
     */
    private function temporaryBootTree(array $files): string
    {
        $root = sys_get_temp_dir() . '/zef-appboot-' . uniqid('', false);
        $this->temporaryRoot = $root;

        mkdir($root . '/configs', 0o777, true);
        mkdir($root . '/storage', 0o700, true);

        foreach (StorageLane::cases() as $lane) {
            mkdir($root . '/storage/' . $lane->spelling(), 0o700);
        }

        foreach ($files as $name => $content) {
            file_put_contents($root . '/configs/' . $name, $content);
        }

        return $root;
    }

    /**
     * Removes a temporary directory tree; the cache test's known layout
     * keeps this walk shallow.
     */
    private function remove(string $directory): void
    {
        foreach ((array) scandir($directory) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;

            if (is_dir($path)) {
                $this->remove($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
