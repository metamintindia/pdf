<?php

declare(strict_types=1);

namespace MetaMint\Pdf\Tests;

use InvalidArgumentException;
use MetaMint\Pdf\Engine;
use MetaMint\Pdf\PageSetup;
use MetaMint\Pdf\PdfException;
use MetaMint\Pdf\Program;
use MetaMint\Pdf\Reason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The package around the engine: finding it, trusting it, running it and
 * saying what went wrong.
 */
final class EngineTest extends TestCase
{
    private string $folder;

    /**
     * A folder of its own for each test.
     */
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/metamint-pdf-test-'.bin2hex(random_bytes(6));
        mkdir($this->folder.'/bin', 0700, true);
    }

    /**
     * Removes that folder.
     */
    protected function tearDown(): void
    {
        foreach (['bin', 'copies'] as $name) {
            array_map(unlink(...), glob("{$this->folder}/{$name}/*") ?: []);
            is_dir("{$this->folder}/{$name}") && rmdir("{$this->folder}/{$name}");
        }

        rmdir($this->folder);
    }

    /**
     * A page becomes a PDF of the asked size.
     */
    public function test_it_makes_a_pdf(): void
    {
        $pdf = (new Engine)->render('<!DOCTYPE html><p>LR 1001</p>', new PageSetup(100, 50));

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertMatchesRegularExpression('/MediaBox\s*\[\s*0 0 283\.\d+ 14[12]\.\d+/', $pdf);
    }

    /**
     * A page larger than any pipe holds neither hangs nor is cut.
     */
    public function test_a_large_page_goes_through(): void
    {
        $rows = implode('', array_map(static fn (int $row): string => "<tr><td>Item {$row}<td>{$row}.00", range(1, 20_000)));

        $this->assertGreaterThan(200_000, strlen((new Engine)->render("<!DOCTYPE html><table>{$rows}</table>")));
    }

    /**
     * A page in an open file is read from its start, wherever the file was
     * left, and gives the PDF its text gives.
     */
    public function test_a_page_may_be_an_open_file(): void
    {
        $html = '<!DOCTYPE html><p>LR 1001</p>';
        $page = tmpfile();
        fwrite($page, $html);

        $this->assertSame((new Engine)->render($html), (new Engine)->render($page));

        fclose($page);
        $this->expectException(InvalidArgumentException::class);
        (new Engine)->render($page);
    }

    /**
     * Margins may be given in order or by name.
     */
    public function test_margins_are_read_by_place_or_name(): void
    {
        $sides = ['top' => 1.0, 'right' => 2.0, 'bottom' => 3.0, 'left' => 4.0];

        $this->assertSame($sides, (new PageSetup(margins: [1, 2, 3, 4]))->margins);
        $this->assertSame($sides, (new PageSetup(margins: ['left' => 4, 'top' => 1, 'bottom' => 3, 'right' => 2]))->margins);
        $this->assertSame(['top' => 0.0, 'right' => 0.0, 'bottom' => 0.0, 'left' => 0.0], (new PageSetup)->margins);
    }

    /**
     * Pages and setups that must not become a PDF, and why.
     *
     * @return array<string, array{string, PageSetup, Reason, string}>
     */
    public static function refusals(): array
    {
        return [
            'paper too small' => ['x', new PageSetup(1, 1), Reason::WrongSetup, 'paper'],
            'nested too deep' => [str_repeat('<div>', 5000).'x', new PageSetup, Reason::TooLarge, 'Too much'],
            'unknown character' => ["Total \u{6f5} 500", new PageSetup, Reason::UnknownCharacters, 'U+06F5'],
        ];
    }

    /**
     * Each is refused with its reason.
     */
    #[DataProvider('refusals')]
    public function test_a_page_that_cannot_be_printed_says_why(string $html, PageSetup $setup, Reason $reason, string $says): void
    {
        $failure = $this->failure(new Engine, $html, $setup);

        $this->assertSame($reason, $failure->reason);
        $this->assertStringContainsString($says, $failure->getMessage());
        $this->assertFalse($reason->isServerProblem());
    }

    /**
     * A program put in the engine's place is never started.
     */
    public function test_a_changed_engine_is_refused(): void
    {
        $this->ship("#!/bin/sh\ntouch '{$this->folder}/bin/ran'\n", hash('sha256', 'the real one'));

        $this->assertSame(Reason::EngineChanged, $this->failure($this->engine())->reason);
        $this->assertFileDoesNotExist("{$this->folder}/bin/ran");
    }

    /**
     * So is one without a checksum.
     */
    public function test_an_engine_without_a_checksum_is_refused(): void
    {
        $this->ship("#!/bin/sh\n", null);

        $this->assertSame(Reason::EngineChanged, $this->failure($this->engine())->reason);
    }

    /**
     * An incomplete install is named.
     */
    public function test_a_missing_engine_is_named(): void
    {
        $failure = $this->failure($this->engine());

        $this->assertSame(Reason::EngineMissing, $failure->reason);
        $this->assertTrue($failure->reason->isServerProblem());
    }

    /**
     * An engine that hangs is stopped.
     */
    public function test_a_slow_engine_is_stopped(): void
    {
        $this->ship("#!/bin/sh\nexec /bin/sleep 30\n");
        $started = microtime(true);

        $this->assertSame(Reason::TooSlow, $this->failure($this->engine(0.3))->reason);
        $this->assertLessThan(5, microtime(true) - $started);
    }

    /**
     * Output that is not a PDF is never handed on.
     */
    public function test_anything_but_a_pdf_is_a_failure(): void
    {
        $this->ship("#!/bin/sh\necho hello\n");

        $this->assertSame(Reason::Failed, $this->failure($this->engine())->reason);
    }

    /**
     * The engine sees none of the app's environment, where keys are kept.
     */
    public function test_the_engine_gets_no_environment(): void
    {
        putenv('METAMINT_TEST_SECRET=hush');
        $this->ship("#!/bin/sh\necho \"%PDF-[\$METAMINT_TEST_SECRET]\"\n");

        $this->assertSame("%PDF-[]\n", $this->engine()->render('x'));
        putenv('METAMINT_TEST_SECRET');
    }

    /**
     * An engine that lost its permission to run gets it back.
     */
    public function test_a_lost_permission_is_put_back(): void
    {
        $file = $this->ship("#!/bin/sh\necho '%PDF-ok'\n");
        chmod($file, 0644);

        $this->assertSame("%PDF-ok\n", $this->engine()->render('x'));
    }

    /**
     * Each kind of server has its engine, and others are told so.
     */
    public function test_each_server_has_its_engine(): void
    {
        $this->assertSame('metamint-pdf-linux-aarch64', Program::nameFor('Linux', 'aarch64'));
        $this->assertSame('metamint-pdf-macos-aarch64', Program::nameFor('Darwin', 'arm64'));

        foreach ([['Windows', 'AMD64'], ['Linux', 'x86_64'], ['Darwin', 'x86_64']] as [$system, $machine]) {
            try {
                Program::nameFor($system, $machine);
                $this->fail("{$system} on {$machine} has no engine");
            } catch (PdfException $exception) {
                $this->assertSame(Reason::UnsupportedServer, $exception->reason);
            }
        }
    }

    /**
     * A server that blocks proc_open is told so, in a PHP of its own.
     */
    public function test_a_server_that_blocks_programs_is_told_so(): void
    {
        $code = 'require "vendor/autoload.php"; try { (new MetaMint\Pdf\Engine)->render("x"); } catch (MetaMint\Pdf\PdfException $e) { echo $e->reason->value; }';
        $said = shell_exec('cd '.escapeshellarg(dirname(__DIR__)).' && '.escapeshellarg(PHP_BINARY).' -d disable_functions=proc_open -r '.escapeshellarg($code));

        $this->assertSame('programs_blocked', $said);
    }

    /**
     * When the shipped file cannot be made runnable, a checked copy is, and a
     * copy that was tampered with is replaced.
     */
    public function test_a_copy_is_made_and_checked(): void
    {
        $file = $this->ship("#!/bin/sh\necho '%PDF-ok'\n");
        $sum = hash_file('sha256', $file);
        $program = new Program("{$this->folder}/bin", "{$this->folder}/copies");
        $copy = (new \ReflectionMethod(Program::class, 'copy'))->invoke($program, $file, basename($file), $sum);

        $this->assertTrue(is_executable($copy));
        $this->assertSame($sum, hash_file('sha256', $copy));
        file_put_contents($copy, "#!/bin/sh\necho other\n");
        $this->assertSame($copy, (new \ReflectionMethod(Program::class, 'copy'))->invoke($program, $file, basename($file), $sum));
        $this->assertSame($sum, hash_file('sha256', $copy));
        $this->assertCount(1, glob("{$this->folder}/copies/*"));
    }

    /**
     * An engine that reads this test's folder.
     */
    private function engine(float $seconds = 10): Engine
    {
        return new Engine(seconds: $seconds, engines: "{$this->folder}/bin");
    }

    /**
     * Puts a stand-in where the engine is looked for, with its checksum, another or none.
     */
    private function ship(string $script, ?string $sum = ''): string
    {
        $name = Program::nameFor(PHP_OS_FAMILY, php_uname('m'));
        $file = "{$this->folder}/bin/{$name}";
        file_put_contents($file, $script);
        chmod($file, 0755);

        if ($sum !== null) {
            file_put_contents("{$this->folder}/bin/SHA256SUMS", ($sum ?: hash('sha256', $script))."  {$name}\n");
        }

        return $file;
    }

    /**
     * The failure of a render that must not succeed.
     */
    private function failure(Engine $engine, string $html = 'x', PageSetup $setup = new PageSetup): PdfException
    {
        try {
            $engine->render($html, $setup);
        } catch (PdfException $exception) {
            return $exception;
        }

        $this->fail('A PDF was made.');
    }
}
