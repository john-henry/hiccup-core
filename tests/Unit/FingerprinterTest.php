<?php

use johnhenry\hiccupcore\Fingerprinter;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Source;

/**
 * Renders a template that reads an undefined variable and returns the thrown error.
 *
 * @param string $cacheDir The Twig compile cache directory.
 * @return Throwable
 */
function renderBrokenTemplate(string $cacheDir): Throwable
{
    $twig = new Environment(new ArrayLoader(['page' => "Hello\n{{ missing }}"]), [
        'strict_variables' => true,
        'cache' => $cacheDir,
    ]);

    try {
        $twig->render('page');
    } catch (Throwable $e) {
        return $e;
    }

    throw new LogicException('Template did not fail.');
}

/**
 * Removes a directory tree.
 *
 * @param string $dir The directory to remove.
 * @return void
 */
function removeTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }

    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    ) as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($dir);
}

/**
 * Returns a database exception as Yii raises it: thrown in Schema::convertException(), wrapping the PDO error.
 *
 * The outer class stands in for `yii\db\Exception`, which keeps the driver's
 * error info in a public `errorInfo` property; the core never loads Yii.
 *
 * @param string $sqlState The SQLSTATE the driver reported.
 * @param array<int, array<string, mixed>> $callers The frames outside Yii, innermost first.
 * @param int $driverCode The driver's own error code.
 * @return Exception
 */
function fingerprinterTestDbError(string $sqlState, array $callers, int $driverCode = 1213): Exception
{
    $pdo = new PDOException("SQLSTATE[$sqlState]: driver error");
    $pdo->errorInfo = [$sqlState, $driverCode, 'driver error'];

    $e = new class("SQLSTATE[$sqlState]: driver error", 0, $pdo) extends RuntimeException {
        /**
         * @var array<int, mixed> The driver's error info, as `yii\db\Exception` keeps it.
         */
        public array $errorInfo = [];
    };
    $e->errorInfo = $pdo->errorInfo;

    (new ReflectionProperty(Exception::class, 'file'))->setValue($e, '/var/www/vendor/yiisoft/yii2/db/Schema.php');
    (new ReflectionProperty(Exception::class, 'line'))->setValue($e, 677);
    (new ReflectionProperty(Exception::class, 'trace'))->setValue($e, [
        ['file' => '/var/www/vendor/yiisoft/yii2/db/Command.php', 'line' => 1325, 'class' => 'yii\db\Schema', 'function' => 'convertException'],
        ['file' => '/var/www/vendor/yiisoft/yii2/db/Command.php', 'line' => 1120, 'class' => 'yii\db\Command', 'function' => 'internalExecute'],
        ['file' => '/var/www/vendor/yiisoft/yii2/db/ActiveRecord.php', 'line' => 604, 'class' => 'yii\db\Command', 'function' => 'execute'],
        ['file' => '/var/www/vendor/yiisoft/yii2/db/BaseActiveRecord.php', 'line' => 688, 'class' => 'yii\db\ActiveRecord', 'function' => 'insert'],
        ...$callers,
        ['file' => '/var/www/vendor/yiisoft/yii2/base/Application.php', 'line' => 384, 'class' => 'craft\web\Application', 'function' => 'handleRequest'],
        ['file' => '/var/www/web/index.php', 'line' => 12, 'class' => 'yii\base\Application', 'function' => 'run'],
    ]);

    return $e;
}

