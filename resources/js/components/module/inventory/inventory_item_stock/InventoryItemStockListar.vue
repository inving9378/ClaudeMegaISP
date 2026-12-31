<template>
    <CatalogoArticulos
        v-if="catalogo && vista === 'tarjetas'"
        @ver-lista="vista = 'lista'"
        @movimiento="showChangeStoreModal"
        :ficha-completa="ficha"
    />
    <div v-if="catalogo && vista === 'lista'" class="mb-2">
        <button type="button" class="btn btn-sm btn-outline-primary" @click="vista = 'tarjetas'">Ver como tarjetas</button>
    </div>
    <!-- #2560: con las tarjetas encendidas, la lista y sus filtros se montan la primera vez que se pide «Ver como lista». -->
    <div v-if="listaMontada" v-show="!catalogo || vista === 'lista'">
    <div class="d-flex flex-wrap justify-between gap-2 mb-2">
        <div class="row col-9">
            <div class="col-6">
                <SelectComponentWithCheckbox
                    :property="{
                        field: 'inventory_item_type_id',
                        label: 'Tipo de Artículo',
                        class_col: '',
                        search: {
                            model: 'App\\Models\\InventoryItemType',
                            id: `id`,
                            text: 'name',
                        },
                        module_id: module_id,
                    }"
                    @change="clearError('inventory_item_type_id')"
                    :errors="dataForm.data.errors"
                    @update-field="setFilter"
                />
            </div>
            <div class="col-6">
                <SelectComponentWithCheckbox
                    :property="{
                        field: 'inventory_store_id',
                        label: 'Almacen',
                        class_col: '',
                        search: {
                            model: 'App\\Models\\InventoryStore',
                            id: `id`,
                            text: 'name',
                        },
                        module_id: module_id,
                    }"
                    @change="clearError('inventory_store_id')"
                    :errors="dataForm.data.errors"
                    @update-field="setFilter"
                />
            </div>
            <div class="col-6">
                <SelectComponentWithCheckbox
                    :property="{
                        field: 'user_id',
                        label: 'Asignado a',
                        class_col: '',
                        search: {
                            model: 'App\\Models\\User',
                            id: `id`,
                            text: 'name',
                            scope: 'userHasItem',
                        },
                        module_id: module_id,
                    }"
                    @change="clearError('user_id')"
                    :errors="dataForm.data.errors"
                    @update-field="setFilter"
                />
            </div>
        </div>

        <div>
            <button
                type="button"
                class="btn btn-outline-primary waves-effect waves-light me-3"
                data-bs-toggle="modal"
                data-bs-target="#modalchange_item_store"
                id="change_item_store"
            >
                Realiza un Movimiento
            </button>
            <!-- #2518: con la ficha encendida, «Agregar» abre la pantalla completa; el modal queda como respaldo. -->
            <!-- #3372: el alta es del responsable de un almacén. -->
            <a
                v-if="puedeCrear && ficha"
                class="btn btn-outline-primary waves-effect waves-light"
                href="/inventory/articulo/nuevo"
            >
                Agregar
            </a>
            <button
                v-else-if="puedeCrear"
                type="button"
                class="btn btn-outline-primary waves-effect waves-light"
                data-bs-toggle="modal"
                data-bs-target="#crudinventoryitem"
            >
                Agregar
            </button>
        </div>
    </div>
    <Datatable
        module="inventory/inventory_item_stock"
        model="InventoryItemStock"
        list="Listado de Articulos"
        :urlState="true"
        @table="table"
        :editButton="{ modal: 'crudinventoryitem' }"
        :filters="filters"
    ></Datatable>
    </div>

    <div
        class="modal fade"
        id="crudinventoryitem"
        data-backdrop="static"
        data-keyboard="false"
    >
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="m-auto">{{ title }}</h6>
                </div>
                <InventoryItemCrud
                    v-if="modalesMontados['crudinventoryitem']"
                    :action="action"
                    :key="reloadCrud"
                    @close-modal="closeModal"
                ></InventoryItemCrud>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="modalchange_item_store"
        data-backdrop="static"
        data-keyboard="false"
    >
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="m-auto">Mover Artículo</h6>
                </div>
                <InventoryMovementAll
                    v-if="modalesMontados['modalchange_item_store']"
                    @close-modal="closeModal"
                    :key="reloadCrud"
                >
                </InventoryMovementAll>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="modalchange_item_stock"
        data-backdrop="static"
        data-keyboard="false"
    >
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="m-auto">Aumentar o Disminuir Stock</h6>
                </div>
                <InventoryIncrementDecrementStock
                    v-if="modalesMontados['modalchange_item_stock']"
                    @close-modal="closeModal"
                    :key="reloadCrud"
                >
                </InventoryIncrementDecrementStock>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="modal_media_item"
        data-backdrop="static"
        data-keyboard="false"
    >
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="m-auto">Galeria de Imagenes</h6>
                </div>
                <MediaItem
                    v-if="modalesMontados['modal_media_item']"
                    :url_base="url_base"
                    @close-modal="closeModal"
                    :key="reloadCrud"
                ></MediaItem>
            </div>
        </div>
    </div>
