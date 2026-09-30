<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Render de vistas PHP nativas (includes/partials) con layout opcional.
 * Plantillas en views/, sin motor de plantillas de terceros.
 */
final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/main'): string
    {
        $content = self::partial($template, $data);

        if ($layout === null) {
            return $content;
        }

        return self::partial($layout, $data + ['content' => $content]);
    }

    /** @return string */
    private static function partial(string $template, array $data): string
    {
        $file = dirname(__DIR__, 2) . '/views/' . $template . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException('Vista no encontrada: ' . $template);
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $file;

        return (string) ob_get_clean();
    }
}