describe('Fingerprinter fallback for errors with no site or plugin frame', function() {
    $entrySave = [
        ['file' => '/var/www/vendor/craftcms/cms/src/services/Elements.php', 'line' => 3742, 'class' => 'yii\db\BaseActiveRecord', 'function' => 'save'],
        ['file' => '/var/www/vendor/craftcms/cms/src/services/Elements.php', 'line' => 1134, 'class' => 'craft\services\Elements', 'function' => '_saveElementInternal'],
        ['file' => '/var/www/vendor/craftcms/cms/src/controllers/EntriesController.php', 'line' => 312, 'class' => 'craft\services\Elements', 'function' => 'saveElement'],
    ];
    $searchIndex = [
        ['file' => '/var/www/vendor/craftcms/cms/src/services/Search.php', 'line' => 214, 'class' => 'yii\db\BaseActiveRecord', 'function' => 'save'],
        ['file' => '/var/www/vendor/craftcms/cms/src/queue/jobs/UpdateSearchIndex.php', 'line' => 60, 'class' => 'craft\services\Search', 'function' => 'indexElementAttributes'],
    ];

    it('splits Craft core DB errors that Yii throws at the same line by the first caller outside Yii', function() use ($entrySave, $searchIndex) {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        $deadlock = fingerprinterTestDbError('40001', $entrySave);
        $search = fingerprinterTestDbError('40001', $searchIndex);

        expect($fingerprinter->location($deadlock))->toBe(['file' => 'vendor/yiisoft/yii2/db/Schema.php', 'line' => 677])
            ->and($fingerprinter->location($search))->toBe(['file' => 'vendor/yiisoft/yii2/db/Schema.php', 'line' => 677])
            ->and($fingerprinter->fingerprint($deadlock))->not->toBe($fingerprinter->fingerprint($search))
            ->and($fingerprinter->fingerprint($deadlock))->toBe($fingerprinter->fingerprint(fingerprinterTestDbError('40001', $entrySave)));
    });

    it('splits a 42S22 from a 22003 raised by the same caller', function() use ($entrySave) {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');

        expect($fingerprinter->fingerprint(fingerprinterTestDbError('42S22', $entrySave)))
            ->not->toBe($fingerprinter->fingerprint(fingerprinterTestDbError('22003', $entrySave)));
    });

    it('keeps one group when only the caller line moves, as it does across a vendor upgrade', function() use ($entrySave) {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        $moved = $entrySave;
        $moved[0]['line'] = 3790;

        expect($fingerprinter->fingerprint(fingerprinterTestDbError('40001', $moved)))
            ->toBe($fingerprinter->fingerprint(fingerprinterTestDbError('40001', $entrySave)));
    });

    it('splits by the function the caller sits in, when one file calls in from two of them', function() use ($entrySave) {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        $other = $entrySave;
        $other[1]['function'] = 'deleteElement';

        expect($fingerprinter->fingerprint(fingerprinterTestDbError('40001', $other)))
            ->not->toBe($fingerprinter->fingerprint(fingerprinterTestDbError('40001', $entrySave)));
    });

    it('splits by the previous exception class alone, with the same caller and SQLSTATE', function() use ($entrySave) {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        $pdo = fingerprinterTestDbError('40001', $entrySave);
        $logic = fingerprinterTestDbError('40001', $entrySave);
        (new ReflectionProperty(Exception::class, 'previous'))->setValue($logic, new LogicException('not PDO'));

        expect($fingerprinter->fingerprint($logic))->not->toBe($fingerprinter->fingerprint($pdo));
    });

    it('splits a generic HY000 by the driver error code, and keeps one code together', function() use ($entrySave) {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        $lockWait = fingerprinterTestDbError('HY000', $entrySave, 1205);
        $goneAway = fingerprinterTestDbError('HY000', $entrySave, 2006);

        expect($fingerprinter->fingerprint($lockWait))->not->toBe($fingerprinter->fingerprint($goneAway))
            ->and($fingerprinter->fingerprint($lockWait))->toBe($fingerprinter->fingerprint(fingerprinterTestDbError('HY000', $entrySave, 1205)));
    });

    it('reads the caller, previous class and SQLSTATE from the exception a Twig error wraps, not the wrapper', function() use ($entrySave, $searchIndex) {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        // A wrapper with no template line falls back to its own throw site, inside Twig.
        $wrap = function(Throwable $inner): RuntimeError {
            $outer = new RuntimeError('wrapped', -1, null, $inner);
            (new ReflectionProperty(Exception::class, 'file'))->setValue($outer, '/var/www/vendor/twig/twig/src/Template.php');
            (new ReflectionProperty(Exception::class, 'line'))->setValue($outer, 400);
            (new ReflectionProperty(Exception::class, 'trace'))->setValue($outer, [
                ['file' => '/var/www/vendor/craftcms/cms/src/web/View.php', 'line' => 476, 'class' => 'Twig\Template', 'function' => 'render'],
                ['file' => '/var/www/web/index.php', 'line' => 12, 'class' => 'yii\base\Application', 'function' => 'run'],
            ]);

            return $outer;
        };

        expect($fingerprinter->fingerprint($wrap(fingerprinterTestDbError('40001', $entrySave))))
            ->not->toBe($fingerprinter->fingerprint($wrap(fingerprinterTestDbError('40001', $searchIndex))))
            ->and($fingerprinter->fingerprint($wrap(fingerprinterTestDbError('40001', $entrySave))))
            ->toBe($fingerprinter->fingerprint($wrap(fingerprinterTestDbError('40001', $entrySave))));
    });

    it('keeps a DB error reached from site code grouped by the site frame alone, whatever the SQLSTATE', function() {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        $site = [['file' => '/var/www/modules/site/Reports.php', 'line' => 88, 'class' => 'yii\db\BaseActiveRecord', 'function' => 'save']];
        $missing = fingerprinterTestDbError('42S22', $site);

        expect($fingerprinter->fingerprint($missing))->toBe(sha1($missing::class . '|modules/site/Reports.php|88'))
            ->and($fingerprinter->fingerprint($missing))->toBe($fingerprinter->fingerprint(fingerprinterTestDbError('22003', $site)));
    });
});