</template>

<script>
import CatalogoArticulos from "./CatalogoArticulos.vue";
import Datatable from "../../../base/shared/Datatable.vue";
import InventoryItemCrud from "./InventoryItemCrud.vue";
import { onMounted, reactive, ref, onUnmounted, getCurrentInstance, watch } from "vue";
import DatatableHelper from "../../../../helpers/datatableHelper";
import Form from "../../../../helpers/Form";
import SelectComponentWithCheckbox from "../../../../shared/SelectComponentWithCheckbox.vue";
import {filters} from "../../../../helpers/filters";
import SelectComponent from "../../../../shared/SelectComponent.vue";
import InputNumber from "../../../../shared/InputNumber.vue";
import InventoryMovementAll from "../component/InventoryMovementAll.vue";
import InventoryIncrementDecrementStock from "../component/InventoryIncrementDecrementStock.vue";
import {idItem} from "../comun_variables";
import MediaItem from "../inventory_item_media/MediaItem.vue";
import Swal from "sweetalert2";
import { cargarLibreria } from "../../../../helpers/librerias";

export default {
    name: "InventoryItemListar",
    components: {
        CatalogoArticulos,
        Datatable,
        InventoryItemCrud,
        SelectComponentWithCheckbox,
        SelectComponent,
        InputNumber,
        InventoryMovementAll,
        InventoryIncrementDecrementStock,
        MediaItem,
    },
    props: {
        module_id: Number,
        url_base: String,
        catalogo: { type: Boolean, default: false },
        ficha: { type: Boolean, default: false }, // #2518
        puedeCrear: { type: Boolean, default: true }, // #3372
    },
    setup(props) {
        const ns = `.leak983-inventoryItemStockListar-${getCurrentInstance().uid}`;
        onUnmounted(() => {
            $(document).off(ns);
        });
        const vista = ref("tarjetas");
        // #2560: montaje diferido. Sin catálogo la lista se monta desde el inicio (igual que antes);
        // con tarjetas, al pulsar «Ver como lista». Cada modal monta su contenido al abrirse
        // (evento show.bs.modal, cubre data-bs-toggle y getOrCreateInstance().show()) y ya no se desmonta.
        const listaMontada = ref(!props.catalogo || vista.value === "lista");
        watch(vista, (v) => { if (v === "lista") listaMontada.value = true; });
        const modalesMontados = reactive({
            crudinventoryitem: false,
            modalchange_item_store: false,
            modalchange_item_stock: false,
            modal_media_item: false,
        });
        const title = ref("Crear Articulo");
        const datatable = reactive({
            table: new DatatableHelper({}),
        });
        const action = ref("/inventory/inventory_item/add");
        const reloadCrud = ref(true);
        const dataForm = reactive({
            data: new Form({}),
        });

        // #2560: el contenido del modal se monta justo antes de mostrarse (evento nativo de Bootstrap 5).
        const montarModal = (e) => { modalesMontados[e.currentTarget.id] = true; };
        onMounted(() => {
            Object.keys(modalesMontados).forEach((id) => {
                document.getElementById(id)?.addEventListener("show.bs.modal", montarModal);
            });
        });
        onUnmounted(() => {
            Object.keys(modalesMontados).forEach((id) => {
                document.getElementById(id)?.removeEventListener("show.bs.modal", montarModal);
            });
        });

        onMounted(() => {
            $(document).on("click" + ns, ".uil-pen-modal", function () {
                let id = $(this).parent().attr("id-item");
                let modal = $(this).parent().attr("toggle-modal");
                showEditModal(id, modal);
            });
            $(document).on("click" + ns, ".change_item_store", function () {
                let id = $(this).parent().attr("id-item");
                showChangeStoreModal(id);
            });
            $(document).on("click" + ns, ".change_item_stock", function () {
                let id = $(this).parent().attr("id-item");
                showChangeItemStock(id);
            });

            $(document).on("click" + ns, ".inventory_item_image", function () {
                let id = $(this).parent().attr("id-item");
                showMediaItem(id);
            });
            $(document).on("click" + ns, ".change_zone", function () {
                const $a = $(this).closest("a");
                showEditZone({
                    inventory_store_id: $a.data("inventory-store-id"),
                    store_zone_id: $a.data("store-zone-id"),
                    item_id: $a.data("item-id"),
                });
            });
        });

        const closeModal = () => {
            window.bootstrap.Modal.getInstance(document.getElementById('crudinventoryitem'))?.hide();
            window.bootstrap.Modal.getInstance(document.getElementById('modalchange_item_store'))?.hide();
            window.bootstrap.Modal.getInstance(document.getElementById('modalchange_item_stock'))?.hide();
            window.bootstrap.Modal.getInstance(document.getElementById('modal_media_item'))?.hide();
            reloadCrud.value = !reloadCrud.value;
            title.value = "Crear Articulo";
            action.value = "/inventory/inventory_item/add";
            datatable.table.reload();
        };

        const showEditModal = (id) => {
            if (props.ficha) {
                window.location.href = `/inventory/articulo/${id}`; // #2518
                return;
            }
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('crudinventoryitem')).show();
            window.bootstrap.Modal.getInstance(document.getElementById('modalassign_item_to_user'))?.hide();
            window.bootstrap.Modal.getInstance(document.getElementById('modalchange_item_store'))?.hide();
            window.bootstrap.Modal.getInstance(document.getElementById('modalchange_item_stock'))?.hide();
            window.bootstrap.Modal.getInstance(document.getElementById('modal_media_item'))?.hide();
            title.value = "Editar Articulo";
            action.value = `/inventory/inventory_item/update/${id}`;
        };

        const showChangeStoreModal = () => {
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modalchange_item_store')).show();
        };
        const showChangeItemStock = (id) => {
            idItem.value = id;

            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modalchange_item_stock')).show();
        };

        const showMediaItem = (id) => {
            idItem.value = id;
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modal_media_item')).show();
        };

        const reload = () => {
            datatable.table.reload();
        };

        const table = (refTable) => {
            datatable.table = new DatatableHelper(refTable);
        };

        const setFilter = (obj) => {
            filters.value = {
                ...filters.value,
                [obj.field]: obj.value._value, // Asigna dinámicamente el valor al campo especificado
            };
        };

        const showEditZone = async ({
                                        inventory_store_id,
                                        store_zone_id,
                                        item_id,
                                    }) => {
            Swal.fire({
                title: "Editar zona",
                icon: "info",
                showCancelButton: true,
                confirmButtonText: "Guardar cambios",
                cancelButtonText: "Cancelar",
                focusConfirm: false,
                customClass: {
                    popup: "swal-zone-popup",
                    confirmButton: "btn btn-primary",
                    cancelButton: "btn btn-outline-secondary ms-2",
                },
                buttonsStyling: false,
                html: `
            <div class="text-start">
                <label class="form-label fw-semibold mb-1">
                    Nueva zona *
                </label>

                <select id="swal-zone" style="width:100%"></select>

                <small class="text-muted d-block mt-1">
                    Desplázate para cargar más zonas
                </small>
            </div>
        `,
                didOpen: async () => {
                    const confirmBtn = Swal.getConfirmButton();
                    confirmBtn.disabled = true;

                    await cargarLibreria("select2");
                    const $select = $('#swal-zone');

                    $select.select2({
                        dropdownParent: $('.swal2-popup'),
                        width: '100%',
                        placeholder: 'Selecciona una zona',
                        allowClear: true,
                        minimumResultsForSearch: Infinity,

                        ajax: {
                            url: '/inventory/store_zone/search',
                            delay: 200,
                            data: params => ({
                                inventory_store_id,
                                page: params.page || 1,
                                per_page: 50,
                            }),
                            processResults: (response, params) => {
                                params.page = params.page || 1;

                                return {
                                    results: response.data.map(z => ({
                                        id: z.id,
                                        text: z.name,
                                    })),
                                    pagination: {
                                        more: response.pagination.has_more,
                                    },
                                };
                            },
                            cache: true,
                        },
                    });

                    // Precargar zona actual
                    if (store_zone_id) {
                        try {
                            const zone = await axios
                                .get(`/inventory/store_zone/get-by-id/${store_zone_id}`)
                                .then(r => r.data);

                            const option = new Option(
                                zone.name,
                                zone.id,
                                true,
                                true
                            );

                            $select.append(option).trigger('change');
                            confirmBtn.disabled = false;
                        } catch (e) {
                            console.warn('No se pudo precargar la zona actual');
                        }
                    }

                    $select.on('change', () => {
                        confirmBtn.disabled = !$select.val();
                    });
                },
                preConfirm: () => {
                    const zone = $('#swal-zone').val();

                    if (!zone) {
                        Swal.showValidationMessage("Debes seleccionar una zona");
                        return false;
                    }

                    return {
                        inventory_store_id,
                        zone_old: store_zone_id,
                        store_zone_id: zone,
                        item_id,
                    };
                },
            }).then(async result => {
                if (!result.isConfirmed) return;
                await axios.post(`/inventory/store_zone/update-zone`, result.value);
                Swal.fire({
                    icon: "success",
                    title: "Zona actualizada",
                    timer: 1200,
                    showConfirmButton: false,
                });
                reload();
            }).catch(error => {
                Swal.fire({
                    icon: "error",
                    title: "Error",
                    text: error.message,
                });
            })
        };


        return {
            vista,
            listaMontada,
            modalesMontados,
            showChangeStoreModal,
            title,
            action,
            closeModal,
            table,
            reload,
            reloadCrud,
            dataForm,
            setFilter,
            idItem,
            filters,
        };
    },
};
</script>

<style scoped></style>
