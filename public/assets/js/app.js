/**
 * AeroEB — el único JavaScript propio del sitio. Muestra en español los
 * mensajes de la validación de formularios, evita que un doble clic mande el
 * mismo formulario dos veces y suma ayudas a algunos campos: el ojito de las
 * contraseñas, el formato del número de tarjeta, el aviso de contraseñas
 * distintas, el mínimo de las fechas "hasta" y el total estimado de la
 * reserva. Todo es una mejora: sin JavaScript los formularios andan igual. El sitio
 * funciona igual con JavaScript apagado: del lado del servidor, el patrón
 * POST/Redirect/GET ya impide que recargar la página repita la operación,
 * y la reserva se crea dentro de una transacción con SELECT ... FOR UPDATE.
 * Esto es solo para que el usuario no clickee dos veces y se confunda.
 */
(function () {
    'use strict';

    document.addEventListener('submit', function (evento) {
        var formulario = evento.target;

        if (!(formulario instanceof HTMLFormElement)) {
            return;
        }

        // Si ya se mandó, cortamos el segundo envío acá.
        if (formulario.dataset.enviando === '1') {
            evento.preventDefault();
            return;
        }

        // Un formulario que no pasó la validación del navegador no se envió:
        // no hay que bloquearlo o el usuario queda sin poder corregirlo.
        if (typeof formulario.checkValidity === 'function' && !formulario.checkValidity()) {
            return;
        }

        formulario.dataset.enviando = '1';

        var boton = evento.submitter;

        if (!boton) {
            return;
        }

        /*
         * Importante: el botón se deshabilita en un setTimeout y no acá mismo.
         * Varios formularios mandan el dato en el propio botón, como
         * <button name="decision" value="aprobada">. Si lo deshabilitamos
         * durante el evento submit, el navegador puede no mandar ese valor y
         * la acción llega incompleta al servidor.
         */
        window.setTimeout(function () {
            boton.disabled = true;
            boton.setAttribute('aria-disabled', 'true');

            if (boton.tagName === 'BUTTON') {
                boton.dataset.textoOriginal = boton.textContent;
                boton.textContent = 'Enviando...';
            }
        }, 0);
    });

    /*
     * Validación del lado del cliente. Las reglas son los atributos de HTML5
     * de cada campo (required, type="email", minlength, pattern...); acá solo
     * se reemplaza el mensaje del navegador por uno en español, porque si no
     * sale en el idioma del navegador. Un campo con pattern puede traer su
     * propio mensaje en data-mensaje. El servidor vuelve a validar todo igual.
     */
    function mensajeDe(campo) {
        var v = campo.validity;

        // "Repetir contraseña": tiene que ser igual al campo que indica data-igual-a.
        if (contrasenasDistintas(campo)) {
            return 'Las contraseñas no coinciden.';
        }

        if (v.valueMissing) {
            if (campo.type === 'checkbox') {
                return 'Marcá esta casilla para continuar.';
            }
            return campo.tagName === 'SELECT' ? 'Elegí una opción de la lista.' : 'Completá este campo.';
        }
        if (v.typeMismatch && campo.type === 'email') {
            return 'Escribí un correo válido, por ejemplo nombre@dominio.com.';
        }
        if (v.patternMismatch || v.typeMismatch) {
            return campo.dataset.mensaje || 'El formato no es válido.';
        }
        if (v.tooShort) {
            return 'Tiene que tener al menos ' + campo.minLength + ' caracteres.';
        }
        if (v.tooLong) {
            return 'No puede tener más de ' + campo.maxLength + ' caracteres.';
        }
        if (v.badInput) {
            return 'Escribí un número válido.';
        }
        if (v.rangeUnderflow && campo.type === 'date') {
            return 'La fecha no puede ser anterior al ' + campo.min.split('-').reverse().join('/') + '.';
        }
        if (v.rangeUnderflow) {
            return 'El valor mínimo es ' + campo.min + '.';
        }
        if (v.rangeOverflow && campo.type === 'date') {
            return 'La fecha no puede ser posterior al ' + campo.max.split('-').reverse().join('/') + '.';
        }
        if (v.rangeOverflow) {
            return 'El valor máximo es ' + campo.max + '.';
        }
        if (v.stepMismatch) {
            return 'El valor no es válido.';
        }
        return '';
    }

    // "invalid" no burbujea: se escucha en la fase de captura.
    document.addEventListener('invalid', function (evento) {
        var campo = evento.target;

        if (typeof campo.setCustomValidity !== 'function') {
            return;
        }

        campo.setCustomValidity('');
        campo.setCustomValidity(mensajeDe(campo));
        campo.setAttribute('aria-invalid', 'true');
    }, true);

    // Apenas el usuario corrige, se limpia el mensaje para que el navegador vuelva a evaluar.
    function limpiar(evento) {
        var campo = evento.target;

        if (typeof campo.setCustomValidity === 'function' && campo.dataset) {
            // Las contraseñas distintas siguen siendo un error aunque se esté escribiendo.
            campo.setCustomValidity(contrasenasDistintas(campo) ? 'Las contraseñas no coinciden.' : '');

            if (campo.checkValidity()) {
                campo.removeAttribute('aria-invalid');
            }
        }
    }

    document.addEventListener('input', limpiar);
    document.addEventListener('change', limpiar);

    /*
     * Ojito para ver lo que se escribió en un campo de tipo password. Se marca
     * el campo con data-ojito y acá se le agrega el botón al lado. Si
     * data-ojito trae un número (el código de seguridad de la tarjeta), el
     * valor se muestra esos milisegundos y vuelve a ocultarse solo; si no,
     * el botón alterna entre mostrar y ocultar.
     */
    var ICONO_OJO = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" focusable="false">'
        + '<path d="M8 3C4.4 3 1.5 5.6.3 8c1.2 2.4 4.1 5 7.7 5s6.5-2.6 7.7-5C14.5 5.6 11.6 3 8 3zm0 8.2A3.2 3.2 0 1 1 8 4.8a3.2 3.2 0 0 1 0 6.4zM8 6.3a1.7 1.7 0 1 0 0 3.4 1.7 1.7 0 0 0 0-3.4z"/></svg>';

    function agregarOjito(campo) {
        var milisegundos = parseInt(campo.dataset.ojito, 10) || 0;
        var nombre = milisegundos > 0 ? 'el código' : 'la contraseña';
        var temporizador = null;

        // El campo y el botón van juntos en un input-group de Bootstrap.
        var grupo = document.createElement('div');
        grupo.className = 'input-group';
        campo.parentNode.insertBefore(grupo, campo);
        grupo.appendChild(campo);

        var boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'btn btn-outline-secondary';
        boton.innerHTML = ICONO_OJO;
        boton.setAttribute('aria-controls', campo.id);
        grupo.appendChild(boton);

        function mostrar(visible) {
            campo.type = visible ? 'text' : 'password';
            boton.setAttribute('aria-pressed', visible ? 'true' : 'false');
            boton.setAttribute('aria-label', (visible ? 'Ocultar ' : 'Mostrar ') + nombre);
        }

        mostrar(false);

        boton.addEventListener('click', function () {
            if (milisegundos > 0) {
                window.clearTimeout(temporizador);
                mostrar(true);
                temporizador = window.setTimeout(function () {
                    mostrar(false);
                }, milisegundos);
            } else {
                mostrar(campo.type === 'password');
            }
        });
    }

    document.querySelectorAll('input[data-ojito]').forEach(agregarOjito);

    /*
     * Número de tarjeta en grupos de 4 (0000 0000 0000 0000) mientras se
     * escribe. El servidor saca los espacios antes de validar, así que es
     * solo para que se lea mejor. Se cuida que el cursor no salte al final
     * si el usuario corrige un número del medio.
     */
    function formatearTarjeta(evento) {
        var campo = evento.target;
        var digitosAntesDelCursor = campo.value.slice(0, campo.selectionStart).replace(/\D/g, '').length;
        var digitos = campo.value.replace(/\D/g, '').slice(0, 16);

        campo.value = digitos.replace(/(\d{4})(?=\d)/g, '$1 ');

        // Se ubica el cursor después de la misma cantidad de dígitos que antes.
        var posicion = 0;
        var contados = 0;
        while (posicion < campo.value.length && contados < digitosAntesDelCursor) {
            if (/\d/.test(campo.value.charAt(posicion))) {
                contados++;
            }
            posicion++;
        }
        campo.setSelectionRange(posicion, posicion);
    }

    document.querySelectorAll('input[data-tarjeta]').forEach(function (campo) {
        campo.addEventListener('input', formatearTarjeta);
    });

    /*
     * "Repetir contraseña": avisa en el momento si no coincide con la otra.
     * El campo trae data-igual-a con el id del campo original. Además del
     * texto visible, se marca el campo como inválido para que el navegador
     * no deje enviar el formulario (el servidor lo vuelve a controlar).
     */
    function contrasenasDistintas(campo) {
        if (!campo.dataset || !campo.dataset.igualA) {
            return false;
        }

        var original = document.getElementById(campo.dataset.igualA);

        return original !== null && campo.value !== '' && campo.value !== original.value;
    }

    document.querySelectorAll('input[data-igual-a]').forEach(function (repetida) {
        var original = document.getElementById(repetida.dataset.igualA);

        if (original === null) {
            return;
        }

        var aviso = document.createElement('p');
        aviso.id = 'aviso-' + repetida.id;
        aviso.className = 'text-danger';
        aviso.setAttribute('aria-live', 'polite');
        aviso.hidden = true;

        // Va debajo del campo (o de su input-group, si ya tiene el ojito).
        var contenedor = repetida.closest('.input-group') || repetida;
        contenedor.insertAdjacentElement('afterend', aviso);

        function revisar() {
            var distintas = contrasenasDistintas(repetida);

            aviso.textContent = distintas ? 'Las contraseñas no coinciden.' : '';
            aviso.hidden = !distintas;
            repetida.setCustomValidity(distintas ? 'Las contraseñas no coinciden.' : '');
        }

        // limpiar() también tiene en cuenta este caso, así que no se pisan.
        repetida.addEventListener('input', revisar);
        original.addEventListener('input', revisar);
    });

    /*
     * Pares de fechas desde/hasta: el "hasta" no puede quedar antes del
     * "desde" y el "desde" no puede quedar después del "hasta", sin importar
     * en qué orden se carguen. El campo "hasta" trae data-fecha-desde con el
     * id del campo "desde"; acá se le pone min al "hasta" y max al "desde", y
     * el calendario del navegador ya no deja elegir los días fuera de rango.
     * Si un campo ya trae min o max desde el servidor (por ejemplo, "hoy" en
     * el buscador), se respeta: se usa el más restrictivo de los dos. Si igual
     * queda una fecha fuera de rango, el formulario no se envía
     * (rangeUnderflow / rangeOverflow) y el servidor también lo controla.
     */
    document.querySelectorAll('input[data-fecha-desde]').forEach(function (hasta) {
        var desde = document.getElementById(hasta.dataset.fechaDesde);

        if (desde === null) {
            return;
        }

        // Límites que vinieron en el HTML. Las fechas aaaa-mm-dd se comparan como texto.
        var minimoBase = hasta.getAttribute('min') || '';
        var maximoBase = desde.getAttribute('max') || '';

        function ponerLimite(campo, atributo, valor) {
            if (valor) {
                campo.setAttribute(atributo, valor);
            } else {
                campo.removeAttribute(atributo);
            }
        }

        function actualizarLimites() {
            var minimo = desde.value > minimoBase ? desde.value : minimoBase;
            var maximo = maximoBase;

            if (hasta.value && (!maximo || hasta.value < maximo)) {
                maximo = hasta.value;
            }

            ponerLimite(hasta, 'min', minimo);
            ponerLimite(desde, 'max', maximo);
        }

        actualizarLimites();
        [desde, hasta].forEach(function (campo) {
            campo.addEventListener('input', actualizarLimites);
            campo.addEventListener('change', actualizarLimites);
        });
    });

    /*
     * Total estimado en el formulario de reserva: se recalcula al cambiar la
     * promoción o la cantidad de asientos. Es solo informativo: el total que
     * vale es el que calcula el servidor al crear la reserva.
     */
    var totalEstimado = document.getElementById('total-estimado');

    if (totalEstimado !== null) {
        var cantidad = document.getElementById('cantidad');
        var promo = document.getElementById('codigoPromo');

        var recalcular = function () {
            var precio = parseFloat(totalEstimado.dataset.precio) || 0;
            var asientos = parseInt(cantidad.value, 10) || 0;
            var descuento = promo ? parseFloat(promo.options[promo.selectedIndex].dataset.descuento) || 0 : 0;
            var total = precio * asientos * (1 - descuento / 100);

            totalEstimado.textContent = '$' + total.toLocaleString('es-AR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        };

        cantidad.addEventListener('input', recalcular);
        if (promo) {
            promo.addEventListener('change', recalcular);
        }
    }
}());
