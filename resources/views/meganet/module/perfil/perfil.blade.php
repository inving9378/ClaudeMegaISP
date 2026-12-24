@extends('core-layout::master')

@section('content')
    <Breadcrumb
        :list=[{title:"Perfil",active:"active"}]
    ></Breadcrumb>

    <perfil
    id="{{ $id }}"
    :es-propio="{{ (string) auth()->id() === (string) $id ? 'true' : 'false' }}"
    ></perfil>
@endsection
