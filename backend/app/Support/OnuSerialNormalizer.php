<?php

namespace App\Support;

class OnuSerialNormalizer
{
    /**
     * @return array<int, string>
     */
    public static function candidates(string $raw): array
    {
        $raw = self::sanitize($raw);
        if ($raw === '') {
            return [];
        }

        $set = [$raw];

        $vendor = self::gponHexToVendor($raw);
        if ($vendor !== null) {
            $set[] = $vendor;
        }

        $hex = self::vendorToGponHex($raw);
        if ($hex !== null) {
            $set[] = $hex;
        }

        $external = preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? '';
        if ($external !== '' && $external !== $raw) {
            $set[] = strtoupper($external);
        }

        return array_values(array_unique(array_filter($set)));
    }

    public static function primary(string $raw): string
    {
        $raw = self::sanitize($raw);
        $vendor = self::gponHexToVendor($raw);

        return $vendor ?? $raw;
    }

    public static function matches(string $left, string $right): bool
    {
        if ($left === '' || $right === '') {
            return false;
        }

        $leftSet = array_flip(self::candidates($left));

        foreach (self::candidates($right) as $candidate) {
            if (isset($leftSet[$candidate])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Convierte SN GPON hex (16 chars) a formato vendor (ej. 48575443F35191AB → HWTCF35191AB).
     */
    public static function gponHexToVendor(string $hex): ?string
    {
        $hex = self::sanitize($hex);
        if (! preg_match('/^[0-9A-F]{16}$/', $hex)) {
            return null;
        }

        $prefixHex = substr($hex, 0, 8);
        $suffix = substr($hex, 8);
        $ascii = '';

        for ($i = 0; $i < 8; $i += 2) {
            $byte = hexdec(substr($prefixHex, $i, 2));
            if ($byte < 32 || $byte > 126) {
                return null;
            }
            $ascii .= chr($byte);
        }

        return strtoupper($ascii . $suffix);
    }

    /**
     * Convierte formato vendor a SN GPON hex (inverso).
     */
    public static function vendorToGponHex(string $vendor): ?string
    {
        $vendor = self::sanitize($vendor);
        if (! preg_match('/^[A-Z]{4}[A-Z0-9]{8}$/', $vendor)) {
            return null;
        }

        $prefix = substr($vendor, 0, 4);
        $suffix = substr($vendor, 4);
        $hex = '';

        for ($i = 0; $i < 4; $i++) {
            $hex .= str_pad(dechex(ord($prefix[$i])), 2, '0', STR_PAD_LEFT);
        }

        return strtoupper($hex . $suffix);
    }

    public static function sanitize(string $value): string
    {
        $value = strtoupper(trim($value));
        $value = preg_replace('/^(?:SN|SERIAL|ESN)[=:\s#-]*/i', '', $value) ?? $value;

        return strtoupper(trim(preg_replace('/[\s\-:]/', '', $value) ?? ''));
    }

    public static function isLikelyOnuSerial(string $value): bool
    {
        $sn = self::sanitize($value);
        if ($sn === '' || strlen($sn) < 12) {
            return false;
        }

        if (preg_match('/^(?:HTTP|WIFI|WPA|SSID|WLAN|PROD|USER|PASS|E216576)/i', $sn)) {
            return false;
        }

        if (preg_match('/^[0-9]{8,14}$/', $sn)) {
            return false;
        }

        if (preg_match('/^[0-9A-F]{12}$/', $sn)) {
            return false;
        }

        if (preg_match('/^[0-9A-F]{16}$/', $sn)) {
            return true;
        }

        if (preg_match('/^[A-Z]{4}[A-Z0-9]{8,12}$/', $sn)) {
            return true;
        }

        return false;
    }

    /**
     * Extrae un posible SN de contenido QR/barcode arbitrario.
     */
    public static function extractFromScan(string $content): string
    {
        $content = trim($content);
        if ($content === '') {
            return '';
        }

        $sanitized = self::sanitize($content);
        if (self::isLikelyOnuSerial($sanitized)) {
            return self::primary($sanitized);
        }

        if (preg_match('/(?:SN|SERIAL|ESN)[=:\s#-]+([A-Z0-9\-]{8,24})/i', $content, $m)) {
            $fromLabel = self::primary($m[1]);
            if (self::isLikelyOnuSerial($fromLabel)) {
                return $fromLabel;
            }
        }

        if (preg_match('/\b(ZTEG[\-]?[A-F0-9]{8})\b/i', $content, $m)) {
            $zte = self::primary($m[1]);
            if (self::isLikelyOnuSerial($zte)) {
                return $zte;
            }
        }

        if (preg_match('/([0-9A-F]{16})/i', $content, $m)) {
            $hex = self::primary($m[1]);
            if (self::isLikelyOnuSerial($hex)) {
                return $hex;
            }
        }

        if (preg_match_all('/([A-Z]{4}[A-Z0-9]{8,12})/i', $content, $matches)) {
            $best = '';
            foreach ($matches[1] as $candidate) {
                $normalized = self::primary($candidate);
                if (! self::isLikelyOnuSerial($normalized)) {
                    continue;
                }

                if (strlen($normalized) > strlen($best)) {
                    $best = $normalized;
                }
            }

            if ($best !== '') {
                return $best;
            }
        }

        return self::isLikelyOnuSerial($sanitized) ? self::primary($sanitized) : '';
    }
}
