<?php

declare(strict_types=1);

namespace MetaMint\Pdf;

/**
 * Finds the engine for this server and makes sure it is the one that was shipped.
 */
final class Program
{
    /** @var array<string, string> */
    private static array $ready = [];

    /**
     * `$folder` holds the shipped engines and their SHA256SUMS. `$copies` is a
     * private folder of the app where a runnable copy may be kept.
     */
    public function __construct(private readonly string $folder, private readonly ?string $copies = null) {}

    /**
     * The path of an engine that may be run.
     */
    public function path(): string
    {
        $key = $this->folder.'|'.$this->copies;

        if (isset(self::$ready[$key]) && is_file(self::$ready[$key])) {
            return self::$ready[$key];
        }

        return self::$ready[$key] = $this->find();
    }

    /**
     * The name of the engine for a system and a processor.
     */
    public static function nameFor(string $system, string $machine): string
    {
        $isArm = in_array(strtolower($machine), ['aarch64', 'arm64'], true);

        return match (true) {
            $isArm && $system === 'Linux' => 'metamint-pdf-linux-aarch64',
            $isArm && $system === 'Darwin' => 'metamint-pdf-macos-aarch64',
            default => throw new PdfException(Reason::UnsupportedServer, "There is no PDF engine for {$system} on {$machine}; it needs an ARM processor."),
        };
    }

    /**
     * Checks the shipped engine and, when it lost its permission to run, the copy.
     */
    private function find(): string
    {
        $name = self::nameFor(PHP_OS_FAMILY, php_uname('m'));
        $shipped = "{$this->folder}/{$name}";

        if (! is_file($shipped)) {
            throw new PdfException(Reason::EngineMissing, "The PDF engine is missing: {$shipped}. Install the package again.");
        }

        $sum = $this->sumOf($name);

        if (! $this->isIntact($shipped, $sum)) {
            throw new PdfException(Reason::EngineChanged, "The PDF engine is not the one that was shipped: {$shipped}. Install the package again.");
        }

        if (is_executable($shipped) || (@chmod($shipped, 0755) && $this->isRunnable($shipped))) {
            return $shipped;
        }

        return $this->copy($shipped, $name, $sum);
    }

    /**
     * A copy with permission to run, kept under a name that changes with the engine.
     */
    private function copy(string $shipped, string $name, string $sum): string
    {
        if ($this->copies === null) {
            throw new PdfException(Reason::ProgramsBlocked, "The PDF engine may not be run: {$shipped}. Give it permission to run, or name a folder for a copy.");
        }

        $copy = "{$this->copies}/{$name}-".substr($sum, 0, 16);

        if ($this->isIntact($copy, $sum) && is_executable($copy)) {
            return $copy;
        }

        $draft = "{$copy}.".bin2hex(random_bytes(6));
        $made = (is_dir($this->copies) || @mkdir($this->copies, 0700, true) || is_dir($this->copies))
            && @copy($shipped, $draft)
            && @chmod($draft, 0700)
            && $this->isIntact($draft, $sum)
            && @rename($draft, $copy);

        if (! $made || ! $this->isRunnable($copy)) {
            @unlink($draft);

            throw new PdfException(Reason::ProgramsBlocked, "A runnable copy of the PDF engine could not be made in {$this->copies}.");
        }

        return $copy;
    }

    /**
     * The shipped SHA-256 of an engine.
     */
    private function sumOf(string $name): string
    {
        $list = is_file("{$this->folder}/SHA256SUMS") ? (string) file_get_contents("{$this->folder}/SHA256SUMS") : '';

        if (preg_match('/^([0-9a-f]{64})  '.preg_quote($name, '/').'$/m', $list, $found) !== 1) {
            throw new PdfException(Reason::EngineChanged, "The PDF engine's checksum is missing from {$this->folder}/SHA256SUMS. Install the package again.");
        }

        return $found[1];
    }

    /**
     * Whether a file is exactly the shipped one.
     */
    private function isIntact(string $file, string $sum): bool
    {
        return is_file($file) && hash_equals($sum, (string) @hash_file('sha256', $file));
    }

    /**
     * Whether a file may be run, asked afresh.
     */
    private function isRunnable(string $file): bool
    {
        clearstatcache(true, $file);

        return is_executable($file);
    }
}
