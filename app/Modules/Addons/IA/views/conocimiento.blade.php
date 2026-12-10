@extends('core-layout::master')
@section('title')
    Base de conocimiento
@endsection

@section('content')
    <ia-base-conocimiento :puede='@json($puede)'></ia-base-conocimiento>
@endsection
