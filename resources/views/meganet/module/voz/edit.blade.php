@extends('core-layout::master')
@section('title') @lang('translation.Dashboard') @endsection

@section('content')
    <voz-crud
        action="update/{{$id}}"
        id="{{ $id }}"
            :duplicar="{{ request()->boolean('duplicar') ? 'true' : 'false' }}"
    ></voz-crud>
    @include('meganet.module.partials-planes-historial-precio')
@endsection
