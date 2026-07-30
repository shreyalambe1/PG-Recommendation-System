<?php

if (!function_exists('pgGoogleMapsReadEnvValue')) {
    function pgGoogleMapsReadEnvValue(string $key): string
    {
        $value = getenv($key);
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        $envPath = dirname(__DIR__) . '/.env';
        if (!is_readable($envPath)) {
            return '';
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return '';
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$envKey, $envValue] = array_map('trim', explode('=', $line, 2));
            if ($envKey !== $key) {
                continue;
            }

            return trim($envValue, "\"'");
        }

        return '';
    }
}

if (!defined('GOOGLE_MAPS_API_KEY')) {
    $configuredGoogleMapsApiKey = pgGoogleMapsReadEnvValue('GOOGLE_MAPS_API_KEY');
    if ($configuredGoogleMapsApiKey === '') {
        $configuredGoogleMapsApiKey = 'PASTE_API_KEY_HERE';
    }

    define('GOOGLE_MAPS_API_KEY', $configuredGoogleMapsApiKey);
}
