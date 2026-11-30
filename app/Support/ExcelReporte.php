<?php

namespace App\Support;

/**
 * Genera un .xlsx (Office Open XML) sin librerías ni la extensión zip:
 * hoja "Reporte" con encabezado de la empresa, resumen y tabla con colores lista para imprimir,
 * y hoja "Gráficos" con gráficos de torta.
 */
class ExcelReporte
{
    private const VERDE = '16734D';
    private const PALETA = ['16734D', 'FF9800', 'B42332', '2F6FB0', '8FC9A8', 'B45309', '7B8798', '6D4C9F'];
    private const MAX_PORCIONES = 8;

    /**
     * @param array<int,string> $encabezados
     * @param array<int,array<int,string|int|float>> $filas
     * @param array<int,array{0:string,1:string|int|float}> $resumen
     * @param array<int,string|int|float> $totales
     * @param array<int,array{titulo:string,datos:array<string,int|float>}> $graficos
     */
    public static function generar(
        string $titulo,
        string $periodo,
        array $encabezados,
        array $filas,
        array $resumen,
        array $totales,
        array $graficos = []
    ): string {
        $graficos = array_values(array_filter(
            array_map(fn ($g) => ['titulo' => $g['titulo'], 'datos' => self::recortar($g['datos'])], $graficos),
            fn ($g) => array_sum($g['datos']) > 0
        ));

        $archivos = [
            'xl/styles.xml' => self::estilos(),
            'xl/worksheets/sheet1.xml' => self::hojaReporte($titulo, $periodo, $encabezados, $filas, $resumen, $totales, $filaEncabezado, $ultimaFila),
        ];
        $ultimaCol = self::col(count($encabezados) - 1);
        $nombres = '<definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'Reporte\'!$A$' . $filaEncabezado . ':$' . $ultimaCol . '$' . $ultimaFila . '</definedName>'
            . '<definedName name="_xlnm.Print_Titles" localSheetId="0">\'Reporte\'!$' . $filaEncabezado . ':$' . $filaEncabezado . '</definedName>';

        $hojas = '<sheet name="Reporte" sheetId="1" r:id="rId1"/>';
        $relsLibro = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>';
        $tipos = '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';

        if ($graficos !== []) {
            [$hoja2, $dibujo, $relsDibujo, $charts] = self::hojaGraficos($titulo, $periodo, $graficos);
            $archivos['xl/worksheets/sheet2.xml'] = $hoja2;
            $archivos['xl/worksheets/_rels/sheet2.xml.rels'] = self::rels('<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>');
            $archivos['xl/drawings/drawing1.xml'] = $dibujo;
            $archivos['xl/drawings/_rels/drawing1.xml.rels'] = self::rels($relsDibujo);
            $hojas .= '<sheet name="Gráficos" sheetId="2" r:id="rId3"/>';
            $relsLibro .= '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>';
            $tipos .= '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
            foreach ($charts as $i => $chart) {
                $archivos['xl/charts/chart' . ($i + 1) . '.xml'] = $chart;
                $tipos .= '<Override PartName="/xl/charts/chart' . ($i + 1) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
            }
        }

        $archivos = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . $tipos . '</Types>',
            '_rels/.rels' => self::rels('<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'),
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<bookViews><workbookView/></bookViews><sheets>' . $hojas . '</sheets><definedNames>' . $nombres . '</definedNames></workbook>',
            'xl/_rels/workbook.xml.rels' => self::rels($relsLibro . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'),
        ] + $archivos;

        return self::zip($archivos);
    }

    // ------------------------------------------------------------------ Hoja "Reporte"

