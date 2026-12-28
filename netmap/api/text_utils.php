<?php
declare(strict_types=1);

function netmapCapitalizeFirst(string $value): string
{
    $value = trim($value);
    if ($value === '') return '';

    if (preg_match('/\S/u', $value, $match, PREG_OFFSET_CAPTURE)) {
        $offset = $match[0][1];
        $first = function_exists('mb_substr')
            ? mb_substr(substr($value, $offset), 0, 1, 'UTF-8')
            : substr($value, $offset, 1);
        $upper = function_exists('mb_strtoupper') ? mb_strtoupper($first, 'UTF-8') : strtoupper($first);
        return substr($value, 0, $offset) . $upper . substr($value, $offset + strlen($first));
    }

    return $value;
}
