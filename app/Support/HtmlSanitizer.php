<?php

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Cleans seller-written rich text (from CKEditor) before it is printed unescaped.
 */
class HtmlSanitizer
{
    private static ?HTMLPurifier $purifier = null;

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return self::purifier()->purify($html);
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('HTML.Allowed', 'p,br,hr,b,strong,i,em,u,s,ul,ol,li,h1,h2,h3,h4,blockquote,a[href],table,thead,tbody,tr,th,td');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
            $config->set('HTML.Nofollow', true);
            $config->set('Cache.SerializerPath', storage_path('framework/cache'));

            self::$purifier = new HTMLPurifier($config);
        }

        return self::$purifier;
    }
}
