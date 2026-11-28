@extends('core-layout::master')
@section('title')
    @lang('translation.Dashboard')
@endsection

@section('content')
    <releases-index releases="{{ json_encode($releases) }}" next_page_url="{{ $next_page_url }}" user_id="{{ auth()->id() }}" control_desarrollo="{{ \App\Modules\Addons\Roadmap\Services\Control\PantallaControl::habilitada() && auth()->user()->can('roadmap.control.view') ? '1' : '' }}"></releases-index>
@endsection
