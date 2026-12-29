{{-- Molecule: rastro-navegacion. Los últimos pasos por los que se llegó a la ficha; cada uno vuelve hasta él. --}}
@php
    $pasos = array_slice(session('navegacion_pila', []), -4);
@endphp

@if ($pasos !== [])
    <nav class="ag-rastro" aria-label="{{ __('ui.navegacion.rastro') }}">
        <ol class="ag-rastro__lista">
            @foreach ($pasos as $paso)
                <li><a class="ag-rastro__paso" href="{{ \Illuminate\Support\Uri::of($paso['url'])->withQuery(['_volver' => $paso['p'] ?? $loop->iteration])->value() }}">{{ $paso['etiqueta'] }}</a></li>
            @endforeach
            <li aria-current="page">{{ __('ui.navegacion.aqui') }}</li>
        </ol>
    </nav>
@endif
