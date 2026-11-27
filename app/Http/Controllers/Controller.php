<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Resolve validated table row limit (default 20, options 20 / 50 / 100).
     */
    protected function resolvePerPage(Request $request, array $allowed = [20, 50, 100], int $default = 20): int
    {
        $requested = (int) $request->query('per_page', $default);

        return in_array($requested, $allowed, true) ? $requested : $default;
    }
}
