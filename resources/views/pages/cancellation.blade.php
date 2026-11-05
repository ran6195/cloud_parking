@extends('layouts.app')

@section('content')
    <div class="bg-fondo text-carta">
        <div class="contenitore py-14 sm:py-20">
            <h1 class="font-display text-4xl leading-[1.05] font-extrabold tracking-[-1px] sm:text-5xl">Annulla la prenotazione</h1>
        </div>
    </div>
    <div class="contenitore py-12">
        <div class="max-w-xl">
            <livewire:cancellation-form :token="request()->route('token')" />
        </div>
    </div>
@endsection
