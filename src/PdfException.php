<?php

declare(strict_types=1);

namespace MetaMint\Pdf;

use RuntimeException;

/**
 * No PDF was made. The reason says whether the page or the server is at fault.
 */
final class PdfException extends RuntimeException
{
    /**
     * A failure and its cause.
     */
    public function __construct(public readonly Reason $reason, string $message)
    {
        parent::__construct($message);
    }
}
