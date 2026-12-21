<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Turn a comma-separated value list into named placeholders (":prefix0,:prefix1")
     * and add the values to $bindings.
     */
    protected function bindList(string $prefix, string $csv, array &$bindings): string
    {
        $placeholders = [];

        foreach (explode(',', $csv) as $i => $value) {
            $bindings[$prefix.$i] = $value;
            $placeholders[] = ':'.$prefix.$i;
        }

        return implode(',', $placeholders);
    }

    /**
     * Column names cannot be bound, so only allow plain identifiers.
     */
    protected function safeColumn(string $column): string
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $column)) {
            abort(400, 'Invalid qualifier');
        }

        return $column;
    }
}
