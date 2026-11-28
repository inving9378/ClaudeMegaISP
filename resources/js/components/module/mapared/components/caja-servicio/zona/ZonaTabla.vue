<template>
    <q-markup-table flat bordered dense class="zona-tabla">
        <thead>
            <tr>
                <th class="text-left">Nomenclatura</th>
                <th class="text-left">Cliente</th>
                <th class="text-left">Servicio</th>
                <th class="text-left">ONU</th>
                <th class="text-right">Medida</th>
                <th class="text-right">Esperada</th>
                <th class="text-left">Estado</th>
                <th class="text-left">Alerta</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="c in clientes" :key="c.puerto_id" :class="{ 'caja-cliente-resaltado': resaltado(c) }">
                <td>{{ c.nomenclatura }}</td>
                <td>{{ c.nombre || "—" }}</td>
                <td>{{ c.servicio || "—" }}</td>
                <td>{{ c.onu || "—" }}</td>
                <td class="text-right">{{ c.medida_dbm ?? "—" }}</td>
                <td class="text-right">{{ c.esperada_dbm ?? "—" }}</td>
                <td>
                    <q-badge :color="c.onu_estado === 'online' ? 'positive' : c.onu_estado === 'offline' ? 'negative' : 'grey'" :label="etiqueta(c.onu_estado)" />
                </td>
                <td><q-icon v-if="c.alerta" name="warning" color="warning" size="sm" /></td>
                <td class="text-no-wrap">
                    <q-btn v-if="puedeEncender" dense no-caps flat color="primary" label="Encender" @click="$emit('encender', c)" />
                    <q-btn dense no-caps flat color="primary" label="Ver en charola" @click="$emit('ver-charola', c)" />
                </td>
            </tr>
            <tr v-if="!clientes.length"><td colspan="9" class="text-grey-7">No hay clientes declarados en esta caja.</td></tr>
        </tbody>
    </q-markup-table>
</template>

<script setup>
defineOptions({ name: "ZonaTabla" });
const props = defineProps({
    clientes: { type: Array, default: () => [] },
    clienteResaltado: { type: [Number, String], default: null },
    puedeEncender: { type: Boolean, default: false },
});
defineEmits(["encender", "ver-charola"]);
// Se resalta por `id` de la ficha (client_main_information.id), el mismo del botón «Ver caja».
const resaltado = (c) => props.clienteResaltado != null && String(c.cliente_id) === String(props.clienteResaltado);
const etiqueta = (e) => ({ online: "En línea", offline: "Fuera de línea" }[e] ?? "Sin lectura");
</script>
