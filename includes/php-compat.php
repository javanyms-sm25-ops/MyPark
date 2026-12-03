<?php

// XAMPP's PHP 8.0 predates the native list check.
if (!function_exists('array_is_list')) {
    function array_is_list(array $array): bool {
        $index = 0;
        foreach ($array as $key => $value) {
            if ($key !== $index++) return false;
        }
        return true;
    }
}
