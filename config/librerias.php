<?php

/*
 * Librerías JS viejas que la tabla `packages` asigna a los módulos y el layout ya NO imprime
 * (IncludeLibraryTrait las salta). Antes cerca de 97 módulos bajaban unos 3.5 MB de JavaScript en
 * cada visita, las usaran o no.
 *
 * - bajo_demanda: quien las usa las pide con cargarLibreria() de resources/js/helpers/librerias.js,
 *   que debe tener las mismas rutas (lo revisa tests/Feature/LibreriasBajoDemandaTest.php).
 * - sin_uso: nada del sistema las usa. DataTables de jQuery y sus botones (pdfmake, sus fuentes y
 *   jszip son para exportar desde esos botones). Choices.js se usa, pero desde npm (Transform.js).
 *   El tablero viejo del CRM trae su propia copia de DataTables en su vista.
 *
 * Los CSS de la tabla `packages` tampoco salen ya (22-dic):
 * - estilos_bajo_demanda: cargarLibreria() los baja junto con su JS (Choices.js, que viene de npm, con
 *   cargarEstilos("choices") desde helpers/Transform.js). Mismas rutas en librerias.js.
 * - estilos_fuera: DataTables de jQuery (nada lo usa) y toastr, cuyo CSS va con su JS en app.js
 *   (resources/js/bootstrap.js).
 * Además de bajar menos, una página de módulo deja de declarar hojas que el Dashboard no tiene, y spa-nav
 * ya no recarga la página completa al entrar a ella desde el menú.
 *
 * Para volver a cargar una librería en cada pantalla basta con quitarla de aquí.
 */
return [
    'bajo_demanda' => [
        'ckeditor'        => ['/assets/libs/@ckeditor/ckeditor5-build-classic/build/ckeditor.js'],
        'multiselect'     => ['/plugins/bootstrap-multiselect/js/bootstrap-multiselect.min.js'],
        'select2'         => ['/plugins/select2/js/select2.min.js'],
        'apexcharts'      => ['/assets/libs/apexcharts/apexcharts.min.js'],
        'daterangepicker' => ['/plugins/date-range-picker/date_range_picker.min.js'],
    ],

    'sin_uso' => [
        '/assets/libs/choices.js/public/assets/scripts/choices.min.js',
        '/assets/libs/datatables.net/js/jquery.dataTables.min.js',
        '/assets/libs/datatables.net-bs4/js/dataTables.bootstrap4.min.js',
        '/assets/libs/datatables.net-buttons/js/dataTables.buttons.min.js',
        '/assets/libs/datatables.net-buttons-bs4/js/buttons.bootstrap4.min.js',
        '/assets/libs/datatables.net-buttons/js/buttons.html5.min.js',
        '/assets/libs/datatables.net-buttons/js/buttons.print.min.js',
        '/assets/libs/datatables.net-buttons/js/buttons.colVis.min.js',
        '/assets/libs/jszip/jszip.min.js',
        '/assets/libs/pdfmake/build/pdfmake.min.js',
        '/assets/libs/pdfmake/build/vfs_fonts.js',
        '/assets/libs/ckeditor/ckeditor.min.js',
    ],

    'estilos_bajo_demanda' => [
        'multiselect'     => ['/plugins/bootstrap-multiselect/css/bootstrap-multiselect.min.css'],
        'select2'         => ['/plugins/select2/css/select2.min.css'],
        'daterangepicker' => ['/plugins/date-range-picker/date_range_picker.css'],
        'choices'         => ['/assets/libs/choices.js/public/assets/styles/choices.min.css'],
    ],

    'estilos_fuera' => [
        '/assets/libs/datatables.net-bs4/css/dataTables.bootstrap4.min.css',
        '/assets/libs/datatables.net-buttons-bs4/css/buttons.bootstrap4.min.css',
        '/assets/libs/datatables.net-responsive-bs4/css/responsive.bootstrap4.min.css',
        '/plugins/toastr/build/toastr.min.css',
    ],
];
