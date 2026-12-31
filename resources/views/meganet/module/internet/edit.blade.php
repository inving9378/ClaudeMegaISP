@extends('core-layout::master')
@section('title') @lang('translation.Dashboard') @endsection

@section('content')
    <div id="plan">
        <internet-crud
            action="update/{{$id}}"
            id="{{ $id }}"
            :duplicar="{{ request()->boolean('duplicar') ? 'true' : 'false' }}"
        ></internet-crud>
    </div>
    @include('meganet.module.partials-planes-historial-precio')
@endsection
