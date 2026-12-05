<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Support\Pdfs;
use Illuminate\Http\Request;

class FacturaController extends Controller
{
    public function show(Request $request, Venta $venta)
    {
        $venta->load(['cliente', 'usuario', 'detalles.producto']);

        return view('facturas.show', [
            'venta' => $venta,
            'imprimir' => $request->boolean('print'),
            'cerrarModalVenta' => $request->boolean('venta_directa') || $request->boolean('venta_pedido'),
        ]);
    }

    public function pdf(Venta $venta)
    {
        return response(Pdfs::factura($venta), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="comprobante_' . $venta->id . '.pdf"',
        ]);
    }
}
