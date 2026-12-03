// Comprueba en un DOM simulado las opciones de esquema, lote y rezago de varicela.
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const elements = new Map();
function element(id) {
    if (!elements.has(id)) {
        elements.set(id, {
            value: "", hidden: false, disabled: false, required: false, checked: false,
            children: [],
            set innerHTML(value) { if (value === "") this.children = []; },
            handlers: {},
            addEventListener(event, handler) {
                (this.handlers[event] ||= []).push(handler);
            },
            dispatch(event) {
                for (const handler of this.handlers[event] || []) handler.call(this);
            },
            dispatchEvent(event) { this.dispatch(event.type); },
            appendChild(child) {
                this.children.push(child);
                if (child.selected) this.value = child.value;
            },
            replaceChildren(...options) {
                this.children = options;
                this.options = options;
                this.value = options.length ? options[0].value : "";
            }
        });
    }
    return elements.get(id);
}

const context = {
    document: { getElementById: element, createElement: () => ({}) },
    Option: function(text, value, defaultSelected, selected) {
        this.text = text; this.value = value; this.selected = selected;
    },
    Event: function(type) { this.type = type; },
    idBiologicoSrp: null, idBiologicoVph: 3, idBiologicoHepatitisB: 4,
    idBiologicoSr: 5, idBiologicoVaricela: 1, idBiologicoHepatitisA: 2,
    idBiologicoDpt: null, fechaNacimientoPaciente: "2020-05-15", fechaActual: "2025-06-01",
    rangoDosisCero: { inicio: "", fin: "" }, personalSaludPaciente: false,
    biologicosConPreguntaReemplazo: [], idEsquemaActual: 1,
    vacunasDisponibles: [
        { id_biologico: 1, nombre_biologico: "Varicela", id_esquema: 1 },
        { id_biologico: 2, nombre_biologico: "Hepatitis A", id_esquema: 1 },
        { id_biologico: 3, nombre_biologico: "VPH", id_esquema: 2 }
    ],
    datosDosis: [
        { id_biologico: 1, id_esquema: 1, nombre_esquema: "Actual", id_esquema_biologico_dosis: 11, nombre_dosis: "Primera" },
        { id_biologico: 2, id_esquema: 1, nombre_esquema: "Actual", id_esquema_biologico_dosis: 21, nombre_dosis: "Única" },
        { id_biologico: 3, id_esquema: 2, nombre_esquema: "Anterior", id_esquema_biologico_dosis: 31, nombre_dosis: "Única" }
    ],
    datosLotes: [],
    presentacionesPorBiologico: {}, reemplazosPorBiologico: {}, biologicosReemplazo: []
};
vm.createContext(context);
const scriptVacunacion = process.argv[2] || path.join(__dirname, "..", "vacunacion", "js", "vacunacion.js");
vm.runInContext(fs.readFileSync(scriptVacunacion, "utf8"), context);

const vacuna = element("vacuna");
const fecha = element("fecha_aplicacion");
const casilla = element("rezago-varicela");
const seccion = element("seccion-rezago-varicela");
const hepatitis = element("clasificacion-varicela-hepatitis-a");

vacuna.value = "1";
fecha.value = "2022-05-14";
vacuna.dispatch("change");
assert.equal(element("dosis").disabled, false);
assert.deepEqual(element("dosis").children.map(option => String(option.value)), ["", "11"]);
assert.equal(seccion.hidden, true);
assert.equal(hepatitis.disabled, true);

fecha.value = "2022-05-15";
fecha.dispatch("change");
assert.equal(seccion.hidden, false);
assert.equal(casilla.disabled, false);
assert.equal(casilla.required, true);
casilla.checked = true;
fecha.value = "2025-05-14";
fecha.dispatch("change");
assert.equal(casilla.checked, true);
fecha.value = "2025-05-15";
fecha.dispatch("change");
assert.equal(seccion.hidden, true);
assert.equal(casilla.checked, false);
assert.equal(casilla.required, false);

vacuna.value = "2";
vacuna.dispatch("change");
assert.deepEqual(element("dosis").children.map(option => String(option.value)), ["", "21"]);
assert.equal(hepatitis.required, false);
assert.deepEqual(hepatitis.options.map(option => option.value), ["", "rezago", "riesgo"]);
assert.equal(seccion.hidden, true);
assert.deepEqual(vacuna.children.map(option => String(option.value)), ["", "1", "2"]);
element("tipo-registro").value = "antecedente";
element("tipo-registro").dispatch("change");
assert.deepEqual(vacuna.children.map(option => String(option.value)), ["", "1", "2", "3"]);
vacuna.value = "3";
vacuna.dispatch("change");
assert.deepEqual(element("dosis").children.map(option => String(option.value)), ["", "31"]);
assert.equal(element("lote").value, "solo_registro");
assert.equal(fecha.min, "2020-05-15");
assert.equal(fecha.max, "2025-06-01");
assert.equal(element("clasificacion-vph").disabled, true);
element("tipo-registro").value = "aplicacion";
element("tipo-registro").dispatch("change");
assert.deepEqual(vacuna.children.map(option => String(option.value)), ["", "1", "2"]);
assert.equal(element("lote").disabled, true);
assert.equal(fecha.min, "");
assert.equal(fecha.max, "");
console.log("Pruebas de formulario de varicela correctas.");
