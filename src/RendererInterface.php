<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP;

interface RendererInterface
{
    /**
     * MIME type of the render() output, used in data URIs and HTTP responses.
     */
    public function getContentType(): string;

    /**
     * The renderer adds the quiet zone itself: $matrix holds only the symbol. It can ignore
     * options that its format cannot express.
     *
     * @throws Exception\RenderException when the renderer cannot draw the matrix with these options
     * @throws Exception\InvalidConfigurationException when the image would be too large
     */
    public function render(Matrix $matrix, RenderOptions $options): string;
}
