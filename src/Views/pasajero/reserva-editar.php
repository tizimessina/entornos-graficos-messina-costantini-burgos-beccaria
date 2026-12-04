<?php
/**
 * @var array $reserva
 * @var array $vuelos       vuelos de la misma aerolínea y ruta (incluye el actual)
 * @var int $maxAsientos
 * @var string|null $error
 * @var array $datos
 */

use App\Helpers\Formato;

$codVueloActual = (int) $reserva['codVuelo'];
$cantidadActual = (int) $reserva['cantidadAsientos'];
$vueloElegido = (int) ($datos['codVuelo'] ?? $codVueloActual);
$cantidadElegida = (int) ($datos['cantidad'] ?? $cantidadActual);
$descuento = (float) $reserva['descuentoAplicado'];
?>
<h1>Modificar la reserva <?= htmlspecialchars($reserva['codigoReserva'], ENT_QUOTES, 'UTF-8') ?></h1>

<p class="ae-entrada">
    <?= htmlspecialchars($reserva['origenVuelo'] . ' → ' . $reserva['destinoVuelo'], ENT_QUOTES, 'UTF-8') ?>
    ·
    <?= htmlspecialchars($reserva['nombreAerolinea'], ENT_QUOTES, 'UTF-8') ?>
</p>

<?php if (!empty($error)): ?>
    <p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-7">
        <form class="ae-panel" method="post" action="/reservas/<?= (int) $reserva['codReserva'] ?>/editar">
            <h2 class="h5 mt-0">Elegí la nueva fecha o cantidad de asientos</h2>

            <?= \App\Core\Csrf::field() ?>

            <div>
                <label class="form-label" for="codVuelo">Fecha del vuelo</label>
                <select class="form-select" id="codVuelo" name="codVuelo" required aria-describedby="ayuda-vuelo">
                    <?php foreach ($vuelos as $vuelo): ?>
                        <?php
                        $cod = (int) $vuelo['codVuelo'];
                        // En el vuelo actual, los asientos de esta reserva también cuentan como libres.
                        $libres = (int) $vuelo['asientosDisponibles'] + ($cod === $codVueloActual ? $cantidadActual : 0);
                        ?>
                        <option value="<?= $cod ?>" <?= $cod === $vueloElegido ? 'selected' : '' ?>
                                <?= $libres < 1 ? 'disabled' : '' ?>>
                            <?= htmlspecialchars(Formato::fecha($vuelo['fechaSalidaVuelo']) . ' a las ' . Formato::hora($vuelo['horaSalidaVuelo']), ENT_QUOTES, 'UTF-8') ?>
                            · <?= htmlspecialchars(Formato::pesos($vuelo['precioVuelo']), ENT_QUOTES, 'UTF-8') ?> por pasajero
                            · <?= $libres ?> <?= $libres === 1 ? 'asiento libre' : 'asientos libres' ?>
                            <?= $cod === $codVueloActual ? '(vuelo actual)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p id="ayuda-vuelo">
                    Solo aparecen vuelos de <?= htmlspecialchars($reserva['nombreAerolinea'], ENT_QUOTES, 'UTF-8') ?>
                    con la misma ruta. Si cambia el precio del vuelo, se recalcula el total.
                </p>
            </div>

            <div>
                <label class="form-label" for="cantidad">Cantidad de asientos</label>
                <input class="form-control" type="number" id="cantidad" name="cantidad"
                       min="1" max="<?= $maxAsientos ?>" required
                       value="<?= $cantidadElegida ?>">
            </div>

            <?php if ($descuento > 0): ?>
                <p>
                    Se mantiene el descuento de la reserva:
                    <span class="ae-badge ae-badge-acento">&minus; <?= number_format($descuento, 2, ',', '.') ?> %</span>
                    <?php if (!empty($reserva['codigoPromocion'])): ?>
                        (código <?= htmlspecialchars($reserva['codigoPromocion'], ENT_QUOTES, 'UTF-8') ?>)
                    <?php endif; ?>
                </p>
            <?php endif; ?>

            <button class="btn btn-primary" type="submit">Guardar cambios</button>

            <p class="ae-nota mb-0">
                El plazo para pagar no cambia: sigue contando desde que hiciste la reserva.
            </p>
        </form>
    </div>

    <div class="col-12 col-lg-5">
        <section class="ae-panel" aria-labelledby="titulo-actual">
            <h2 id="titulo-actual" class="h5 mt-0">Reserva actual</h2>

            <dl class="ae-ficha">
                <dt>Salida</dt>
                <dd>
                    <?= htmlspecialchars(Formato::fecha($reserva['fechaSalidaVuelo']), ENT_QUOTES, 'UTF-8') ?>
                    a las <?= htmlspecialchars(Formato::hora($reserva['horaSalidaVuelo']), ENT_QUOTES, 'UTF-8') ?>
                </dd>

                <dt>Asientos</dt>
                <dd><?= $cantidadActual ?></dd>

                <dt>Total</dt>
                <dd class="ae-dato"><?= htmlspecialchars(Formato::pesos($reserva['montoTotal']), ENT_QUOTES, 'UTF-8') ?></dd>
            </dl>
        </section>
    </div>
</div>

<p class="mt-4">
    <a class="btn btn-outline-secondary" href="/reservas/<?= (int) $reserva['codReserva'] ?>">Volver a la reserva sin cambiar nada</a>
</p>
