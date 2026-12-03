// Sincroniza los campos del formulario con el biológico, la dosis, la fecha y el tipo de registro.
const vacuna = document.getElementById("vacuna");
const tipoRegistro = document.getElementById("tipo-registro");
const dosis = document.getElementById("dosis");
const lote = document.getElementById("lote");
const etiquetaLote = document.getElementById("etiqueta-lote");
const seccionReemplazo = document.getElementById("seccion-reemplazo");
const reemplazo = document.getElementById("reemplazo");
const datosReemplazo = document.getElementById("datos-reemplazo");
const biologicoReemplazo = document.getElementById("biologico-reemplazo");
const motivoReemplazo = document.getElementById("motivo-reemplazo");
const seccionDosisCero = document.getElementById("seccion-dosis-cero");
const dosisCero = document.getElementById("dosis_cero");
const seccionClasificacionVph = document.getElementById("seccion-clasificacion-vph");
const clasificacionVph = document.getElementById("clasificacion-vph");
const seccionClasificacionHepatitisB = document.getElementById("seccion-clasificacion-hepatitis-b");
const clasificacionHepatitisB = document.getElementById("clasificacion-hepatitis-b");
const seccionClasificacionSr = document.getElementById("seccion-clasificacion-sr");
const clasificacionSr = document.getElementById("clasificacion-sr");
const seccionClasificacionVaricelaHepatitisA = document.getElementById("seccion-clasificacion-varicela-hepatitis-a");
const clasificacionVaricelaHepatitisA = document.getElementById("clasificacion-varicela-hepatitis-a");
const seccionRezagoVaricela = document.getElementById("seccion-rezago-varicela");
const rezagoVaricela = document.getElementById("rezago-varicela");
const seccionClasificacionDpt = document.getElementById("seccion-clasificacion-dpt");
const sinAntecedenteDpt = document.getElementById("sin-antecedente-dpt");
const fechaAplicacion = document.getElementById("fecha_aplicacion");

// Las clasificaciones y opciones especiales solo se solicitan cuando aplican al registro.
function actualizarDosisCero() {
    const corresponde = idBiologicoSrp !== null
        && String(vacuna.value) === String(idBiologicoSrp)
        && fechaAplicacion.value !== ""
        && fechaAplicacion.value >= rangoDosisCero.inicio
        && fechaAplicacion.value <= rangoDosisCero.fin;
    seccionDosisCero.hidden = !corresponde;
    dosisCero.disabled = !corresponde;
    dosisCero.required = corresponde;
    if (!corresponde) {
        dosisCero.value = "";
    }
}

function actualizarClasificacionVph() {
    const esVph = tipoRegistro.value !== "antecedente" && String(vacuna.value) === String(idBiologicoVph);
    seccionClasificacionVph.hidden = !esVph;
    clasificacionVph.disabled = !esVph;
    clasificacionVph.required = esVph;
    if (!esVph) {
        clasificacionVph.value = "";
    }
}

function actualizarClasificacionHepatitisB() {
    const esHepatitisB = tipoRegistro.value !== "antecedente" && String(vacuna.value) === String(idBiologicoHepatitisB);
    const dosisSeleccionada = datosDosis.find(function(item) {
        return String(item.id_esquema_biologico_dosis) === String(dosis.value);
    });
    const nombreDosis = dosisSeleccionada
        ? dosisSeleccionada.nombre_dosis.toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "")
        : "";
    const esPrimeraSegunda = /(^|\D)(1|2)(\D|$)|primera|segunda/.test(nombreDosis);
    const nacimientoMs = Date.parse(fechaNacimientoPaciente + "T00:00:00Z");
    const aplicacionMs = Date.parse(fechaAplicacion.value + "T00:00:00Z");
    const edadEnDiasAlAplicar = Number.isFinite(nacimientoMs) && Number.isFinite(aplicacionMs)
        ? Math.floor((aplicacionMs - nacimientoMs) / 86400000)
        : null;
    const esUnicaNeonatal = edadEnDiasAlAplicar !== null
        && edadEnDiasAlAplicar >= 0
        && edadEnDiasAlAplicar <= 7
        && nombreDosis.includes("unica");
    const pedirClasificacion = esHepatitisB
        && esPrimeraSegunda
        && !personalSaludPaciente
        && !esUnicaNeonatal;

    seccionClasificacionHepatitisB.hidden = !pedirClasificacion;
    clasificacionHepatitisB.disabled = !pedirClasificacion;
    clasificacionHepatitisB.required = pedirClasificacion;
    if (!pedirClasificacion) {
        clasificacionHepatitisB.value = "";
    }
}

