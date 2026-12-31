@extends('core-layout::master')
@section('title') @lang('translation.Dashboard') @endsection

@section('content')
    <custom-crud
        action="update/{{$id}}"
        id="{{ $id }}"
            :duplicar="{{ request()->boolean('duplicar') ? 'true' : 'false' }}"
    ></custom-crud>
    @include('meganet.module.partials-planes-historial-precio')
@endsection
