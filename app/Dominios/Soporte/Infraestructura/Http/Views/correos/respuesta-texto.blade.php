{!! __('soporte.web.correo.saludo', ['nombre' => $nombre], 'es') !!}

{!! __('soporte.web.correo.intro', ['id' => $ticketId], 'es') !!}

{!! $texto !!}

{!! __('soporte.web.correo.cierre', ['id' => $ticketId], 'es') !!} {!! route('sitio.soporte') !!}
