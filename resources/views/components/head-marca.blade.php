{{--
    Marca en el <head>: íconos, manifest, color del navegador y vista previa al
    compartir (Open Graph / Twitter). Las URLs de Open Graph son absolutas y salen
    de `config('app.url')` (producción: https://drones.agrocom.com.bo).

    Props:
    - titulo (string|null): título de la vista previa; por defecto el nombre de la app.
--}}
@props([
    'titulo' => null,
])

@php
    $base = rtrim((string) config('app.url'), '/');
    $tituloOg = $titulo ?: __('ui.logo.alt');
@endphp

<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
<link rel="manifest" href="{{ asset('site.webmanifest') }}">
<meta name="msapplication-TileImage" content="{{ asset('mstile-150x150.png') }}">
<meta name="msapplication-TileColor" content="{{ config('marca.color_tema') }}">
<meta name="theme-color" content="{{ config('marca.color_tema') }}">
<meta name="description" content="{{ __('ui.marca.descripcion') }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ __('ui.logo.alt') }}">
<meta property="og:title" content="{{ $tituloOg }}">
<meta property="og:description" content="{{ __('ui.marca.descripcion') }}">
<meta property="og:url" content="{{ $base.request()->getPathInfo() }}">
<meta property="og:image" content="{{ $base }}/og-image-1200x630.png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $tituloOg }}">
<meta name="twitter:description" content="{{ __('ui.marca.descripcion') }}">
<meta name="twitter:image" content="{{ $base }}/og-image-1200x630.png">
