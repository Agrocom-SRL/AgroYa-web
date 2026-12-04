{{--
    Canales de contacto publicados (Sistema › Datos de la empresa). Lo vacío no
    se muestra; si no hay ningún dato, no se pinta nada.

    Datos: $empresa.
--}}
@php
    $direccion = collect([$empresa['direccion'], $empresa['ciudad']])->filter()->unique()->implode(', ');
    if ($empresa['direccion'] && $empresa['ciudad'] && str_contains($empresa['direccion'], $empresa['ciudad'])) {
        $direccion = $empresa['direccion'];
    }
    $canales = array_filter([
        'correo' => $empresa['correo'] ? ['texto' => $empresa['correo'], 'enlace' => 'mailto:'.$empresa['correo']] : null,
        'telefono' => $empresa['telefono'] ? ['texto' => $empresa['telefono'], 'enlace' => 'tel:'.preg_replace('/[^0-9+]/', '', $empresa['telefono'])] : null,
        'whatsapp' => $empresa['whatsapp'] ? ['texto' => $empresa['whatsapp'], 'enlace' => 'https://wa.me/'.preg_replace('/[^0-9]/', '', $empresa['whatsapp'])] : null,
        'oficina' => $direccion !== '' ? ['texto' => $direccion, 'enlace' => null] : null,
    ]);
@endphp
@if ($canales !== [])
    <dl class="s-datos" data-ag-contacto>
        @foreach ($canales as $clave => $canal)
            <div>
                <dt>{{ __("sitio.inicio.contacto.{$clave}") }}</dt>
                <dd>
                    @if ($canal['enlace'])
                        <a href="{{ $canal['enlace'] }}">{{ $canal['texto'] }}</a>
                    @else
                        {{ $canal['texto'] }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