function actualizarClasificacionSr() {
    const esSr = tipoRegistro.value !== "antecedente" && idBiologicoSr !== null
        && String(vacuna.value) === String(idBiologicoSr);
    seccionClasificacionSr.hidden = !esSr;
    clasificacionSr.disabled = !esSr;
    clasificacionSr.required = esSr;
    if (!esSr) {
        clasificacionSr.value = "";
    }
}

function actualizarClasificacionVaricelaHepatitisA() {
    const idSeleccionado = String(vacuna.value);
    const esHepatitisA = tipoRegistro.value !== "antecedente" && idBiologicoHepatitisA !== null
        && idSeleccionado === String(idBiologicoHepatitisA);
    seccionClasificacionVaricelaHepatitisA.hidden = !esHepatitisA;
    clasificacionVaricelaHepatitisA.disabled = !esHepatitisA;
    clasificacionVaricelaHepatitisA.required = false;
    clasificacionVaricelaHepatitisA.replaceChildren(
        new Option("NINGUNA (AUTOMÁTICA A LOS 18 MESES)", ""),
        ...(esHepatitisA
            ? [
                new Option("Rezagos 2 a 4 años", "rezago"),
                new Option("Población en riesgo", "riesgo")
            ]
            : [])
    );
    clasificacionVaricelaHepatitisA.value = "";
}

// Calcula la edad cumplida en la fecha de aplicación usando fechas UTC.
function edadEnAniosAlAplicar() {
    const nacimientoMs = Date.parse(fechaNacimientoPaciente + "T00:00:00Z");
    const aplicacionMs = Date.parse(fechaAplicacion.value + "T00:00:00Z");
    if (!Number.isFinite(nacimientoMs) || !Number.isFinite(aplicacionMs) || aplicacionMs < nacimientoMs) {
        return null;
    }

    const nacimiento = new Date(nacimientoMs);
    const aplicacion = new Date(aplicacionMs);
    let edad = aplicacion.getUTCFullYear() - nacimiento.getUTCFullYear();
    if (
        aplicacion.getUTCMonth() < nacimiento.getUTCMonth()
        || (
            aplicacion.getUTCMonth() === nacimiento.getUTCMonth()
            && aplicacion.getUTCDate() < nacimiento.getUTCDate()
        )
    ) {
        edad--;
    }
    return edad;
}

function actualizarRezagoVaricela() {
    const edad = edadEnAniosAlAplicar();
    const corresponde = tipoRegistro.value !== "antecedente" && idBiologicoVaricela !== null
        && String(vacuna.value) === String(idBiologicoVaricela)
        && edad !== null
        && edad >= 2
        && edad <= 4;
    seccionRezagoVaricela.hidden = !corresponde;
    rezagoVaricela.disabled = !corresponde;
    rezagoVaricela.required = corresponde;
    if (!corresponde) {
        rezagoVaricela.checked = false;
    }
}

function actualizarClasificacionDpt() {
    const dosisSeleccionada = datosDosis.find(function(item) {
        return String(item.id_esquema_biologico_dosis) === String(dosis.value);
    });
    const nombreDosis = dosisSeleccionada
        ? dosisSeleccionada.nombre_dosis.toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "")
        : "";
    const edad = edadEnAniosAlAplicar();
    const corresponde = tipoRegistro.value !== "antecedente" && idBiologicoDpt !== null
        && String(vacuna.value) === String(idBiologicoDpt)
        && nombreDosis.includes("unica")
        && edad !== null
        && edad >= 5
        && edad <= 6;

    seccionClasificacionDpt.hidden = !corresponde;
    sinAntecedenteDpt.disabled = !corresponde;
    if (!corresponde) {
        sinAntecedenteDpt.checked = false;
    }
}

