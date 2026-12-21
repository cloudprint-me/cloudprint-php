<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\PrintLimits;
use InvalidArgumentException;

final readonly class PrintOptions
{
    public function __construct(
        public int $copies = 1,
        public PrintIntent $intent = PrintIntent::Document,
        public ColorMode $colorMode = ColorMode::Default,
        public DuplexMode $duplexMode = DuplexMode::Default,
        public ?float $mediaWidthMm = null,
        public ?float $mediaHeightMm = null,
        public ?int $dpi = null,
        public ScaleMode $scaleMode = ScaleMode::None,
        public Orientation $orientation = Orientation::Default,
        public float $offsetXMm = 0,
        public float $offsetYMm = 0,
        public float $marginTopMm = 0,
        public float $marginRightMm = 0,
        public float $marginBottomMm = 0,
        public float $marginLeftMm = 0,
    ) {
        self::checkRange($copies, PrintLimits::COPIES, 'Copies');
        if (($mediaWidthMm === null) !== ($mediaHeightMm === null)) {
            throw new InvalidArgumentException('Specify both media width and height.');
        }
        if ($dpi !== null) {
            self::checkRange($dpi, PrintLimits::DPI, 'DPI');
        }
        foreach ([$mediaWidthMm, $mediaHeightMm] as $size) {
            if ($size !== null) {
                self::checkRange($size, PrintLimits::MEDIA, 'Media dimensions', ' mm');
            }
        }
        foreach ([$offsetXMm, $offsetYMm] as $offset) {
            self::checkRange($offset, PrintLimits::OFFSET, 'Offsets', ' mm');
        }
        foreach ([$marginTopMm, $marginRightMm, $marginBottomMm, $marginLeftMm] as $margin) {
            self::checkRange($margin, PrintLimits::MARGIN, 'Margins', ' mm');
        }
    }

    /** @param array{int, int} $range */
    private static function checkRange(int|float $value, array $range, string $name, string $unit = ''): void
    {
        [$min, $max] = $range;
        if (!is_finite($value) || $value < $min || $value > $max) {
            throw new InvalidArgumentException("$name must be between $min and $max$unit.");
        }
    }

    /**
     * @internal
     * @return array<string, string|int|float>
     */
    public function payload(): array
    {
        return array_filter([
            'copies' => $this->copies,
            'intent' => $this->intent->value,
            'color_mode' => $this->colorMode->value,
            'duplex_mode' => $this->duplexMode->value,
            'media_width_mm' => $this->mediaWidthMm,
            'media_height_mm' => $this->mediaHeightMm,
            'dpi' => $this->dpi,
            'scale_mode' => $this->scaleMode->value,
            'orientation' => $this->orientation->value,
            'offset_x_mm' => $this->offsetXMm,
            'offset_y_mm' => $this->offsetYMm,
            'margin_top_mm' => $this->marginTopMm,
            'margin_right_mm' => $this->marginRightMm,
            'margin_bottom_mm' => $this->marginBottomMm,
            'margin_left_mm' => $this->marginLeftMm,
        ], static fn ($value) => $value !== null);
    }
}
