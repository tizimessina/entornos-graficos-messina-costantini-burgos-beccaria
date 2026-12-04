<?php

declare(strict_types=1);

namespace App\Core;

use DateTime;

/**
 * Validación del lado del servidor. La del lado del cliente (HTML5 + JS)
 * es solo una mejora de experiencia; el servidor nunca confía en ella.
 *
 * Uso:
 *   $v = new Validator($_POST);
 *   $v->required('email', 'El email')->email('email');
 *   if ($v->fails()) { ... $v->errors() ... }
 */
class Validator
{
    private array $errores = [];

    public function __construct(private readonly array $datos)
    {
    }

    private function valor(string $campo): mixed
    {
        return $this->datos[$campo] ?? null;
    }

    private function agregarError(string $campo, string $mensaje): void
    {
        // Solo se guarda el primer error por campo, para no saturar el formulario.
        $this->errores[$campo] ??= $mensaje;
    }

    public function required(string $campo, string $etiqueta): static
    {
        $valor = $this->valor($campo);
        if ($valor === null || trim((string) $valor) === '') {
            $this->agregarError($campo, "$etiqueta es obligatorio.");
        }

        return $this;
    }

    public function email(string $campo, string $etiqueta = 'El email'): static
    {
        $valor = $this->valor($campo);
        if ($valor !== null && $valor !== '' && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
            $this->agregarError($campo, "$etiqueta no tiene un formato válido.");
        }

        return $this;
    }

    public function minLength(string $campo, int $min, string $etiqueta): static
    {
        $valor = (string) $this->valor($campo);
        if ($valor !== '' && mb_strlen($valor) < $min) {
            $this->agregarError($campo, "$etiqueta debe tener al menos $min caracteres.");
        }

        return $this;
    }

    public function maxLength(string $campo, int $max, string $etiqueta): static
    {
        $valor = (string) $this->valor($campo);
        if (mb_strlen($valor) > $max) {
            $this->agregarError($campo, "$etiqueta no puede superar los $max caracteres.");
        }

        return $this;
    }

    public function numeric(string $campo, string $etiqueta): static
    {
        $valor = $this->valor($campo);
        if ($valor !== null && $valor !== '' && !is_numeric($valor)) {
            $this->agregarError($campo, "$etiqueta debe ser un número.");
        }

        return $this;
    }

    public function matches(string $campo, string $otroCampo, string $mensaje): static
    {
        if ($this->valor($campo) !== $this->valor($otroCampo)) {
            $this->agregarError($campo, $mensaje);
        }

        return $this;
    }

    public function date(string $campo, string $etiqueta, string $formato = 'Y-m-d'): static
    {
        $valor = $this->valor($campo);
        if ($valor !== null && $valor !== '') {
            $fecha = DateTime::createFromFormat($formato, (string) $valor);
            if (!$fecha || $fecha->format($formato) !== $valor) {
                $this->agregarError($campo, "$etiqueta no es una fecha válida.");
            }
        }

        return $this;
    }

    /**
     * Dirección de una imagen: una ruta dentro del sitio (/assets/img/verano.jpg)
     * o una URL http/https completa. En los dos casos tiene que terminar en una
     * extensión de imagen. Vacío pasa: si el campo es obligatorio, va required().
     */
    public function imagen(string $campo, string $etiqueta): static
    {
        $valor = (string) $this->valor($campo);
        if ($valor === '') {
            return $this;
        }

        $extension = '/\.(jpe?g|png|webp|gif|svg)$/i';
        $esRutaLocal = preg_match('#^/(?!/)[A-Za-z0-9._\-/]+$#', $valor) === 1 && !str_contains($valor, '..');
        $esUrl = filter_var($valor, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($valor, PHP_URL_SCHEME)), ['http', 'https'], true);
        $ruta = $esUrl ? (string) parse_url($valor, PHP_URL_PATH) : $valor;

        if (!($esRutaLocal || $esUrl) || preg_match($extension, $ruta) !== 1) {
            $this->agregarError($campo, "$etiqueta tiene que ser una ruta del sitio o una URL http/https que termine en .jpg, .png, .webp, .gif o .svg.");
        }

        return $this;
    }

    /** El valor tiene que ser uno de los de la lista (por ejemplo, las opciones de un select). */
    public function in(string $campo, array $permitidos, string $mensaje): static
    {
        $valor = $this->valor($campo);
        if ($valor !== null && $valor !== '' && !in_array($valor, $permitidos, true)) {
            $this->agregarError($campo, $mensaje);
        }

        return $this;
    }

    public function fails(): bool
    {
        return count($this->errores) > 0;
    }

    public function errors(): array
    {
        return $this->errores;
    }

    public function error(string $campo): ?string
    {
        return $this->errores[$campo] ?? null;
    }
}