// Carga lotes del biológico elegido; los antecedentes se guardan sin afectar inventario.
function cargarLotes(idBiologico) {
    lote.innerHTML = "";

    const opcionInicial = document.createElement("option");
    opcionInicial.value = "";
    lote.appendChild(opcionInicial);

    if (idBiologico === "") {
        opcionInicial.textContent = "PRIMERO SELECCIONE UNA VACUNA";
        lote.disabled = true;
        return;
    }

    opcionInicial.textContent = "SELECCIONE UN LOTE";
    lote.disabled = false;

    if (tipoRegistro.value === "antecedente") {
        lote.appendChild(new Option("SOLO REGISTRO (SIN INVENTARIO NI REPORTES)", "solo_registro", true, true));
        return;
    }

    let hayLotesDisponibles = false;
    datosLotes.forEach(function(item) {
        if (String(item.id_biologico) !== String(idBiologico)) {
            return;
        }

        const opcion = document.createElement("option");
        opcion.value = item.id_lote;
        opcion.textContent =
            item.nombre_biologico +
            " - " +
            item.nombre_presentacion +
            " - LOTE: " +
            item.numero_lote +
            " - CAD: " +
            item.fecha_caducidad;
        lote.appendChild(opcion);
        hayLotesDisponibles = true;
    });

    if (!hayLotesDisponibles) {
        opcionInicial.textContent = "NO HAY LOTES DISPONIBLES PARA ESTA VACUNA";
    }
}

function idBiologicoDelLote() {
    return reemplazo.value === "1"
        ? biologicoReemplazo.value
        : vacuna.value;
}

function actualizarLotes() {
    cargarLotes(idBiologicoDelLote());
}

function cargarBiologicosReemplazo() {
    biologicoReemplazo.innerHTML = "";

    const opcionInicial = document.createElement("option");
    opcionInicial.value = "";
    biologicoReemplazo.appendChild(opcionInicial);

    if (vacuna.value === "") {
        opcionInicial.textContent = "PRIMERO SELECCIONE LA VACUNA DEL ESQUEMA";
        biologicoReemplazo.disabled = true;
        return;
    }

    const idsReemplazo = reemplazosPorBiologico[String(vacuna.value)] || [];
    if (idsReemplazo.length === 0) {
        opcionInicial.textContent =
            "NO HAY UN BIOLÓGICO DE REEMPLAZO CONFIGURADO PARA ESTA VACUNA";
        biologicoReemplazo.disabled = true;
        return;
    }

    opcionInicial.textContent = "SELECCIONE EL BIOLÓGICO DE REEMPLAZO";
    biologicoReemplazo.disabled = false;

    idsReemplazo.forEach(function(idBiologico) {
        const item = biologicosReemplazo.find(function(biologico) {
            return String(biologico.id_biologico) === String(idBiologico);
        });
        if (!item) {
            return;
        }

        const opcion = document.createElement("option");
        opcion.value = item.id_biologico;
        opcion.textContent = item.nombre_biologico;
        biologicoReemplazo.appendChild(opcion);
    });
}

function actualizarModoReemplazo() {
    const estaReemplazando = reemplazo.value === "1";
    datosReemplazo.hidden = !estaReemplazando;
    etiquetaLote.textContent = estaReemplazando
        ? "LOTE DEL BIOLÓGICO DE REEMPLAZO:"
        : "LOTE DE LA VACUNA DEL ESQUEMA:";
    biologicoReemplazo.required = estaReemplazando;
    motivoReemplazo.required = estaReemplazando;
    biologicoReemplazo.disabled = !estaReemplazando;
    motivoReemplazo.disabled = !estaReemplazando;

    if (estaReemplazando) {
        cargarBiologicosReemplazo();
    } else {
        biologicoReemplazo.value = "";
        motivoReemplazo.value = "";
    }
    actualizarLotes();
}

