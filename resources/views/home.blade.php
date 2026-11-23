@extends('layouts.app')
@section('title', 'Accueil')
@section('content')
@php
    // Pictogrammes en trait fin (pas de police d'icônes à charger).
    $icons = [
        'chart' => 'M9 17v-6m4 6V7m4 10v-4M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z',
        'users' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
        'wallet' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
        'clipboard' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01',
        'box' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
        'database' => 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4',
        'user' => 'M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z',
        'alert' => 'M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z',
        'split' => 'M12 6v12m-7-6h14M5 12a2 2 0 100-4 2 2 0 000 4zm14 0a2 2 0 100-4 2 2 0 000 4z',
        'building' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
        'rooms' => 'M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm10 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zm10 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z',
        'map' => 'M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7',
    ];
    $svg = fn (string $name) => '<svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="'.($icons[$name] ?? $icons['rooms']).'"/></svg>';
    $hour = (int) now()->format('G');
    $greeting = $hour < 18 ? 'Bonjour' : 'Bonsoir';
    $firstName = trim(explode(' ', (string) auth()->user()->name)[0]);
    $today = \Illuminate\Support\Carbon::now()->locale('fr')->translatedFormat('l j F Y');
    $first = $cards[0] ?? null;
@endphp
<div class="ui-page">
    <section class="soft-hero">
        <span class="soft-chip"><i></i>{{ $roleLabel }} · {{ ucfirst($today) }}</span>
        <h1>{{ $greeting }}, {{ $firstName }}</h1>
        <p>Voici vos espaces de travail. Seuls ceux auxquels votre profil donne accès sont affichés.</p>
        @if($first)
            <div style="margin-top:22px; display:flex; gap:10px; flex-wrap:wrap">
                <a class="ui-btn accent" href="{{ route($first['route']) }}">{{ $first['title'] }} →</a>
            </div>
        @endif
    </section>

    @if(count($indicators))
        <div class="soft-section-title">Vue d'ensemble</div>
        <div class="ui-grid c4 keep2">
            @foreach($indicators as $i)
                <div class="soft-stat">
                    <span class="ico tone-{{ $i['tone'] ?? 'teal' }}">{!! $svg($i['icon'] ?? 'rooms') !!}</span>
                    <div>
                        <div class="v">{{ number_format($i['value'], 0, ',', ' ') }}</div>
                        <div class="l">{{ $i['label'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="soft-section-title">Vos espaces</div>
    <div class="ui-grid c3">
        @foreach($cards as $c)
            <a class="soft-feature" href="{{ route($c['route']) }}">
                <span class="ico tone-{{ $c['tone'] ?? 'teal' }}">{!! $svg($c['icon'] ?? 'rooms') !!}</span>
                <h2>{{ $c['title'] }}</h2>
                <p>{{ $c['text'] }}</p>
                <span class="go">Ouvrir <i>→</i></span>
            </a>
        @endforeach
    </div>
</div>
@endsection
