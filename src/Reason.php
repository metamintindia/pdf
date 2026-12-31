<?php

declare(strict_types=1);

namespace MetaMint\Pdf;

/**
 * Why no PDF was made.
 */
enum Reason: string
{
    case UnsupportedServer = 'unsupported_server';
    case EngineMissing = 'engine_missing';
    case EngineChanged = 'engine_changed';
    case ProgramsBlocked = 'programs_blocked';
    case TooSlow = 'too_slow';
    case WrongSetup = 'wrong_setup';
    case TooLarge = 'too_large';
    case TextCheckFailed = 'text_check_failed';
    case UnknownCharacters = 'unknown_characters';
    case Failed = 'failed';

    /**
     * The reason behind the number the engine ended with.
     */
    public static function fromExitCode(int $code): self
    {
        return match ($code) {
            2 => self::WrongSetup,
            3 => self::TooLarge,
            4 => self::TextCheckFailed,
            5 => self::UnknownCharacters,
            126, 127 => self::ProgramsBlocked,
            default => self::Failed,
        };
    }

    /**
     * Whether the server has to be put right, and not the page.
     */
    public function isServerProblem(): bool
    {
        return in_array($this, [self::UnsupportedServer, self::EngineMissing, self::EngineChanged, self::ProgramsBlocked], true);
    }
}
