<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class TextoBusqueda
{
    private const ACENTOS = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c',
        'Á' => 'a', 'À' => 'a', 'Ä' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Å' => 'a',
        'É' => 'e', 'È' => 'e', 'Ë' => 'e', 'Ê' => 'e',
        'Í' => 'i', 'Ì' => 'i', 'Ï' => 'i', 'Î' => 'i',
        'Ó' => 'o', 'Ò' => 'o', 'Ö' => 'o', 'Ô' => 'o', 'Õ' => 'o',
        'Ú' => 'u', 'Ù' => 'u', 'Ü' => 'u', 'Û' => 'u',
        'Ñ' => 'n', 'Ç' => 'c',
    ];

    public static function normalizar(string $texto): string
    {
        return strtr(mb_strtolower(trim($texto), 'UTF-8'), self::ACENTOS);
    }

    public static function expresionSql(string $columna): string
    {
        // MySQL/MariaDB: la collation unicode_ci ya ignora mayúsculas y tildes; evita 54 REPLACE por fila y por columna.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return "{$columna} COLLATE utf8mb4_unicode_ci";
        }

        $expresion = $columna;
        foreach (self::ACENTOS as $acento => $base) {
            $expresion = "REPLACE({$expresion}, '{$acento}', '{$base}')";
        }

        return "LOWER({$expresion})";
    }
}
