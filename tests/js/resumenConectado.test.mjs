import test from "node:test";
import assert from "node:assert/strict";
import { resumenConectado } from "../../resources/js/components/module/mapared/helper/cajaFormulario.js";

const base = { puertos: { ocupados: 9, total: 16 }, empalmes: { total: 1 }, clientes: { total: 10, activos: 2 } };

test("sin clientes sin puerto no agrega el renglón", () => {
  const f = resumenConectado({ ...base, clientes: { ...base.clientes, sin_puerto: 0 } });
  assert.equal(f.length, 3);
  assert.equal(f[0].valor, "9 de 16");
});

test("con clientes sin puerto agrega «Sin puerto de splitter»", () => {
  const f = resumenConectado({ ...base, clientes: { ...base.clientes, sin_puerto: 1 } });
  assert.equal(f[3].etiqueta, "Sin puerto de splitter");
  assert.equal(f[3].valor, "1");
});

test("el renglón lleva la lista de clientes señalados", () => {
  const f = resumenConectado({ ...base, clientes: { ...base.clientes, sin_puerto: 2, sin_puerto_clientes: ["101", "102"] } });
  assert.equal(f[3].detalle, "101, 102");
  assert.equal(f[3].alerta, true);
});

test("sin lista de códigos el renglón señala el conteo con detalle vacío y ayuda", () => {
  const f = resumenConectado({ ...base, clientes: { ...base.clientes, sin_puerto: 3 } });
  assert.equal(f[3].detalle, "");
  assert.ok(f[3].ayuda);
});

test("sin_puerto ausente no agrega renglón y respuesta incompleta devuelve null", () => {
  assert.equal(resumenConectado(base).length, 3);
  assert.equal(resumenConectado({ puertos: base.puertos }), null);
});