describe('Fingerprinter in-app location', function() {
    it('groups a vendor throw by the in-app caller and headlines it', function() {
        $fingerprinter = new Fingerprinter('/var/www');
        $vendor = '/var/www/vendor/yiisoft/yii2/db/Schema.php';
        $fromA = exceptionAt($vendor, 677, [
            ['file' => '/var/www/vendor/yiisoft/yii2/db/Command.php', 'line' => 1300, 'class' => 'yii\db\Schema', 'function' => 'convertException'],
            ['file' => '/var/www/plugins/craft-a/src/services/Orders.php', 'line' => 40, 'class' => 'yii\db\Command', 'function' => 'execute'],
            ['file' => '/var/www/modules/site/Module.php', 'line' => 9, 'class' => 'a\Orders', 'function' => 'save'],
        ]);
        $fromB = exceptionAt($vendor, 677, [
            ['file' => '/var/www/vendor/yiisoft/yii2/db/Command.php', 'line' => 1300, 'class' => 'yii\db\Schema', 'function' => 'convertException'],
            ['file' => '/var/www/modules/site/Reports.php', 'line' => 88, 'class' => 'yii\db\Command', 'function' => 'execute'],
        ]);

        expect($fingerprinter->location($fromA))->toBe(['file' => 'plugins/craft-a/src/services/Orders.php', 'line' => 40])
            ->and($fingerprinter->location($fromB))->toBe(['file' => 'modules/site/Reports.php', 'line' => 88])
            ->and($fingerprinter->fingerprint($fromA))->not->toBe($fingerprinter->fingerprint($fromB))
            ->and($fingerprinter->fingerprint($fromA))
            ->toBe(sha1(RuntimeException::class . '|plugins/craft-a/src/services/Orders.php|40'))
            ->and($fingerprinter->throwSite($fromA))->toBe(['file' => 'vendor/yiisoft/yii2/db/Schema.php', 'line' => 677]);
    });

    it('groups the same in-app caller of a vendor throw together', function() {
        $fingerprinter = new Fingerprinter('/var/www');
        $trace = [['file' => '/var/www/modules/site/Reports.php', 'line' => 88, 'function' => 'execute']];

        expect($fingerprinter->fingerprint(exceptionAt('/var/www/vendor/a/b/C.php', 10, $trace)))
            ->toBe($fingerprinter->fingerprint(exceptionAt('/var/www/vendor/a/b/C.php', 12, $trace)));
    });

    it('keeps an in-app throw site', function() {
        $fingerprinter = new Fingerprinter('/var/www');
        $e = exceptionAt('/var/www/modules/site/Thrower.php', 5, [
            ['file' => '/var/www/modules/site/Caller.php', 'line' => 50, 'function' => 'run'],
        ]);

        expect($fingerprinter->location($e))->toBe(['file' => 'modules/site/Thrower.php', 'line' => 5])
            ->and($fingerprinter->fingerprint($e))->toBe(sha1(RuntimeException::class . '|modules/site/Thrower.php|5'));
    });

    it('falls back to the throw site when every frame is vendor code', function() {
        $fingerprinter = new Fingerprinter('/var/www');
        $e = exceptionAt('/var/www/vendor/a/b/C.php', 10, [
            ['function' => 'call_user_func'],
            ['file' => '/var/www/vendor/a/b/D.php', 'line' => 20, 'function' => 'run'],
            ['file' => '/var/www/vendor/craftcms/cms/bootstrap/web.php', 'line' => 3, 'function' => 'run'],
        ]);

        expect($fingerprinter->location($e))->toBe(['file' => 'vendor/a/b/C.php', 'line' => 10]);
    });

    it('skips storage frames, empty files and paths outside the project', function() {
        $fingerprinter = new Fingerprinter('/var/www');
        $e = exceptionAt('/var/www/vendor/twig/twig/src/Template.php', 10, [
            ['file' => '/var/www/storage/runtime/compiled_templates/ab/cd.php', 'line' => 30, 'function' => 'doDisplay'],
            ['function' => 'array_map'],
            ['file' => '/usr/share/php/Thing.php', 'line' => 4, 'function' => 'go'],
            ['file' => '/var/www/modules/site/Render.php', 'line' => 77, 'function' => 'render'],
        ]);

        expect($fingerprinter->location($e))->toBe(['file' => 'modules/site/Render.php', 'line' => 77]);
    });

    it('falls back to the vendor throw site when the only other frame is the front controller', function() {
        $fingerprinter = new Fingerprinter('/var/www');
        $trace = fn(int $line) => [
            ['file' => '/var/www/vendor/yiisoft/yii2/base/Application.php', 'line' => 384, 'function' => 'handleRequest'],
            ['file' => '/var/www/web/index.php', 'line' => $line, 'function' => 'run'],
        ];
        $a = exceptionAt('/var/www/vendor/craftcms/cms/src/web/Request.php', 120, $trace(12));
        $b = exceptionAt('/var/www/vendor/craftcms/cms/src/services/Sites.php', 300, $trace(12));

        expect($fingerprinter->location($a))->toBe(['file' => 'vendor/craftcms/cms/src/web/Request.php', 'line' => 120])
            ->and($fingerprinter->fingerprint($a))->not->toBe($fingerprinter->fingerprint($b));
    });

    it('never locates by an entry script, wherever the web root is', function(string $file, ?string $webRoot) {
        $fingerprinter = new Fingerprinter('/var/www', $webRoot);
        $e = exceptionAt('/var/www/vendor/a/b/C.php', 10, [
            ['file' => '/var/www/' . $file, 'line' => 5, 'function' => 'run'],
        ]);

        expect($fingerprinter->location($e))->toBe(['file' => 'vendor/a/b/C.php', 'line' => 10]);
    })->with([
        'web' => ['web/index.php', null],
        'public' => ['public/index.php', null],
        'bootstrap' => ['bootstrap.php', null],
        'console' => ['craft', null],
        'custom web root' => ['html/index.php', '/var/www/html/'],
    ]);

    it('still treats other index.php files as in-app', function() {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        $e = exceptionAt('/var/www/vendor/a/b/C.php', 10, [
            ['file' => '/var/www/modules/site/index.php', 'line' => 5, 'function' => 'run'],
        ]);

        expect($fingerprinter->location($e))->toBe(['file' => 'modules/site/index.php', 'line' => 5]);
    });

    it('headlines a module called through the front controller by the module file', function() {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web');
        $e = exceptionAt('/var/www/vendor/yiisoft/yii2/db/Schema.php', 677, [
            ['file' => '/var/www/vendor/yiisoft/yii2/db/Command.php', 'line' => 1300, 'function' => 'convertException'],
            ['file' => '/var/www/modules/site/Reports.php', 'line' => 88, 'function' => 'execute'],
            ['file' => '/var/www/vendor/yiisoft/yii2/base/Application.php', 'line' => 384, 'function' => 'handleRequest'],
            ['file' => '/var/www/web/index.php', 'line' => 12, 'function' => 'run'],
        ]);

        expect($fingerprinter->location($e))->toBe(['file' => 'modules/site/Reports.php', 'line' => 88]);
    });

    it('groups a vendor throw with no site code by the innermost plugin frame', function() {
        $fingerprinter = new Fingerprinter('/var/www', '/var/www/web', [
            'vendor/putyourlightson/craft-blitz',
            'vendor\\nystudio107\\craft-seomatic\\',
        ]);
        $through = fn(string $pluginFile, int $line) => exceptionAt('/var/www/vendor/yiisoft/yii2/db/Schema.php', 677, [
            ['file' => '/var/www/vendor/yiisoft/yii2/db/Command.php', 'line' => 1300, 'function' => 'convertException'],
            ['file' => '/var/www/vendor/' . $pluginFile, 'line' => $line, 'function' => 'execute'],
            ['file' => '/var/www/vendor/craftcms/cms/src/web/Application.php', 'line' => 300, 'function' => 'handleRequest'],
            ['file' => '/var/www/web/index.php', 'line' => 12, 'function' => 'run'],
        ]);
        $blitz = $through('putyourlightson/craft-blitz/src/services/CacheService.php', 40);
        $seomatic = $through('nystudio107/craft-seomatic/src/services/MetaBundles.php', 90);

        expect($fingerprinter->location($blitz))->toBe(['file' => 'vendor/putyourlightson/craft-blitz/src/services/CacheService.php', 'line' => 40])
            ->and($fingerprinter->location($seomatic))->toBe(['file' => 'vendor/nystudio107/craft-seomatic/src/services/MetaBundles.php', 'line' => 90])
            ->and($fingerprinter->fingerprint($blitz))->not->toBe($fingerprinter->fingerprint($seomatic))
            ->and($fingerprinter->fingerprint($blitz))
            ->toBe(sha1(RuntimeException::class . '|vendor/putyourlightson/craft-blitz/src/services/CacheService.php|40'));
    });

    it('prefers site code over a plugin frame', function() {
        $fingerprinter = new Fingerprinter('/var/www', null, ['vendor/putyourlightson/craft-blitz']);
        $e = exceptionAt('/var/www/vendor/yiisoft/yii2/db/Schema.php', 677, [
            ['file' => '/var/www/vendor/putyourlightson/craft-blitz/src/services/CacheService.php', 'line' => 40, 'function' => 'execute'],
            ['file' => '/var/www/modules/site/Warmer.php', 'line' => 15, 'function' => 'refresh'],
        ]);

        expect($fingerprinter->location($e))->toBe(['file' => 'modules/site/Warmer.php', 'line' => 15]);
    });

    it('falls back to the throw site when no frame is under a plugin path', function() {
        $fingerprinter = new Fingerprinter('/var/www', null, ['vendor/putyourlightson/craft-blitz']);
        $e = exceptionAt('/var/www/vendor/yiisoft/yii2/db/Schema.php', 677, [
            ['file' => '/var/www/vendor/putyourlightson/craft-blitz-extra/src/X.php', 'line' => 3, 'function' => 'run'],
            ['file' => '/var/www/vendor/craftcms/cms/src/web/Application.php', 'line' => 300, 'function' => 'handleRequest'],
        ]);

        expect($fingerprinter->location($e))->toBe(['file' => 'vendor/yiisoft/yii2/db/Schema.php', 'line' => 677]);
    });

    it('does not treat a path that climbs out with .. as in-app', function() {
        expect((new Fingerprinter('/var/www'))->isInApp('modules/../vendor/a/B.php'))->toBeFalse();
    });

    it('lets a Twig template location win over in-app frames', function() {
        $fingerprinter = new Fingerprinter('/var/www');
        $twig = new TwigError('x', 3, new Source('', '_shop/cart'));
        $outer = exceptionAt('/var/www/vendor/twig/twig/src/Template.php', 10, [
            ['file' => '/var/www/modules/site/Render.php', 'line' => 77, 'function' => 'render'],
        ]);
        (new ReflectionProperty(Exception::class, 'previous'))->setValue($outer, $twig);

        expect($fingerprinter->location($outer))->toBe(['file' => 'templates:_shop/cart', 'line' => 3]);
    });
});

