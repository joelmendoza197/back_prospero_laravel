<?php
namespace App\Support;

use App\Models\CierreMes;
use App\Models\Ingreso;
use App\Models\Presupuesto;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Utilidades por mes (YYYY-MM): nombre, cierre y saldo disponible para presupuestar.
 */
class Meses
{
    private const NOMBRES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
        'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    public static function nombre(string $mes): string
    {
        [$y, $m] = explode('-', $mes);
        return ucfirst(self::NOMBRES[(int) $m - 1]) . " $y";
    }

    public static function de($fecha): string
    {
        return Carbon::parse($fecha)->format('Y-m');
    }

    public static function siguiente(string $mes): string
    {
        return Carbon::createFromFormat('Y-m-d', "$mes-01")->addMonth()->format('Y-m');
    }

    public static function cerrado(int $userId, string $mes): bool
    {
        return CierreMes::where('user_id', $userId)->where('mes', $mes)->exists();
    }

    /** Corta la petición con 422 si el mes está cerrado. */
    public static function asegurarAbierto(int $userId, string ...$meses): void
    {
        foreach (array_unique($meses) as $mes) {
            if (self::cerrado($userId, $mes)) {
                throw new HttpResponseException(response()->json([
                    'message' => self::nombre($mes) . ' está cerrado. Reábrelo desde Presupuestos para modificarlo.',
                    'code'    => 'mes_cerrado',
                ], 422));
            }
        }
    }

    /** Todo lo que entró en el mes (ingresos, retiros de ahorro y saldo del mes anterior). */
    public static function entradas(int $userId, string $mes): float
    {
        $ini = "$mes-01";
        $fin = Carbon::parse($ini)->endOfMonth()->toDateString();
        return round((float) Ingreso::where('user_id', $userId)->whereBetween('fecha', [$ini, $fin])->sum('monto'), 2);
    }

    public static function asignado(int $userId, string $mes): float
    {
        return round((float) Presupuesto::where('user_id', $userId)->where('mes', $mes)->sum('monto_asignado'), 2);
    }

    /** Saldo para presupuestar: entradas - asignado. */
    public static function disponible(int $userId, string $mes): float
    {
        return round(self::entradas($userId, $mes) - self::asignado($userId, $mes), 2);
    }
}
