// 7-dic-2026: buscador de la ventana de permisos de un rol.
// Correr: node --test tests/js/buscarPermisos.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { crearBuscador, resaltar, sinonimosUsados, sinonimosParaMostrar, normalizar } from '../../resources/js/components/module/adminstration/rol/helper/buscarPermisos.js';

const entradas = [
    { field: 'talento.colaboradores.manage', label: 'Crear y editar colaboradores', modulo: 'Talento', grupo: 'Personal' },
    { field: 'scheduling_edit_task', label: 'Editar tareas', modulo: 'Actividades Programadas' },
    { field: 'maps_edit_box', label: 'Modificar caja de empalme', modulo: 'Mapas' },
    { field: 'client_view_client', label: 'Ver clientes', modulo: 'Clientes' },
    { field: 'client_add_client', label: 'Agregar cliente', modulo: 'Clientes' },
    { field: 'additional_fields_view', label: 'Ver campos adicionales', modulo: 'Configuración' },
    { field: 'network_verify_ip', label: 'Verificar IP', modulo: 'Gestión de red' },
    { field: 'talento.app.galeria', label: 'Fotos de la galería', description: 'Ya no se usa', modulo: 'App de campo' },
];
const buscar = crearBuscador(entradas);
const nombres = (q) => buscar(q).map((r) => r.entrada.field);

test('«modificar» trae también los que dicen «Editar», primero los que dicen «Modificar»', () => {
    const r = nombres('modificar');
    assert.equal(r[0], 'maps_edit_box');
    assert.ok(r.includes('talento.colaboradores.manage'));
    assert.ok(r.includes('scheduling_edit_task'));
    assert.ok(!r.includes('client_view_client'));
});

test('varias palabras: todas deben estar («modificar colaborador», «modificar tarea»)', () => {
    assert.deepEqual(nombres('modificar colaborador'), ['talento.colaboradores.manage']);
    assert.deepEqual(nombres('modificar tarea'), ['scheduling_edit_task']);
});

test('busca mientras se escribe, sin acentos ni mayúsculas, y por el módulo o el nombre técnico', () => {
    assert.ok(nombres('modif').includes('maps_edit_box'));
    assert.deepEqual(nombres('GALERIA'), ['talento.app.galeria']);
    assert.deepEqual(nombres('galería'), ['talento.app.galeria']);
    assert.ok(nombres('talento').includes('talento.colaboradores.manage'));
    assert.deepEqual(nombres('verify'), ['network_verify_ip']);
    assert.deepEqual(nombres('m'), [], 'con una sola letra no busca');
});

test('los sinónimos cortos solo cuentan como palabra completa', () => {
    // «crear» incluye «add», pero no debe traer «additional_fields».
    assert.deepEqual(nombres('crear cliente'), ['client_add_client']);
    // «consultar» incluye «ver», pero no debe traer «Verificar».
    assert.ok(!nombres('consultar').includes('network_verify_ip'));
    assert.ok(nombres('consultar').includes('client_view_client'));
    assert.ok(sinonimosUsados('modificar').includes('editar'));
});

test('resalta en la etiqueta las palabras que coinciden', () => {
    assert.deepEqual(resaltar('Editar tareas', 'modificar tarea'), [
        { texto: 'Editar', marca: true },
        { texto: ' ', marca: false },
        { texto: 'tareas', marca: true },
    ]);
    assert.deepEqual(resaltar('Fotos de la galería', 'galeria').filter((t) => t.marca).map((t) => t.texto), ['galería']);
    assert.equal(normalizar('Órdenes Ñ'), 'ordenes n');
});

test('los sinónimos que se muestran van en español, con acentos y sin formas repetidas', () => {
    const vistos = sinonimosParaMostrar('modificar');
    assert.ok(vistos.includes('editar'));
    assert.ok(vistos.includes('edición'));
    assert.ok(!vistos.includes('edita'), 'edita ya está en editar');
    assert.ok(!vistos.includes('edit') && !vistos.includes('update'), 'sin inglés');
    assert.ok(sinonimosParaMostrar('agregar').includes('añadir'));
});
