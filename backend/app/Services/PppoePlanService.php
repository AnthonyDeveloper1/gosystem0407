<?php

namespace App\Services;

class PppoePlanService
{
    public function calculateTotal(float $precioBase, float $igvPorcentaje): float
    {
        $igv = $precioBase * ($igvPorcentaje / 100);

        return round($precioBase + $igv, 2);
    }
}