    private static function hojaReporte(string $titulo, string $periodo, array $encabezados, array $filas, array $resumen, array $totales, ?int &$filaEncabezado, ?int &$ultimaFila): string
    {
        $n = count($encabezados);
        $ultimaCol = self::col($n - 1);
        $filasXml = [];
        $combinar = [];
        $r = 1;

        $cabecera = [['Bordados T&O', 1, 30], [$titulo, 2, 22], ['Periodo: ' . $periodo, 3, 16], ['Generado: ' . now()->format('d/m/Y H:i'), 3, 16]];
        foreach ($cabecera as [$texto, $estilo, $alto]) {
            $filasXml[] = self::fila($r, [self::celda("A$r", $texto, $estilo)], $alto);
            $combinar[] = "A$r:$ultimaCol$r";
            $r++;
        }
        $r++;

        $colValor = self::col(min(3, max(1, $n - 1)));
        foreach ($resumen as [$etiqueta, $valor]) {
            $celdas = [self::celda("A$r", $etiqueta, 4)];
            for ($i = 1; $i < self::indice($colValor); $i++) {
                $celdas[] = self::celda(self::col($i) . $r, "", 4);
            }
            $celdas[] = self::celda("$colValor$r", $valor, is_float($valor) ? 6 : 5);
            $filasXml[] = self::fila($r, $celdas);
            if ($colValor !== 'B') {
                $combinar[] = "A$r:" . self::col(self::indice($colValor) - 1) . $r;
            }
            $r++;
        }
        $r++;

        $filaEncabezado = $r;
        $celdas = [];
        foreach ($encabezados as $i => $e) {
            $celdas[] = self::celda(self::col($i) . $r, $e, 7);
        }
        $filasXml[] = self::fila($r, $celdas, 30);
        $r++;

        $anchos = array_map(fn ($e) => mb_strlen($e), $encabezados);
        foreach ($filas as $k => $fila) {
            $zebra = $k % 2 === 1 ? 1 : 0;
            $celdas = [];
            foreach (array_values($fila) as $i => $v) {
                $estilo = is_float($v) ? 10 : (is_int($v) ? 12 : 8);
                $celdas[] = self::celda(self::col($i) . $r, $v, $estilo + $zebra);
                $anchos[$i] = max($anchos[$i] ?? 0, mb_strlen(is_float($v) ? number_format($v, 2) . ' Bs' : (string) $v));
            }
            $filasXml[] = self::fila($r, $celdas);
            $r++;
        }
        if ($filas === []) {
            $filasXml[] = self::fila($r, [self::celda("A$r", 'No hay registros con los filtros seleccionados.', 8)]);
            $combinar[] = "A$r:$ultimaCol$r";
            $r++;
        }
        $ultimaFila = $r - 1;

        if ($totales !== []) {
            $celdas = [];
            foreach (array_values($totales) as $i => $v) {
                $celdas[] = self::celda(self::col($i) . $r, $v, is_float($v) ? 15 : (is_int($v) ? 16 : 14));
            }
            $filasXml[] = self::fila($r, $celdas, 20);
            $vacias = 0;
            foreach (array_slice(array_values($totales), 1) as $v) {
                if ($v !== "") break;
                $vacias++;
            }
            if ($vacias > 0) {
                $combinar[] = "A$r:" . self::col($vacias) . $r;
            }
        }

        $cols = '';
        foreach ($anchos as $i => $a) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min(48, max(9, $a + 3)) . '" customWidth="1"/>';
        }
        $mergeXml = '<mergeCells count="' . count($combinar) . '">' . implode('', array_map(fn ($m) => '<mergeCell ref="' . $m . '"/>', $combinar)) . '</mergeCells>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/><cols>' . $cols . '</cols>'
            . '<sheetData>' . implode('', $filasXml) . '</sheetData>'
            . '<autoFilter ref="A' . $filaEncabezado . ':' . $ultimaCol . $ultimaFila . '"/>'
            . $mergeXml
            . '<printOptions horizontalCentered="1"/><pageMargins left="0.4" right="0.4" top="0.5" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '<headerFooter><oddFooter>' . self::x('&LBordados T&&O · ' . $titulo . '&RPágina &P de &N') . '</oddFooter></headerFooter>'
            . '</worksheet>';
    }

    // ------------------------------------------------------------------ Hoja "Gráficos"

    /** @return array{0:string,1:string,2:string,3:array<int,string>} */
    private static function hojaGraficos(string $titulo, string $periodo, array $graficos): array
    {
        $filasXml = [
            self::fila(1, [self::celda('A1', 'Bordados T&O', 1)], 30),
            self::fila(2, [self::celda('A2', 'Gráficos — ' . $titulo, 2)], 22),
            self::fila(3, [self::celda('A3', 'Periodo: ' . $periodo, 3)], 16),
        ];
        $combinar = ['A1:K1', 'A2:K2', 'A3:K3'];
        $anclas = '';
        $relsDibujo = '';
        $charts = [];
        $inicio = 5;

        foreach ($graficos as $g => $grafico) {
            $r = $inicio;
            $filasXml[] = self::fila($r, [self::celda("A$r", $grafico['titulo'], 4), self::celda("B$r", '', 4)]);
            $combinar[] = "A$r:B$r";
            $r++;
            $filasXml[] = self::fila($r, [self::celda("A$r", 'Concepto', 7), self::celda("B$r", 'Valor', 7)]);
            $r++;
            $primera = $r;
            $esDinero = str_contains($grafico['titulo'], '(Bs)');
            foreach ($grafico['datos'] as $etiqueta => $valor) {
                $filasXml[] = self::fila($r, [
                    self::celda("A$r", (string) $etiqueta, 8),
                    self::celda("B$r", $esDinero ? (float) $valor : (int) $valor, $esDinero ? 10 : 12),
                ]);
                $r++;
            }
            $ultima = $r - 1;

            $id = $g + 1;
            $charts[] = self::chart($grafico['titulo'], $grafico['datos'], "'Gráficos'!\$A\$$primera:\$A\$$ultima", "'Gráficos'!\$B\$$primera:\$B\$$ultima");
            $relsDibujo .= '<Relationship Id="rId' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart' . $id . '.xml"/>';
            $anclas .= '<xdr:twoCellAnchor editAs="oneCell"><xdr:from><xdr:col>3</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . ($inicio - 1) . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
                . '<xdr:to><xdr:col>11</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . ($inicio + 17) . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
                . '<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="' . ($id + 1) . '" name="Gráfico ' . $id . '"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
                . '<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
                . '<c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" r:id="rId' . $id . '"/></a:graphicData></a:graphic></xdr:graphicFrame><xdr:clientData/></xdr:twoCellAnchor>';
            $inicio += 20;
        }

        $hoja = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/><cols><col min="1" max="1" width="30" customWidth="1"/><col min="2" max="2" width="16" customWidth="1"/><col min="3" max="3" width="3" customWidth="1"/></cols>'
            . '<sheetData>' . implode('', $filasXml) . '</sheetData>'
            . '<mergeCells count="' . count($combinar) . '">' . implode('', array_map(fn ($m) => '<mergeCell ref="' . $m . '"/>', $combinar)) . '</mergeCells>'
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.6" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '<drawing r:id="rId1"/></worksheet>';
        $dibujo = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . $anclas . '</xdr:wsDr>';

        return [$hoja, $dibujo, $relsDibujo, $charts];
    }

    private static function chart(string $titulo, array $datos, string $refCat, string $refVal): string
    {
        $puntos = '';
        $ocultas = ''; // porcentaje oculto en porciones menores al 3 %: se solaparían (siguen en la leyenda)
        $total = array_sum($datos);
        $cats = '';
        $vals = '';
        $i = 0;
        foreach ($datos as $etiqueta => $valor) {
            $puntos .= '<c:dPt><c:idx val="' . $i . '"/><c:bubble3D val="0"/><c:spPr><a:solidFill><a:srgbClr val="' . self::PALETA[$i % count(self::PALETA)] . '"/></a:solidFill>'
                . '<a:ln w="19050"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:ln></c:spPr></c:dPt>';
            $cats .= '<c:pt idx="' . $i . '"><c:v>' . self::x((string) $etiqueta) . '</c:v></c:pt>';
            $vals .= '<c:pt idx="' . $i . '"><c:v>' . (float) $valor . '</c:v></c:pt>';
            if ($total > 0 && $valor / $total < 0.03) {
                $ocultas .= '<c:dLbl><c:idx val="' . $i . '"/><c:delete val="1"/></c:dLbl>';
            }
            $i++;
        }
        $texto = fn (int $sz, bool $negrita, string $color) => '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="' . $sz . '" b="' . ($negrita ? 1 : 0) . '"><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill></a:defRPr></a:pPr><a:endParaRPr lang="es-BO"/></a:p></c:txPr>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<c:roundedCorners val="0"/><c:chart>'
            . '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="1300" b="1"/></a:pPr><a:r><a:rPr lang="es-BO" sz="1300" b="1"><a:solidFill><a:srgbClr val="192433"/></a:solidFill></a:rPr><a:t>' . self::x($titulo) . '</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
            . '<c:autoTitleDeleted val="0"/><c:plotArea><c:layout/><c:pieChart><c:varyColors val="1"/>'
            . '<c:ser><c:idx val="0"/><c:order val="0"/><c:tx><c:v>' . self::x($titulo) . '</c:v></c:tx>' . $puntos
            . '<c:dLbls>' . $ocultas . '<c:numFmt formatCode="0.0%" sourceLinked="0"/><c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>' . $texto(1000, true, '192433')
            . '<c:dLblPos val="outEnd"/><c:showLegendKey val="0"/><c:showVal val="0"/><c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="1"/><c:showBubbleSize val="0"/><c:showLeaderLines val="1"/></c:dLbls>'
            . '<c:cat><c:strRef><c:f>' . self::x($refCat) . '</c:f><c:strCache><c:ptCount val="' . $i . '"/>' . $cats . '</c:strCache></c:strRef></c:cat>'
            . '<c:val><c:numRef><c:f>' . self::x($refVal) . '</c:f><c:numCache><c:formatCode>General</c:formatCode><c:ptCount val="' . $i . '"/>' . $vals . '</c:numCache></c:numRef></c:val>'
            . '</c:ser><c:firstSliceAng val="0"/></c:pieChart><c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr></c:plotArea>'
            . '<c:legend><c:legendPos val="r"/><c:overlay val="0"/>' . $texto(1000, false, '344054') . '</c:legend><c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart>'
            . '<c:spPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:ln w="9525"><a:solidFill><a:srgbClr val="E1E7EF"/></a:solidFill></a:ln></c:spPr>'
            . '</c:chartSpace>';
    }

    /** Ordena de mayor a menor y agrupa lo que sobra en "Otros" para que la torta se lea. */
    private static function recortar(array $datos): array
    {
        $datos = array_filter($datos, fn ($v) => $v > 0);
        arsort($datos);
        if (count($datos) <= self::MAX_PORCIONES) {
            return $datos;
        }
        $principales = array_slice($datos, 0, self::MAX_PORCIONES - 1, true);
        $principales['Otros'] = array_sum(array_slice($datos, self::MAX_PORCIONES - 1, null, true));

        return $principales;
    }

    // ------------------------------------------------------------------ Estilos

    /*
     * cellXfs: 0 normal · 1 empresa · 2 título · 3 dato de cabecera · 4 etiqueta de resumen · 5 valor · 6 valor Bs
     * 7 encabezado de tabla · 8/9 texto (par/impar) · 10/11 Bs · 12/13 número · 14 total texto · 15 total Bs · 16 total número
     */
    private static function estilos(): string
    {
        $borde = 'borderId="1" applyBorder="1"';
        $xf = fn (int $num, int $font, int $fill, string $extra = '', string $alin = '') => '<xf numFmtId="' . $num . '" fontId="' . $font . '" fillId="' . $fill . '" ' . ($extra ?: 'borderId="0"') . ' xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"'
            . ($alin ? ' applyAlignment="1">' . $alin . '</xf>' : '/>');
        $texto = '<alignment vertical="center" wrapText="1"/>';
        $centro = '<alignment horizontal="center" vertical="center" wrapText="1"/>';

        $xfs = [
            $xf(0, 0, 0),
            $xf(0, 1, 0, '', '<alignment vertical="center"/>'),
            $xf(0, 2, 0, '', '<alignment vertical="center"/>'),
            $xf(0, 3, 0),
            $xf(0, 4, 2, $borde, $texto),
            $xf(0, 0, 0, $borde, '<alignment horizontal="right" vertical="center"/>'),
            $xf(164, 0, 0, $borde, '<alignment vertical="center"/>'),
            $xf(0, 5, 3, $borde, $centro),
            $xf(0, 0, 0, $borde, $texto),
            $xf(0, 0, 4, $borde, $texto),
            $xf(164, 0, 0, $borde, '<alignment vertical="center"/>'),
            $xf(164, 0, 4, $borde, '<alignment vertical="center"/>'),
            $xf(0, 0, 0, $borde, '<alignment horizontal="center" vertical="center"/>'),
            $xf(0, 0, 4, $borde, '<alignment horizontal="center" vertical="center"/>'),
            $xf(0, 4, 5, 'borderId="2" applyBorder="1"', '<alignment vertical="center"/>'),
            $xf(164, 4, 5, 'borderId="2" applyBorder="1"', '<alignment vertical="center"/>'),
            $xf(0, 4, 5, 'borderId="2" applyBorder="1"', '<alignment horizontal="center" vertical="center"/>'),
        ];
        $fill = fn (string $c) => '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $c . '"/><bgColor indexed="64"/></patternFill></fill>';
        $lado = fn (string $nombre, string $estilo, string $c) => "<$nombre style=\"$estilo\"><color rgb=\"FF$c\"/></$nombre>";

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;Bs&quot; #,##0.00"/></numFmts>'
            . '<fonts count="6">'
            . '<font><sz val="10"/><color rgb="FF192433"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="16"/><color rgb="FF' . self::VERDE . '"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="13"/><color rgb="FF192433"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><sz val="10"/><color rgb="FF667085"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF192433"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="6"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . $fill('E8F5E9') . $fill(self::VERDE) . $fill('F2F5F9') . $fill('FEF3C7') . '</fills>'
            . '<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>' . $lado('left', 'thin', 'D0D7DE') . $lado('right', 'thin', 'D0D7DE') . $lado('top', 'thin', 'D0D7DE') . $lado('bottom', 'thin', 'D0D7DE') . '<diagonal/></border>'
            . '<border>' . $lado('left', 'thin', 'D0D7DE') . $lado('right', 'thin', 'D0D7DE') . $lado('top', 'medium', self::VERDE) . $lado('bottom', 'medium', self::VERDE) . '<diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . count($xfs) . '">' . implode('', $xfs) . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    // ------------------------------------------------------------------ Utilidades

    private static function celda(string $ref, string|int|float|null $valor, int $estilo): string
    {
        if (is_int($valor) || is_float($valor)) {
            return '<c r="' . $ref . '" s="' . $estilo . '"><v>' . $valor . '</v></c>';
        }
        // Texto en línea: nunca se interpreta como fórmula.
        return '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">' . self::x((string) $valor) . '</t></is></c>';
    }

    private static function fila(int $r, array $celdas, ?int $alto = null): string
    {
        return '<row r="' . $r . '"' . ($alto ? ' ht="' . $alto . '" customHeight="1"' : '') . '>' . implode('', $celdas) . '</row>';
    }

    private static function rels(string $contenido): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $contenido . '</Relationships>';
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    private static function indice(string $col): int
    {
        $n = 0;
        foreach (str_split($col) as $ch) {
            $n = $n * 26 + ord($ch) - 64;
        }
        return $n - 1;
    }

    private static function x(string $s): string
    {
        // Quita caracteres de control que XML no admite.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * ZIP "stored" (sin compresión) escrito a mano: el contenedor de Docker no tiene la extensión zip.
     * shortcut: sin compresión el archivo pesa más; basta para reportes de unos miles de filas.
     *
     * @param array<string,string> $archivos
     */
    private static function zip(array $archivos): string
    {
        $datos = '';
        $central = '';
        [$hora, $fecha] = [0, (2026 - 1980) << 9 | 1 << 5 | 1];
        foreach ($archivos as $nombre => $contenido) {
            $crc = crc32($contenido);
            $tam = strlen($contenido);
            $cabecera = pack('vvvvvVVVvv', 20, 0x0800, 0, $hora, $fecha, $crc, $tam, $tam, strlen($nombre), 0);
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $hora, $fecha, $crc, $tam, $tam, strlen($nombre), 0, 0, 0, 0, 0, strlen($datos)) . $nombre;
            $datos .= pack('V', 0x04034b50) . $cabecera . $nombre . $contenido;
        }

        return $datos . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($archivos), count($archivos), strlen($central), strlen($datos), 0);
    }
}
