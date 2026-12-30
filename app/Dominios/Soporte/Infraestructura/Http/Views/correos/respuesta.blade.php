<!DOCTYPE html>
<html lang="es">
<body>
    <p>{{ __('soporte.web.correo.saludo', ['nombre' => $nombre], 'es') }}</p>
    <p>{{ __('soporte.web.correo.intro', ['id' => $ticketId], 'es') }}</p>
    <p style="white-space: pre-line">{{ $texto }}</p>
    <p>{{ __('soporte.web.correo.cierre', ['id' => $ticketId], 'es') }} <a href="{{ route('sitio.soporte') }}">{{ route('sitio.soporte') }}</a></p>
</body>
</html>
