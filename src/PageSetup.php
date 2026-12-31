<?php

declare(strict_types=1);

namespace MetaMint\Pdf;

/**
 * The paper and its margins, in millimetres. A page whose CSS names its own
 * paper or margins (`@page`) keeps those.
 */
final readonly class PageSetup
{
    /** @var array{top: float, right: float, bottom: float, left: float} */
    public array $margins;

    /**
     * Margins are given as [top, right, bottom, left] or by those names; one left out is 0.
     *
     * @param  array<int|string, int|float>  $margins
     */
    public function __construct(public float $width = 210, public float $height = 297, array $margins = [])
    {
        $sides = [];

        foreach (['top', 'right', 'bottom', 'left'] as $place => $side) {
            $sides[$side] = (float) ($margins[$side] ?? $margins[$place] ?? 0);
        }

        $this->margins = $sides;
    }

    /**
     * The setup as the engine reads it.
     */
    public function toJson(): string
    {
        return json_encode([
            'size' => ['width' => $this->width, 'height' => $this->height],
            'margins' => $this->margins,
        ], JSON_THROW_ON_ERROR);
    }
}
