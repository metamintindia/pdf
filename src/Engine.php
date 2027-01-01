<?php

declare(strict_types=1);

namespace MetaMint\Pdf;

use InvalidArgumentException;

/**
 * Turns a print page's HTML into a PDF. The page must hold everything it
 * shows: pictures as `data:` addresses and styles in `<style>`. Nothing is
 * fetched and no script runs.
 */
final readonly class Engine
{
    private Program $program;

    /**
     * `$copies` is a private folder of the app, used only when a deploy
     * dropped the engine's permission to run. `$seconds` is the longest one PDF may take.
     */
    public function __construct(?string $copies = null, private float $seconds = 60, ?string $engines = null)
    {
        $this->program = new Program($engines ?? dirname(__DIR__).'/bin', $copies);
    }

    /**
     * The PDF of a page. A long page is better handed over as an open file
     * (`tmpfile()`), which is read from its start and never held in PHP's memory.
     *
     * @param  string|resource  $html
     *
     * @throws PdfException
     */
    public function render(mixed $html, PageSetup $setup = new PageSetup): string
    {
        if (! is_string($html) && ! is_resource($html)) {
            throw new InvalidArgumentException('The page must be text or an open file.');
        }

        if (! function_exists('proc_open')) {
            throw new PdfException(Reason::ProgramsBlocked, 'This server does not let PHP start a program (proc_open is turned off), so no PDF can be made.');
        }

        $page = is_string($html) ? $this->file($html) : $html;

        if (@fflush($page) === false || ! @rewind($page)) {
            throw new PdfException(Reason::Failed, 'The page cannot be read from its start.');
        }

        [$out, $errors] = [$this->file(), $this->file()];
        $process = @proc_open([$this->program->path(), '-', $setup->toJson(), '-'], [$page, $out, $errors], $pipes, null, []);

        if (! is_resource($process)) {
            throw new PdfException(Reason::ProgramsBlocked, 'This server refused to start the PDF engine.');
        }

        $code = $this->wait($process);
        $pdf = $this->contents($out);

        if ($code === 0 && str_starts_with($pdf, '%PDF-')) {
            return $pdf;
        }

        $said = trim($this->contents($errors));

        throw new PdfException(Reason::fromExitCode($code), $said !== '' ? $said : "The PDF engine stopped without a word (code {$code}).");
    }

    /**
     * Waits for the engine and gives the number it ended with.
     *
     * @param  resource  $process
     */
    private function wait($process): int
    {
        $until = microtime(true) + $this->seconds;
        $pause = 500;

        while (($status = proc_get_status($process))['running']) {
            if (microtime(true) > $until) {
                proc_terminate($process, 9);
                proc_close($process);

                throw new PdfException(Reason::TooSlow, "The PDF took longer than {$this->seconds} seconds, so it was stopped.");
            }

            usleep($pause);
            $pause = min($pause * 2, 10_000);
        }

        proc_close($process);

        return $status['signaled'] ? 128 + $status['termsig'] : $status['exitcode'];
    }

    /**
     * An unnamed temporary file only this process can read.
     *
     * @return resource
     */
    private function file(string $contents = '')
    {
        $file = @tmpfile();

        if ($file === false || fwrite($file, $contents) !== strlen($contents) || ! rewind($file)) {
            throw new PdfException(Reason::Failed, 'The server has no room for a temporary file.');
        }

        return $file;
    }

    /**
     * Everything in a file.
     *
     * @param  resource  $file
     */
    private function contents($file): string
    {
        rewind($file);

        return (string) stream_get_contents($file);
    }
}
