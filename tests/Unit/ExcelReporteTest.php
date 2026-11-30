<?php

namespace Tests\Unit;

use App\Support\ExcelReporte;
use Tests\TestCase;

class ExcelReporteTest extends TestCase
{
    /** Lee el ZIP "stored" que genera ExcelReporte: [nombre => contenido]. */
    private function archivos(string $zip): array
    {
        $fin = strrpos($zip, "PK\x05\x06");
        $eocd = unpack('Vsig/vd/vdc/ve/vtotal/Vtam/Vinicio', substr($zip, $fin, 22));
        $archivos = [];
        $p = $eocd['inicio'];
        for ($i = 0; $i < $eocd['total']; $i++) {
            $c = unpack('Vsig/vhecho/vnecesita/vflags/vmetodo/vhora/vfecha/Vcrc/Vcomp/Vtam/vnombre/vextra/vcoment/vdisco/vint/Vext/Voffset', substr($zip, $p, 46));
            $nombre = substr($zip, $p + 46, $c['nombre']);
            $l = unpack('vnombre/vextra', substr($zip, $c['offset'] + 26, 4));
            $contenido = substr($zip, $c['offset'] + 30 + $l['nombre'] + $l['extra'], $c['tam']);
            $this->assertSame(0, $c['metodo']);
            $this->assertSame($c['crc'], crc32($contenido), "CRC de $nombre");
            $archivos[$nombre] = $contenido;
            $p += 46 + $c['nombre'];
        }

        return $archivos;
    }

    public function test_genera_xlsx_con_titulo_tabla_con_formato_y_graficos_de_torta(): void
    {
        $datos = [];
        foreach (range(1, 10) as $i) {
            $datos["Categoría $i"] = 11 - $i;
        }
        $xlsx = ExcelReporte::generar(
            'Reporte mensual mes de noviembre', '01/11/2026 al 30/11/2026',
            ['Fecha', 'Cliente', 'Cantidad', 'Subtotal (Bs)'],
            [['01/11/2026', 'Juan & Cía', 2, 30.5], ['02/11/2026', '=1+1', 1, 10.0]],
            [['Ventas', 2], ['Ingresos totales (Bs)', 40.5]],
            ['TOTAL', '', 3, 40.5],
            [['titulo' => 'Ingresos por categoría (Bs)', 'datos' => $datos], ['titulo' => 'Vacío', 'datos' => []]]
        );

        $a = $this->archivos($xlsx);
        foreach (['[Content_Types].xml', 'xl/workbook.xml', 'xl/styles.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml', 'xl/drawings/drawing1.xml', 'xl/charts/chart1.xml'] as $parte) {
            $this->assertArrayHasKey($parte, $a);
            $this->assertNotFalse(simplexml_load_string($a[$parte]), "$parte no es XML válido");
        }
        $this->assertArrayNotHasKey('xl/charts/chart2.xml', $a); // un gráfico sin datos no se dibuja

        $hoja = $a['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('Bordados T&amp;O', $hoja);
        $this->assertStringContainsString('Periodo: 01/11/2026 al 30/11/2026', $hoja);
        $this->assertStringContainsString('Generado: ', $hoja);
        $this->assertStringContainsString('<v>30.5</v>', $hoja);
        $this->assertStringContainsString('t="inlineStr"><is><t xml:space="preserve">=1+1</t>', $hoja); // texto, no fórmula
        $this->assertStringContainsString('<autoFilter ref="A9:D11"/>', $hoja);
        $this->assertStringContainsString('<mergeCell ref="A12:B12"/>', $hoja); // etiqueta TOTAL sobre las columnas vacías
        $this->assertStringContainsString('orientation="landscape"', $hoja);

        $chart = $a['xl/charts/chart1.xml'];
        $this->assertStringContainsString('<c:pieChart>', $chart);
        $this->assertStringContainsString('<c:v>Otros</c:v>', $chart);
        $this->assertSame(8, substr_count($chart, '<c:dPt>')); // 7 mayores + "Otros"
    }

    public function test_sin_datos_no_agrega_hoja_de_graficos(): void
    {
        $a = $this->archivos(ExcelReporte::generar('Reporte General', 'Todos los registros', ['A', 'B'], [], [], [], []));
        $this->assertArrayNotHasKey('xl/worksheets/sheet2.xml', $a);
        $this->assertStringContainsString('No hay registros con los filtros seleccionados.', $a['xl/worksheets/sheet1.xml']);
        $this->assertStringNotContainsString('Gráficos', $a['xl/workbook.xml']);
    }
}
