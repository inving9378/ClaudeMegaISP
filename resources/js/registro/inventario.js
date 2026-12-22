/**
 * Inventario: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/inventario.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    InventoryItemTypeListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/inventory_item_type/InventoryItemTypeListar.vue")),
    InventoryMovementListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/inventory_movement/InventoryMovementListar.vue")),
    InventoryStoreListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/inventory_store/InventoryStoreListar.vue")),
    Store: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/inventory_store/Store.vue")),
    InventoryItemStockListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/inventory_item_stock/InventoryItemStockListar.vue")),
    FichaArticulo: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/ficha_articulo/FichaArticulo.vue")),
    StoreZoneListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/store_zone/StoreZoneListar.vue")),
    MediaItem: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/inventory_item_media/MediaItem.vue")),
    InventoryItemCustomModelListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/inventory_item_custom_model/InventoryItemCustomModelListar.vue")),
    InventoryItemCustomListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/inventory_item_custom/InventoryItemCustomListar.vue")),
    SupplierListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/supplier/SupplierListar.vue")),
    SupplierCrear: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/supplier/SupplierCrear.vue")),
    SupplierShow: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/supplier/SupplierShow.vue")),
    SupplierInvoiceListar: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/supplier_invoice/SupplierInvoiceListar.vue")),
    SupplierInvoiceCreate: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/supplier_invoice/SupplierInvoiceCreate.vue")),
    SupplierInvoiceShow: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/supplier_invoice/SupplierInvoiceShow.vue")),
    InventoryValuation: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/valuation/InventoryValuation.vue")),
    SupplierVendorCrear: diferido(() => import(/* webpackChunkName: "inventario" */ "../components/module/inventory/supplier_vendor/SupplierVendorCrear.vue")),
};