function actualizarPreguntaReemplazo() {
    const preguntar = tipoRegistro.value !== "antecedente" && biologicosConPreguntaReemplazo.some(function(id) {
        return String(id) === String(vacuna.value);
    });
    seccionReemplazo.hidden = !preguntar;
    reemplazo.disabled = !preguntar;
    reemplazo.required = preguntar;
    reemplazo.value = "";
    actualizarModoReemplazo();
}

vacuna.addEventListener("change", function() {
    const idBiologico = this.value;
    dosis.innerHTML = "";
    actualizarPreguntaReemplazo();
    actualizarDosisCero();

    if (idBiologico === "") {
        dosis.disabled = true;
        dosis.innerHTML = `
            <option value="">
                PRIMERO SELECCIONE UNA VACUNA
            </option>
        `;
        actualizarClasificacionVph();
        actualizarClasificacionHepatitisB();
        actualizarClasificacionSr();
        actualizarClasificacionVaricelaHepatitisA();
        actualizarRezagoVaricela();
        actualizarClasificacionDpt();
        return;
    }

    dosis.disabled = false;
    const opcionInicialDosis = document.createElement("option");
    opcionInicialDosis.value = "";
    opcionInicialDosis.textContent = "SELECCIONE UNA DOSIS";
    dosis.appendChild(opcionInicialDosis);

    datosDosis.forEach(function(item) {
        if (String(item.id_biologico) === String(idBiologico)
            && (tipoRegistro.value === "antecedente" || Number(item.id_esquema) === idEsquemaActual)) {
            const opcion = document.createElement("option");
            opcion.value = item.id_esquema_biologico_dosis;
            opcion.textContent = item.nombre_dosis
                + (tipoRegistro.value === "antecedente" ? " - " + item.nombre_esquema : "");
            dosis.appendChild(opcion);
        }
    });

    actualizarClasificacionVph();
    actualizarClasificacionHepatitisB();
    actualizarClasificacionSr();
    actualizarClasificacionVaricelaHepatitisA();
    actualizarRezagoVaricela();
    actualizarClasificacionDpt();
});

// Limita las aplicaciones al esquema vigente y permite consultar esquemas previos como antecedentes.
function actualizarVacunasDisponibles() {
    fechaAplicacion.min = tipoRegistro.value === "antecedente" ? fechaNacimientoPaciente : "";
    fechaAplicacion.max = tipoRegistro.value === "antecedente" ? fechaActual : "";
    vacuna.replaceChildren(new Option("SELECCIONE UNA VACUNA", ""));
    const agregadas = new Set();
    vacunasDisponibles.forEach(function(item) {
        if (tipoRegistro.value !== "antecedente" && Number(item.id_esquema) !== idEsquemaActual) {
            return;
        }
        if (!agregadas.has(String(item.id_biologico))) {
            vacuna.appendChild(new Option(item.nombre_biologico, item.id_biologico));
            agregadas.add(String(item.id_biologico));
        }
    });
    vacuna.dispatchEvent(new Event("change"));
}

tipoRegistro.addEventListener("change", actualizarVacunasDisponibles);
reemplazo.addEventListener("change", actualizarModoReemplazo);
biologicoReemplazo.addEventListener("change", actualizarLotes);
dosis.addEventListener("change", actualizarClasificacionHepatitisB);
dosis.addEventListener("change", actualizarClasificacionDpt);
fechaAplicacion.addEventListener("change", actualizarClasificacionHepatitisB);
fechaAplicacion.addEventListener("change", actualizarDosisCero);
fechaAplicacion.addEventListener("change", actualizarRezagoVaricela);
fechaAplicacion.addEventListener("change", actualizarClasificacionDpt);
actualizarPreguntaReemplazo();
actualizarDosisCero();
actualizarClasificacionVph();
actualizarClasificacionHepatitisB();
actualizarClasificacionSr();
actualizarClasificacionVaricelaHepatitisA();
actualizarRezagoVaricela();
actualizarClasificacionDpt();
actualizarVacunasDisponibles();
