<?php

namespace App\Support;

/**
 * Validación única de correos electrónicos (clientes y usuarios).
 *
 * Además de la regla "email" de Laravel (RFC), el correo debe:
 *  - tener exactamente una @, con texto antes y después;
 *  - no tener espacios ni caracteres raros (solo letras, números y . _ % + -);
 *  - no empezar ni terminar con punto, ni tener dos puntos seguidos;
 *  - tener un dominio con punto y una terminación de al menos 2 letras (.com, .bo, .com.bo…);
 *  - medir como máximo 150 caracteres.
 * Antes de validar se le quitan los espacios de los extremos y se pasa a minúsculas.
 */
class Correo
{
    public const REGEX = '/^(?!.*\.\.)[a-z0-9](?:[a-z0-9._%+-]*[a-z0-9])?@[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\.[a-z]{2,}$/';

    /** El mismo patrón para el atributo pattern de HTML (sin delimitadores; el navegador no distingue mayúsculas aquí porque se normaliza en el servidor). */
    public const PATRON_HTML = '(?!.*\.\.)[A-Za-z0-9](?:[A-Za-z0-9._%+\-]*[A-Za-z0-9])?@[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?)*\.[A-Za-z]{2,}';

    public const MENSAJE = 'Escribe un correo válido, por ejemplo nombre@gmail.com: con una @, sin espacios y con un dominio como .com o .bo.';

    /** @return array<int,string> */
    public static function reglas(bool $obligatorio = false): array
    {
        return [$obligatorio ? 'required' : 'nullable', 'string', 'max:150', 'email:rfc', 'regex:' . self::REGEX];
    }

    public static function normalizar($valor)
    {
        return is_string($valor) ? (mb_strtolower(trim($valor)) ?: null) : $valor;
    }
}
