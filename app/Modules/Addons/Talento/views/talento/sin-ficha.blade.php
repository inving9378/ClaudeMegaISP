@extends('core-layout::master')

@section('title', 'Talento — Mi espacio')

@section('content')
<div class="row">
    <div class="col-12">
        <div class="page-title-box d-flex align-items-center justify-content-between">
            <h4 class="mb-0">Mi espacio</h4>
        </div>
    </div>
</div>
<div class="card">
    <div class="card-body text-center py-5">
        <i class="fa fa-user-clock fa-3x mb-3" style="color:#7dd3fc"></i>
        <h5>Todavía no tienes una ficha de colaborador</h5>
        <p class="text-muted mb-0">Tu cuenta no está dada de alta como colaborador en Talento, por eso aquí no hay pestañas que mostrar. Pide a un administrador que te dé de alta; no necesitas hacer nada más.</p>
    </div>
</div>
@endsection
