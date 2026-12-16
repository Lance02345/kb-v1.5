<?php

if (!function_exists('share_image_url')) {
    /**
     * Link-preview image for a stored photo, e.g. "photos/front_img_1.jpg".
     */
    function share_image_url(?string $path): string
    {
        $path = ltrim((string) $path, '/');

        if (!preg_match('#^(photos|garages)/[^/]+$#', $path)) {
            return asset('images/king2.png');
        }

        return route('share.preview', ['directory' => dirname($path), 'file' => basename($path)]);
    }
}

if (!function_exists('format_currency')) {
    /**
     * Format a number as Kenyan shillings with grouped thousands.
     */
    function format_currency($value, int $decimals = 0): string
    {
        $amount = max(0, (float) $value);
        $formatted = number_format($amount, $decimals, '.', ',');
        return 'Ksh ' . $formatted;
    }
}
