@php
    $robots = 'noindex, follow';
    $showCanonical = false;
@endphp
@extends('layouts.app')
@section('title', '410 — Stranica je uklonjena')
@section('content')
<div class="mx-auto max-w-lg px-4 py-24 text-center">
    <h1 class="mb-4 text-2xl font-black text-white">Ova nogometna stranica trajno je uklonjena.</h1>
    <a href="{{ route('hub.football') }}" class="font-semibold text-[#CCFF00] hover:underline">Nogometni rezultati i raspored</a>
</div>
@endsection