describe('Fingerprinter', function() {
    it('groups a Twig error by template name, not compiled path', function() {
        $cacheDir = sys_get_temp_dir() . '/hcc-twig-' . uniqid();
        $fingerprinter = new Fingerprinter(sys_get_temp_dir());

        $first = renderBrokenTemplate($cacheDir);
        $firstPrint = $fingerprinter->fingerprint($first);
        removeTree($cacheDir);

        $second = renderBrokenTemplate($cacheDir);
        $secondPrint = $fingerprinter->fingerprint($second);
        $location = $fingerprinter->location($second);
        removeTree($cacheDir);

        expect($firstPrint)->toBe($secondPrint)
            ->and($location['file'])->toBe('templates:page')
            ->and($location['line'])->toBe(2)
            ->and($fingerprinter->unwrap($first))->toBeInstanceOf(Throwable::class);
    });

    it('unwraps a Twig runtime error to its previous exception', function() {
        $inner = new DomainException('inner');
        $outer = new RuntimeError('outer', -1, null, $inner);
        $fingerprinter = new Fingerprinter(__DIR__);

        expect($fingerprinter->unwrap($outer))->toBe($inner)
            ->and($fingerprinter->unwrap($inner))->toBe($inner);
    });

    it('falls back to the PHP location when the Twig line is unknown', function() {
        $e = new TwigError('x', -1, new Source('', 'page'));
        $fingerprinter = new Fingerprinter(dirname(__DIR__, 2));

        expect($fingerprinter->location($e))->toBe([
            'file' => 'tests/Unit/FingerprinterTest.php',
            'line' => $e->getLine(),
        ]);
    });

    it('uses a path relative to the base path', function() {
        $fingerprinter = new Fingerprinter(dirname(__DIR__, 2));
        $e = new RuntimeException('x');

        expect($fingerprinter->location($e))->toBe([
            'file' => 'tests/Unit/FingerprinterTest.php',
            'line' => $e->getLine(),
        ]);
    });

    it('separates errors by class, file and line', function() {
        $fingerprinter = new Fingerprinter(__DIR__);
        $a = new RuntimeException('same');
        $b = new LogicException('same');

        expect($fingerprinter->fingerprint($a))->not->toBe($fingerprinter->fingerprint($b));
    });

    it('groups log messages that differ only by IDs', function() {
        $fingerprinter = new Fingerprinter(__DIR__);

        expect($fingerprinter->fingerprintLog('blitz', 'Could not refresh cache for URI "/a" (site 1)'))
            ->toBe($fingerprinter->fingerprintLog('blitz', 'Could not refresh cache for URI "/b" (site 2)'));
    });

    it('normalises UUIDs and hex runs in log messages', function() {
        $fingerprinter = new Fingerprinter(__DIR__);

        expect($fingerprinter->fingerprintLog('c', 'Job 123e4567-e89b-12d3-a456-426614174000 failed'))
            ->toBe($fingerprinter->fingerprintLog('c', 'Job 00000000-0000-0000-0000-000000000000 failed'))
            ->and($fingerprinter->fingerprintLog('c', 'Hash deadbeef01 bad'))
            ->toBe($fingerprinter->fingerprintLog('c', 'Hash cafebabe99 bad'))
            ->and($fingerprinter->fingerprintLog('a', 'Failed 1'))
            ->not->toBe($fingerprinter->fingerprintLog('b', 'Failed 1'));
    });
});
