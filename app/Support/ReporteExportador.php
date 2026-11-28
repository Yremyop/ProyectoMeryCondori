<?php

namespace App\Support;

use Illuminate\Support\Str;

class ReporteExportador
{
    /**
     * @param array<int,string> $encabezados
     * @param array<int,array<int,string|int|float>> $filas
     * @param array<int,array{0:string,1:string|int|float}> $resumen
     * @param array<int,string|int|float> $totales
     * @param array<int,int> $anchos
     */
    public static function pdf(
        string $titulo,
        array $encabezados,
        array $filas,
        array $resumen,
        array $totales,
        array $anchos
    ): string {
        $pdf = new SimplePdf(true);
        $margen = 24;
        $tamano = 7;
        $y = 548;

        $dibujarMarcaTitulo = function (int $tamTitulo = 14) use ($pdf, $margen, $titulo) {
            $pdf->marca($margen, 578, 1.15);
            $pdf->texto($margen + 34, 591, 'Bordados T&O', 11);
            $pdf->texto($margen + 34, 577, $titulo, $tamTitulo);
        };

        $dibujarEncabezados = function () use ($pdf, $encabezados, $anchos, $margen, $tamano, &$y) {
            $pdf->linea($margen, $y + 14, $margen + array_sum($anchos), $y + 14);
            foreach ($encabezados as $indice => $encabezado) {
                $pdf->texto($margen + array_sum(array_slice($anchos, 0, $indice)), $y, $encabezado, $tamano);
            }
            $pdf->linea($margen, $y - 5, $margen + array_sum($anchos), $y - 5);
            $y -= 20;
        };

        $dibujarMarcaTitulo();
        $pdf->texto($margen, 562, 'Generado: ' . now()->format('d/m/Y H:i'), 8);
        foreach ($resumen as [$etiqueta, $valor]) {
            $pdf->texto($margen, $y, $etiqueta . ': ' . $valor, 8);
            $y -= 12;
        }
        $y -= 8;
        $dibujarEncabezados();

        foreach ($filas as $fila) {
            $celdas = [];
            $lineasFila = 1;
            foreach ($fila as $indice => $valor) {
                $ancho = $anchos[$indice] ?? 48;
                $maxCaracteres = max(4, (int) floor($ancho / ($tamano * 0.52)));
                $celdas[$indice] = self::envolver((string) $valor, $maxCaracteres);
                $lineasFila = max($lineasFila, count($celdas[$indice]));
            }
            $altoFila = max(18, $lineasFila * 9 + 5);
            if ($y - $altoFila < 42) {
                $pdf->nuevaPagina();
                $dibujarMarcaTitulo(12);
                $y = 552;
                $dibujarEncabezados();
            }
            foreach ($celdas as $indice => $lineas) {
                foreach ($lineas as $numeroLinea => $texto) {
                    $pdf->texto(
                        $margen + array_sum(array_slice($anchos, 0, $indice)),
                        $y - $numeroLinea * 9,
                        $texto,
                        $tamano
                    );
                }
            }
            $pdf->linea($margen, $y - $altoFila + 4, $margen + array_sum($anchos), $y - $altoFila + 4);
            $y -= $altoFila;
        }

        if ($totales !== []) {
            if ($y < 42) {
                $pdf->nuevaPagina();
                $dibujarMarcaTitulo(12);
                $y = 552;
                $dibujarEncabezados();
            }
            $pdf->linea($margen, $y + 5, $margen + array_sum($anchos), $y + 5);
            foreach ($totales as $indice => $valor) {
                $pdf->texto($margen + array_sum(array_slice($anchos, 0, $indice)), $y - 8, (string) $valor, $tamano);
            }
        }

        return $pdf->salida();
    }

    /**
     * @param array<int,string> $encabezados
     * @param array<int,array<int,string|int|float>> $filas
     * @param array<int,array{0:string,1:string|int|float}> $resumen
     * @param array<int,string|int|float> $totales
     */
    public static function excel(
        string $titulo,
        array $encabezados,
        array $filas,
        array $resumen,
        array $totales
    ): string {
        $archivo = fopen('php://temp', 'r+');
        if ($archivo === false) {
            throw new \RuntimeException('No se pudo crear el archivo de reporte.');
        }

        fwrite($archivo, "\xEF\xBB\xBF");
        self::csvFila($archivo, ['Bordados T&O']);
        self::csvFila($archivo, [$titulo]);
        self::csvFila($archivo, ['Generado', now()->format('d/m/Y H:i')]);
        foreach ($resumen as $linea) {
            self::csvFila($archivo, $linea);
        }
        self::csvFila($archivo, []);
        self::csvFila($archivo, $encabezados);
        foreach ($filas as $fila) {
            self::csvFila($archivo, $fila);
        }
        if ($totales !== []) {
            self::csvFila($archivo, $totales);
        }

        rewind($archivo);
        $contenido = stream_get_contents($archivo);
        fclose($archivo);
        if ($contenido === false) {
            throw new \RuntimeException('No se pudo leer el archivo de reporte generado.');
        }

        return $contenido;
    }

    public static function nombreArchivo(string $tipo, string $titulo, string $extension): string
    {
        return 'reporte_' . $tipo . '_' . Str::slug($titulo) . '.' . $extension;
    }

    /** @param resource $archivo */
    private static function csvFila($archivo, array $valores): void
    {
        $valores = array_map(function ($valor) {
            $valor = (string) $valor;
            return preg_match('/^[=+\-@\t\r]/', $valor) ? "'" . $valor : $valor;
        }, $valores);

        if (fputcsv($archivo, $valores, ';', '"', '\\') === false) {
            throw new \RuntimeException('No se pudo escribir una fila del reporte.');
        }
    }

    /** @return array<int,string> */
    private static function envolver(string $texto, int $maxCaracteres): array
    {
        $texto = (string) $texto;
        if ($texto === '') {
            return [''];
        }
        $lineas = [];
        for ($inicio = 0, $longitud = mb_strlen($texto); $inicio < $longitud; $inicio += $maxCaracteres) {
            $lineas[] = mb_substr($texto, $inicio, $maxCaracteres);
        }

        return $lineas;
    }
}
