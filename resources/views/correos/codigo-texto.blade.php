{{-- Versión de texto plano del correo con el código (datos en CorreoDelCodigo::datos). Sin escape HTML: es text/plain. --}}
{!! $primeraLinea !!}

{!! $saludo !!}
{!! $motivo !!}

    {!! $codigo !!}

{!! $copiar !!}
{!! $vigencia !!}
{!! $seguridad !!}
@if ($aviso)

{!! $aviso !!}
@endif

--
{!! $pie !!}
@foreach ($enlaces as $enlace)
{!! $enlace['texto'] !!}: {!! $enlace['url'] !!}
@endforeach
{!! $derechos !!} {!! $sitio !!}
