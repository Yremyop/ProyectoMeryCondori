<?php

namespace App\Support;

use App\Models\Venta;
use Illuminate\Support\Collection;

class Pdfs
{
    private static function bs($n): string
    {
        return 'Bs ' . number_format((float) $n, 2, '.', ',');
    }

    public static function factura(Venta $venta): string
    {
        $venta->loadMissing(['cliente', 'usuario', 'detalles.producto']);
        $pdf = new SimplePdf();

        $pdf->texto(50, 760, 'Comprobante de venta', 16);
        $pdf->texto(50, 740, 'Nº: #' . $venta->id);
        $pdf->texto(50, 725, 'Fecha: ' . $venta->fecha->format('Y-m-d'));
        $pdf->texto(380, 740, 'Bordados T&O');
        $pdf->texto(380, 725, 'Atendido por: ' . ($venta->usuario->nombre ?? 'Sistema'));
        if (Venta::esFormaPagoMixta($venta->forma_pago)) {
            $digital = $venta->forma_pago === 'QR-Efectivo' ? 'QR' : 'Transacción';
            $pdf->texto(380, 710, 'Forma de pago: ' . $digital . ' + Efectivo');
            $pdf->texto(380, 695, $digital . ' Bs ' . number_format((float) $venta->monto_pago_digital, 2)
                . ' + Efectivo Bs ' . number_format((float) $venta->monto_pago_efectivo, 2));
        } else {
            $pdf->texto(380, 710, 'Forma de pago: ' . $venta->forma_pago_detalle);
        }
        $pdf->texto(50, 690, 'Cliente: ' . ($venta->nombre_cliente ?? 'Cliente'));
        $yDatoCliente = 675;
        $pdf->texto(50, $yDatoCliente, 'NIT: ' . ($venta->documento_cliente ?: '—'));
        $yDatoCliente -= 15;
        if ($venta->telefono_cliente) {
            $pdf->texto(50, $yDatoCliente, 'Tel: ' . $venta->telefono_cliente);
        }

        $encabezado = function () use ($pdf, &$y) {
            $pdf->linea(50, $y + 22, 560, $y + 22);
            $pdf->texto(50, $y + 8, 'Producto');
            $pdf->texto(230, $y + 8, 'Cant.');
            $pdf->texto(320, $y + 8, 'P. unit.');
            $pdf->texto(470, $y + 8, 'Subtotal');
            $pdf->linea(50, $y - 4, 560, $y - 4);
        };

        $y = 640;
        $encabezado();
        $y -= 24;

        foreach ($venta->detalles as $d) {
            if ($y < 110) {
                $pdf->nuevaPagina();
                $y = 740;
                $encabezado();
                $y -= 24;
            }
            $pdf->texto(50, $y, mb_substr($d->producto->nombre ?? 'Producto', 0, 48));
            $pdf->texto(230, $y, (string) $d->cantidad);
            $pdf->texto(320, $y, self::bs($d->precio_unitario));
            $pdf->texto(470, $y, self::bs($d->subtotal));
            $y -= 16;
        }

        $pdf->linea(50, $y - 6, 560, $y - 6);
        if ($venta->descuento > 0) {
            $pdf->texto(430, $y - 24, 'Descuento: -' . self::bs($venta->descuento));
            $y -= 16;
        }
        $pdf->texto(430, $y - 24, 'Total: ' . self::bs($venta->total), 12);
        $pdf->texto(50, $y - 24, 'Gracias por su compra.');
        $venta->loadMissing('pedido');
        if ($venta->pedido) {
            $pdf->texto(430, $y - 42, 'Adelanto (pedido #' . $venta->pedido->id . '): -' . self::bs($venta->pedido->adelanto));
            $pdf->texto(430, $y - 58, 'Saldo cobrado: ' . self::bs(max(0, $venta->total - $venta->pedido->adelanto)), 12);
        }
        if ($venta->anulada) {
            $pdf->texto(50, $y - 44, 'VENTA ANULADA el ' . $venta->anulada_at->format('d/m/Y H:i'), 12);
        }

        return $pdf->salida();
    }

    /** @param Collection $ventas ventas con cliente y detalles.producto cargados */
    public static function historial(Collection $ventas): string
    {
        $pdf = new SimplePdf();
        $cabecera = function () use ($pdf) {
            $pdf->texto(50, 760, 'Historial de ventas', 16);
            $pdf->texto(50, 742, 'Generado: ' . now()->format('d/m/Y H:i'));
            $pdf->linea(50, 730, 560, 730);
        };
        $cabecera();

        $y = 705;
        foreach ($ventas as $v) {
            if ($y < 70) {
                $pdf->nuevaPagina();
                $cabecera();
                $y = 705;
            }
            $items = $v->detalles->map(fn ($d) => $d->cantidad . 'x ' . ($d->producto->nombre ?? ''))->implode(', ');
            $linea = $v->id . ' | ' . ($v->nombre_cliente ?? '') . ' | ' . $v->fecha->format('Y-m-d') . ' | ' . $items;
            $pdf->texto(50, $y, mb_substr($linea, 0, 100), 8);
            $pdf->texto(470, $y, $v->anulada ? 'ANULADA' : self::bs($v->total), 8);
            $y -= 15;
        }

        $pdf->linea(50, 60, 560, 60);
        $pdf->texto(50, 40, 'Total de ventas registradas: ' . $ventas->count());

        return $pdf->salida();
    }
}
