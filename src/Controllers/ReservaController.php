<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Mailer;
use App\Core\Paginator;
use App\Core\Session;
use App\Core\Vista;
use App\Models\Promocion;
use App\Models\Reserva;
use App\Models\Vuelo;
use DateTimeImmutable;

class ReservaController
{
    private const POR_PAGINA = 10;
    private const MAX_ASIENTOS = 9;

    // --- Alta de la reserva -----------------------------------------------

    public function nueva(string $idVuelo): void
    {
        Auth::requireLogin();

        $vuelo = Vuelo::find((int) $idVuelo);

        if ($vuelo === null || !Vuelo::sePuedeReservar($vuelo)) {
            $this->paginaNoEncontrada('El vuelo que querés reservar no existe o ya no está disponible.');

            return;
        }

        $tituloPagina = 'Reservar vuelo — AeroEB';
        $breadcrumbs = [
            ['texto' => 'Inicio', 'url' => '/'],
            ['texto' => 'Vuelos', 'url' => '/vuelos'],
            ['texto' => $vuelo['origenVuelo'] . ' → ' . $vuelo['destinoVuelo'], 'url' => '/vuelos/' . $vuelo['codVuelo']],
            ['texto' => 'Reservar', 'url' => null],
        ];
        $maxAsientos = min(self::MAX_ASIENTOS, (int) $vuelo['asientosDisponibles']);

        // Si no vuelve de un error, se arranca con los pasajeros de la búsqueda.
        $datos = Session::getFlash('datos', [])
            ?: ['cantidad' => min($maxAsientos, max(1, (int) ($_GET['asientos'] ?? 1)))];

        $contenidoHtml = Vista::render(dirname(__DIR__) . '/Views/pasajero/reserva-nueva.php', [
            'vuelo'       => $vuelo,
            'maxAsientos' => $maxAsientos,
            'promociones' => Promocion::vigentesDeAerolinea((int) $vuelo['codAerolinea']),
            'error'       => Session::getFlash('error'),
            'datos'       => $datos,
        ]);

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function crear(): void
    {
        Auth::requireLogin();
        $this->exigirCsrf();

        $codVuelo = (int) ($_POST['codVuelo'] ?? 0);
        $cantidad = (int) ($_POST['cantidad'] ?? 0);
        $codigoPromo = trim((string) ($_POST['codigoPromo'] ?? ''));

        if ($cantidad < 1 || $cantidad > self::MAX_ASIENTOS) {
            Session::flash('error', 'La cantidad de asientos tiene que estar entre 1 y ' . self::MAX_ASIENTOS . '.');
            Session::flash('datos', ['codigoPromo' => $codigoPromo]);
            header('Location: /vuelos/' . $codVuelo . '/reservar');
            exit;
        }

        $resultado = Reserva::crear((int) Auth::id(), $codVuelo, $cantidad, $codigoPromo);

        if (!$resultado['ok']) {
            Session::flash('error', $resultado['error']);
            Session::flash('datos', ['cantidad' => $cantidad, 'codigoPromo' => $codigoPromo]);
            header('Location: /vuelos/' . $codVuelo . '/reservar');
            exit;
        }

        Session::flash('exito', 'Reservamos tus asientos. El localizador es ' . $resultado['codigoReserva']
            . '. Te quedan ' . $this->horasParaPagar() . ' horas para pagarla: después se cancela sola y los asientos se liberan.');
        header('Location: /reservas/' . $resultado['codReserva'] . '/pago');
        exit;
    }

    // --- Pago simulado ----------------------------------------------------

    public function mostrarPago(string $id): void
    {
        Auth::requireLogin();

        $reserva = $this->reservaPropia($id);

        if ($reserva === null) {
            return;
        }

        if ($reserva['estadoReserva'] !== 'pendiente de pago') {
            header('Location: /reservas/' . $reserva['codReserva']);
            exit;
        }

        $tituloPagina = 'Pagar reserva ' . $reserva['codigoReserva'] . ' — AeroEB';
        $breadcrumbs = [
            ['texto' => 'Inicio', 'url' => '/'],
            ['texto' => 'Mis reservas', 'url' => '/mi-cuenta/reservas'],
            ['texto' => 'Pagar ' . $reserva['codigoReserva'], 'url' => null],
        ];
        $contenidoHtml = Vista::render(dirname(__DIR__) . '/Views/pasajero/reserva-pago.php', [
            'reserva'      => $reserva,
            'vencimiento'  => $this->vencimientoDelPago($reserva),
            'exito'        => Session::getFlash('exito'),
            'errores'      => Session::getFlash('errores', []),
            'datos'        => Session::getFlash('datos', []),
        ]);

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function confirmarPago(string $id): void
    {
        Auth::requireLogin();
        $this->exigirCsrf();

        $reserva = $this->reservaPropia($id);

        if ($reserva === null) {
            return;
        }

        $errores = $this->erroresDeTarjeta($_POST);

        if ($errores !== []) {
            // Solo vuelven al formulario el titular y el vencimiento: el número
            // y el código de seguridad no se guardan en ningún lado, tampoco en la sesión.
            Session::flash('errores', $errores);
            Session::flash('datos', [
                'titular'     => trim((string) ($_POST['titular'] ?? '')),
                'vencimiento' => trim((string) ($_POST['vencimiento'] ?? '')),
            ]);
            header('Location: /reservas/' . $reserva['codReserva'] . '/pago');
            exit;
        }

        if (!Reserva::confirmarPago((int) $reserva['codReserva'])) {
            Session::flash('error', 'No se puede pagar esta reserva: ya no estaba pendiente de pago o el vuelo ya no está disponible.');
            header('Location: /reservas/' . $reserva['codReserva']);
            exit;
        }

        $this->enviarComprobante(Reserva::find((int) $reserva['codReserva']));

        Session::flash('exito', 'Pago confirmado. Te enviamos el comprobante por correo.');
        header('Location: /reservas/' . $reserva['codReserva']);
        exit;
    }

    // --- Consulta ---------------------------------------------------------

    public function misReservas(): void
    {
        Auth::requireLogin();

        // El filtro sale de la lista de estados de la tabla: cualquier otro valor es "todas".
        $estado = in_array($_GET['estado'] ?? '', Reserva::ESTADOS, true) ? $_GET['estado'] : null;

        $paginador = new Paginator(
            Reserva::contarDelUsuario((int) Auth::id(), $estado),
            max(1, (int) ($_GET['pagina'] ?? 1)),
            self::POR_PAGINA
        );

        $tituloPagina = 'Mis reservas — AeroEB';
        $breadcrumbs = [
            ['texto' => 'Inicio', 'url' => '/'],
            ['texto' => 'Mi cuenta', 'url' => '/mi-cuenta'],
            ['texto' => 'Mis reservas', 'url' => null],
        ];
        $contenidoHtml = Vista::render(dirname(__DIR__) . '/Views/pasajero/reservas-listado.php', [
            'reservas'  => Reserva::delUsuario((int) Auth::id(), $paginador->porPagina, $paginador->offset, $estado),
            'paginador' => $paginador,
            'estado'    => $estado,
            'exito'     => Session::getFlash('exito'),
            'error'     => Session::getFlash('error'),
        ]);
        $menuLateral = PerfilController::menuLateral();

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function misCompras(): void
    {
        Auth::requireLogin();

        $paginador = new Paginator(
            Reserva::contarComprasDelUsuario((int) Auth::id()),
            max(1, (int) ($_GET['pagina'] ?? 1)),
            self::POR_PAGINA
        );

        $tituloPagina = 'Mis compras — AeroEB';
        $breadcrumbs = [
            ['texto' => 'Inicio', 'url' => '/'],
            ['texto' => 'Mi cuenta', 'url' => '/mi-cuenta'],
            ['texto' => 'Mis compras', 'url' => null],
        ];
        $contenidoHtml = Vista::render(dirname(__DIR__) . '/Views/pasajero/compras-listado.php', [
            'compras'   => Reserva::comprasDelUsuario((int) Auth::id(), $paginador->porPagina, $paginador->offset),
            'paginador' => $paginador,
        ]);
        $menuLateral = PerfilController::menuLateral();

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function detalle(string $id): void
    {
        Auth::requireLogin();

        $reserva = $this->reservaPropia($id);

        if ($reserva === null) {
            return;
        }

        $tituloPagina = 'Reserva ' . $reserva['codigoReserva'] . ' — AeroEB';
        $breadcrumbs = [
            ['texto' => 'Inicio', 'url' => '/'],
            ['texto' => 'Mis reservas', 'url' => '/mi-cuenta/reservas'],
            ['texto' => $reserva['codigoReserva'], 'url' => null],
        ];
        $contenidoHtml = Vista::render(dirname(__DIR__) . '/Views/pasajero/reserva-detalle.php', [
            'reserva'      => $reserva,
            'sePuedeCancelar' => $this->sePuedeCancelar($reserva),
            'sePuedeEditar' => $this->sePuedeEditar($reserva),
            'horasMinimas' => $this->horasMinimasCancelacion(),
            'vencimiento'  => $this->vencimientoDelPago($reserva),
            'exito'        => Session::getFlash('exito'),
            'error'        => Session::getFlash('error'),
        ]);

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function comprobante(string $id): void
    {
        Auth::requireLogin();

        $reserva = $this->reservaPropia($id);

        if ($reserva === null) {
            return;
        }

        // Una reserva que nunca se pagó no tiene comprobante de compra.
        if (empty($reserva['fechaPago'])) {
            header('Location: /reservas/' . $reserva['codReserva']);
            exit;
        }

        $tituloPagina = 'Comprobante ' . $reserva['codigoReserva'] . ' — AeroEB';
        $contenidoHtml = Vista::render(dirname(__DIR__) . '/Views/pasajero/comprobante.php', [
            'reserva' => $reserva,
        ]);

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    // --- Modificación ----------------------------------------------------

    /**
     * Formulario para cambiar el vuelo (otra fecha de la misma aerolínea y
     * ruta) o la cantidad de asientos. Solo para reservas pendientes de pago:
     * una vez pagada, no hay que devolver ni cobrar diferencias.
     */
    public function editar(string $id): void
    {
        Auth::requireLogin();

        $reserva = $this->reservaPropia($id);

        if ($reserva === null) {
            return;
        }

        if (!$this->sePuedeEditar($reserva)) {
            Session::flash('error', 'Solo se pueden modificar las reservas pendientes de pago.');
            header('Location: /reservas/' . $reserva['codReserva']);
            exit;
        }

        $tituloPagina = 'Modificar reserva ' . $reserva['codigoReserva'] . ' — AeroEB';
        $breadcrumbs = [
            ['texto' => 'Inicio', 'url' => '/'],
            ['texto' => 'Mis reservas', 'url' => '/mi-cuenta/reservas'],
            ['texto' => $reserva['codigoReserva'], 'url' => '/reservas/' . $reserva['codReserva']],
            ['texto' => 'Modificar', 'url' => null],
        ];
        $contenidoHtml = Vista::render(dirname(__DIR__) . '/Views/pasajero/reserva-editar.php', [
            'reserva'     => $reserva,
            'vuelos'      => Vuelo::alternativos((int) $reserva['codVuelo']),
            'maxAsientos' => self::MAX_ASIENTOS,
            'error'       => Session::getFlash('error'),
            'datos'       => Session::getFlash('datos', []),
        ]);

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    public function actualizar(string $id): void
    {
        Auth::requireLogin();
        $this->exigirCsrf();

        $reserva = $this->reservaPropia($id);

        if ($reserva === null) {
            return;
        }

        $codVuelo = (int) ($_POST['codVuelo'] ?? 0);
        $cantidad = (int) ($_POST['cantidad'] ?? 0);

        if ($cantidad < 1 || $cantidad > self::MAX_ASIENTOS) {
            $resultado = ['ok' => false, 'error' => 'La cantidad de asientos tiene que estar entre 1 y ' . self::MAX_ASIENTOS . '.'];
        } else {
            $resultado = Reserva::modificar((int) $reserva['codReserva'], $codVuelo, $cantidad);
        }

        if (!$resultado['ok']) {
            Session::flash('error', $resultado['error']);
            Session::flash('datos', ['codVuelo' => $codVuelo, 'cantidad' => $cantidad]);
            header('Location: /reservas/' . $reserva['codReserva'] . '/editar');
            exit;
        }

        Session::flash('exito', 'Modificamos la reserva ' . $reserva['codigoReserva'] . '. Revisá el nuevo total antes de pagar.');
        header('Location: /reservas/' . $reserva['codReserva']);
        exit;
    }

    private function sePuedeEditar(array $reserva): bool
    {
        return $reserva['estadoReserva'] === 'pendiente de pago';
    }

    // --- Cancelación ------------------------------------------------------

    public function cancelar(string $id): void
    {
        Auth::requireLogin();
        $this->exigirCsrf();

        $reserva = $this->reservaPropia($id);

        if ($reserva === null) {
            return;
        }

        if ($reserva['estadoReserva'] === 'cancelada') {
            Session::flash('error', 'Esta reserva ya estaba cancelada.');
            header('Location: /reservas/' . $reserva['codReserva']);
            exit;
        }

        if (!$this->sePuedeCancelar($reserva)) {
            Session::flash(
                'error',
                'No se puede cancelar: las reservas confirmadas solo se cancelan hasta '
                . $this->horasMinimasCancelacion() . ' horas antes de la salida del vuelo.'
            );
            header('Location: /reservas/' . $reserva['codReserva']);
            exit;
        }

        $codPromocion = $reserva['codPromocion'] !== null ? (int) $reserva['codPromocion'] : null;

        if (Reserva::cancelar((int) $reserva['codReserva'], $codPromocion)) {
            $this->avisarCancelacion($reserva);
            Session::flash('exito', 'Cancelamos la reserva ' . $reserva['codigoReserva'] . ' y devolvimos los asientos al vuelo. Te mandamos la confirmación por correo.');
        } else {
            Session::flash('error', 'Esa reserva ya estaba cancelada.');
        }

        header('Location: /reservas/' . $reserva['codReserva']);
        exit;
    }

    /**
     * Una reserva pendiente de pago se puede cancelar siempre (todavía no hay
     * compromiso comercial). Una confirmada, solo si faltan más de las horas
     * mínimas para la salida del vuelo.
     */
    private function sePuedeCancelar(array $reserva): bool
    {
        if ($reserva['estadoReserva'] === 'cancelada') {
            return false;
        }

        if ($reserva['estadoReserva'] === 'pendiente de pago') {
            return true;
        }

        $salida = new DateTimeImmutable($reserva['fechaSalidaVuelo'] . ' ' . $reserva['horaSalidaVuelo']);
        $horasRestantes = ($salida->getTimestamp() - time()) / 3600;

        return $horasRestantes >= $this->horasMinimasCancelacion();
    }

    // --- Auxiliares -------------------------------------------------------

    /**
     * Busca la reserva y verifica que sea del usuario logueado. Si no es suya
     * responde 404 y no 403: así, cambiando el id en la URL, no se puede
     * averiguar siquiera si esa reserva existe.
     */
    private function reservaPropia(string $id): ?array
    {
        $reserva = Reserva::find((int) $id);

        if ($reserva === null || (int) $reserva['codusuario'] !== Auth::id()) {
            $this->paginaNoEncontrada('La reserva que buscás no existe.');

            return null;
        }

        return $reserva;
    }

    private function paginaNoEncontrada(string $mensaje): void
    {
        http_response_code(404);
        $tituloPagina = 'No encontrado — AeroEB';
        $contenidoHtml = '<h1>No encontrado</h1><p>' . htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p><a href="/mi-cuenta/reservas">Ver mis reservas</a></p>';

        require dirname(__DIR__) . '/Views/layouts/base.php';
    }

    private function exigirCsrf(): void
    {
        if (!Csrf::validate($_POST['csrf_token'] ?? null)) {
            Csrf::rechazar();
        }
    }

    private function horasMinimasCancelacion(): int
    {
        $config = require dirname(__DIR__, 2) . '/config/config.php';

        return (int) ($config['app']['horas_min_cancelacion'] ?? 72);
    }

    private function horasParaPagar(): int
    {
        $config = require dirname(__DIR__, 2) . '/config/config.php';

        return (int) ($config['app']['horas_para_pagar'] ?? 24);
    }

    /** Hasta cuándo se puede pagar una reserva pendiente antes de que se cancele sola. */
    private function vencimientoDelPago(array $reserva): DateTimeImmutable
    {
        return (new DateTimeImmutable($reserva['fechaReserva']))->modify('+' . $this->horasParaPagar() . ' hours');
    }

    /** Confirmación de la cancelación (flujo 3 del informe: "recibe un correo de confirmación"). */
    private function avisarCancelacion(array $reserva): void
    {
        $usuario = Auth::user();

        $cuerpo = '<p>Hola, ' . htmlspecialchars($usuario['nombre'], ENT_QUOTES, 'UTF-8') . ':</p>'
            . '<p>Cancelamos tu reserva <strong>' . htmlspecialchars($reserva['codigoReserva'], ENT_QUOTES, 'UTF-8') . '</strong>'
            . ' del vuelo ' . htmlspecialchars($reserva['origenVuelo'] . ' a ' . $reserva['destinoVuelo'], ENT_QUOTES, 'UTF-8')
            . ' del ' . htmlspecialchars(date('d/m/Y', strtotime($reserva['fechaSalidaVuelo'])), ENT_QUOTES, 'UTF-8') . '.</p>'
            . '<p>Los asientos volvieron a quedar disponibles. Si fue un error, podés volver a reservar desde el sitio.</p>';

        Mailer::enviar($usuario['email'], $usuario['nombre'], 'Cancelaste tu reserva ' . $reserva['codigoReserva'], $cuerpo);
    }

    private function enviarComprobante(?array $reserva): void
    {
        if ($reserva === null) {
            return;
        }

        $usuario = Auth::user();

        $cuerpo = '<p>¡Hola, ' . htmlspecialchars($usuario['nombre'], ENT_QUOTES, 'UTF-8') . '!</p>'
            . '<p>Confirmamos tu reserva. Este es tu comprobante:</p>'
            . '<ul>'
            . '<li>Localizador: <strong>' . htmlspecialchars($reserva['codigoReserva'], ENT_QUOTES, 'UTF-8') . '</strong></li>'
            . '<li>Vuelo: ' . htmlspecialchars($reserva['origenVuelo'] . ' a ' . $reserva['destinoVuelo'], ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li>Aerolínea: ' . htmlspecialchars($reserva['nombreAerolinea'], ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li>Salida: ' . htmlspecialchars(date('d/m/Y', strtotime($reserva['fechaSalidaVuelo'])) . ' a las ' . substr($reserva['horaSalidaVuelo'], 0, 5), ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li>Asientos: ' . (int) $reserva['cantidadAsientos'] . '</li>'
            . '<li>Total pagado: $' . number_format((float) $reserva['montoTotal'], 2, ',', '.') . '</li>'
            . '</ul>'
            . '<p>Podés cancelar hasta ' . $this->horasMinimasCancelacion() . ' horas antes de la salida.</p>';

        Mailer::enviar($usuario['email'], $usuario['nombre'], 'Comprobante de tu reserva ' . $reserva['codigoReserva'], $cuerpo);
    }

    /**
     * Validación del pago simulado (wireframe del paso de pago): se revisa
     * solo el formato de la tarjeta, para que el formulario se comporte como
     * uno real. Los datos no se guardan ni se mandan a ninguna pasarela.
     *
     * @return array<string, string>
     */
    private function erroresDeTarjeta(array $post): array
    {
        $errores = [];

        $titular = trim((string) ($post['titular'] ?? ''));
        $numero = preg_replace('/\s+/', '', (string) ($post['tarjeta'] ?? ''));
        $vencimiento = trim((string) ($post['vencimiento'] ?? ''));
        $codigo = trim((string) ($post['codigo'] ?? ''));

        if ($titular === '' || mb_strlen($titular) > 100) {
            $errores['titular'] = 'Escribí el nombre del titular, como figura en la tarjeta.';
        }

        if (!preg_match('/^[0-9]{13,19}$/', $numero) || !self::pasaLuhn($numero)) {
            $errores['tarjeta'] = 'El número de tarjeta no es válido. Para probar podés usar 4111 1111 1111 1111.';
        }

        if (!preg_match('#^(0[1-9]|1[0-2])/([0-9]{2})$#', $vencimiento, $partes)) {
            $errores['vencimiento'] = 'Escribí el vencimiento con el formato mm/aa, por ejemplo 08/29.';
        } elseif ((int) ('20' . $partes[2] . $partes[1]) < (int) date('Ym')) {
            $errores['vencimiento'] = 'La tarjeta está vencida.';
        }

        if (!preg_match('/^[0-9]{3,4}$/', $codigo)) {
            $errores['codigo'] = 'El código de seguridad son los 3 o 4 números del dorso de la tarjeta.';
        }

        return $errores;
    }

    /** Dígito verificador de Luhn, el que usan todas las tarjetas de crédito. */
    private static function pasaLuhn(string $numero): bool
    {
        $suma = 0;
        $doblar = false;

        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $digito = (int) $numero[$i];

            if ($doblar) {
                $digito *= 2;
                if ($digito > 9) {
                    $digito -= 9;
                }
            }

            $suma += $digito;
            $doblar = !$doblar;
        }

        return $suma % 10 === 0;
    }
}
