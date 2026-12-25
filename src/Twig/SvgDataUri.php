<?php
namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Renders a stored SVG document as a data-URI so it can be embedded via <img>.
 *
 * SVGs loaded through an <img> element cannot execute script or load external
 * resources in modern browsers, which contains stored XSS through
 * user-uploaded BIMI logos even if the upload validation is bypassed.
 */
class SvgDataUri extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('svg_data_uri', [$this, 'svgDataUri']),
        ];
    }

    public function svgDataUri($svg): string
    {
        if (empty($svg)) {
            return '';
        }

        return 'data:image/svg+xml;base64,' . base64_encode((string) $svg);
    }
}