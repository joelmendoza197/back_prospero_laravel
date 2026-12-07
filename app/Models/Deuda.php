<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Deuda extends Model
{
    protected $fillable = [
        'user_id', 'nombre', 'valor_total', 'fecha_inicio',
        'meses', 'tipo', 'tasa_anual', 'metodo'
    ];

    protected $casts = [
        'valor_total' => 'float',
        'tasa_anual'  => 'float',
        'fecha_inicio' => 'date',
    ];

    // Se envían siempre: el pendiente incluye los intereses de la tabla de amortización
    protected $appends = ['total_a_pagar', 'pagado', 'pendiente', 'pagada'];

    /** Suma de todas las cuotas (capital + intereses). */
    public function getTotalAPagarAttribute(): float
    {
        $total = 0.0;
        for ($n = 1; $n <= (int) $this->meses; $n++) {
            $total += $this->cuota($n);
        }
        return round($total, 2);
    }

    public function getPagadoAttribute(): float
    {
        $suma = $this->relationLoaded('pagos') ? $this->pagos->sum('monto_pagado') : $this->pagos()->sum('monto_pagado');
        return round((float) $suma, 2);
    }

    public function getPendienteAttribute(): float
    {
        return max(0, round($this->total_a_pagar - $this->pagado, 2));
    }

    public function getPagadaAttribute(): bool
    {
        return $this->pendiente <= 0.009;
    }

    /**
     * Máximo que se puede pagar ahora. Si se edita un pago existente, su monto anterior vuelve a contar.
     */
    public function maximoPago(float $montoAnterior = 0): float
    {
        return round($this->pendiente + $montoAnterior, 2);
    }

    public function pagos()
    {
        return $this->hasMany(DeudaPago::class);
    }

    /** Valor de la cuota $n según la tabla de amortización (misma fórmula que el frontend). */
    public function cuota(int $n): float
    {
        $P = (float) $this->valor_total;
        $meses = max(1, (int) $this->meses);
        if ($this->tipo !== 'con_interes' || !$this->tasa_anual) {
            return round($P / $meses, 2);
        }
        $r = $this->tasa_anual / 100 / 12;
        if ($this->metodo === 'aleman') {
            $capital = $P / $meses;
            $saldo = $P - $capital * ($n - 1);
            return round($capital + $saldo * $r, 2);
        }
        // Francés: cuota fija
        return round($P * $r * pow(1 + $r, $meses) / (pow(1 + $r, $meses) - 1), 2);
    }

    /** Primera cuota sin pagar (null si ya se pagaron todas). Puede ignorar el pago de un gasto. */
    public function proximaCuota(?int $ignorarGasto = null): ?int
    {
        $pagadas = $this->pagos()
            ->when($ignorarGasto, fn ($q) => $q->where(fn ($w) => $w->whereNull('gasto_id')->orWhere('gasto_id', '!=', $ignorarGasto)))
            ->pluck('numero_cuota')->all();
        for ($n = 1; $n <= $this->meses; $n++) {
            if (!in_array($n, $pagadas)) {
                return $n;
            }
        }
        return null;
    }
}