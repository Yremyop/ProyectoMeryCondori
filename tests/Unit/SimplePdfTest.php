<?php

namespace Tests\Unit;

use App\Support\SimplePdf;
use PHPUnit\Framework\TestCase;

class SimplePdfTest extends TestCase
{
    public function test_genera_pdf_valido_de_varias_paginas(): void
    {
        $pdf = new SimplePdf();
        $pdf->texto(50, 700, 'Ñandú (prueba) \\ ok');
        $pdf->nuevaPagina();
        $pdf->texto(50, 700, 'Página 2');
        $salida = $pdf->salida();

        $this->assertStringStartsWith('%PDF-1.4', $salida);
        $this->assertStringContainsString('/Count 2', $salida);
        $this->assertStringEndsWith('%%EOF', $salida);
    }

    public function test_genera_pagina_horizontal_para_tablas_de_reportes(): void
    {
        $pdf = new SimplePdf(true);
        $pdf->texto(24, 580, 'Reporte');

        $this->assertStringContainsString('/MediaBox [0 0 792 612]', $pdf->salida());
    }

    public function test_incluye_la_marca_de_hilo_en_el_contenido_pdf(): void
    {
        $pdf = new SimplePdf(true);
        $pdf->marca(24, 580);

        $this->assertStringContainsString('26 593 m', $pdf->salida());
    }
}
