{{--
    Correo con un código de un solo uso (datos en CorreoDelCodigo::datos). Compatible con clientes de correo: tablas,
    estilos en línea, ancho máximo 560 px, sin JS ni fuentes externas. Los colores llegan como datos ($claro, $oscuro)
    porque los clientes de correo no resuelven variables CSS. El bloque <style> solo agrega el modo oscuro para los
    clientes que respetan prefers-color-scheme; el resto ve el tema claro.
--}}
@php
    $c = $claro;
    $o = $oscuro;
    $sans = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
    $mono = "'SF Mono', SFMono-Regular, Menlo, Consolas, 'Liberation Mono', 'Courier New', monospace";
@endphp
<!DOCTYPE html>
<html lang="es" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $primeraLinea }}</title>
    <style>
        :root { color-scheme: light dark; supported-color-schemes: light dark; }
        .ag-codigo { -webkit-user-select: all; user-select: all; }
        @media (prefers-color-scheme: dark) {
            .ag-fondo { background-color: {{ $o['fondo'] }} !important; }
            .ag-tarjeta { background-color: {{ $o['superficie'] }} !important; border-color: {{ $o['borde'] }} !important; }
            .ag-texto { color: {{ $o['texto'] }} !important; }
            .ag-texto2 { color: {{ $o['texto2'] }} !important; }
            .ag-marca { color: {{ $o['primario'] }} !important; }
            .ag-caja { background-color: {{ $o['contenedor_primario'] }} !important; border-color: {{ $o['primario'] }} !important; }
            .ag-codigo { color: {{ $o['sobre_contenedor_primario'] }} !important; }
            .ag-alerta { background-color: {{ $o['contenedor_ambar'] }} !important; }
            .ag-alerta-texto { color: {{ $o['sobre_contenedor_ambar'] }} !important; }
            .ag-enlace { color: {{ $o['primario'] }} !important; }
        }
    </style>
</head>
<body class="ag-fondo" style="margin: 0; padding: 0; background-color: {{ $c['fondo'] }}; -webkit-text-size-adjust: 100%;">
    {{-- Primera línea del cuerpo: la vista previa de la bandeja y la que leen Gmail y Mail para ofrecer el código. --}}
    <div style="display: none; max-height: 0; overflow: hidden; mso-hide: all;">{{ $primeraLinea }}</div>
    <table role="presentation" class="ag-fondo" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: {{ $c['fondo'] }};">
        <tr>
            <td align="center" style="padding: 24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 560px;">
                    <tr>
                        <td style="padding: 0 4px 16px; font-family: {!! $sans !!}; font-size: 24px; font-weight: 800; letter-spacing: -0.5px;">
                            <span class="ag-marca" style="color: {{ $c['primario'] }};">{{ $producto }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td class="ag-tarjeta" style="background-color: {{ $c['superficie'] }}; border: 1px solid {{ $c['borde'] }}; border-radius: 12px; padding: 32px 28px; font-family: {!! $sans !!};">
                            <p class="ag-texto" style="margin: 0 0 16px; font-size: 20px; line-height: 28px; font-weight: 700; color: {{ $c['texto'] }};">{{ $primeraLinea }}</p>
                            <p class="ag-texto" style="margin: 0 0 8px; font-size: 16px; line-height: 24px; color: {{ $c['texto'] }};">{{ $saludo }}</p>
                            <p class="ag-texto" style="margin: 0 0 24px; font-size: 16px; line-height: 24px; color: {{ $c['texto'] }};">{{ $motivo }}</p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center" class="ag-caja" style="background-color: {{ $c['contenedor_primario'] }}; border: 2px solid {{ $c['primario'] }}; border-radius: 12px; padding: 20px 12px;">
                                        <p class="ag-texto2" style="margin: 0 0 8px; font-size: 13px; line-height: 18px; text-transform: uppercase; letter-spacing: 1px; color: {{ $c['texto2'] }};">{{ $etiqueta }}</p>
                                        {{-- Sin espacios entre dígitos: el espaciado es visual (letter-spacing) y al copiar sale el código limpio. --}}
                                        <p class="ag-codigo" style="margin: 0; padding-left: 10px; font-family: {!! $mono !!}; font-size: 40px; line-height: 48px; font-weight: 700; letter-spacing: 10px; color: {{ $c['sobre_contenedor_primario'] }}; -webkit-user-select: all; user-select: all;">{{ $codigo }}</p>
                                    </td>
                                </tr>
                            </table>

                            <p class="ag-texto2" style="margin: 12px 0 24px; font-size: 14px; line-height: 20px; text-align: center; color: {{ $c['texto2'] }};">{{ $copiar }}</p>
                            <p class="ag-texto" style="margin: 0 0 16px; font-size: 16px; line-height: 24px; color: {{ $c['texto'] }};">{{ $vigencia }}</p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td class="ag-alerta" style="background-color: {{ $c['contenedor_ambar'] }}; border-radius: 8px; padding: 12px 16px;">
                                        <p class="ag-alerta-texto" style="margin: 0; font-size: 14px; line-height: 20px; color: {{ $c['sobre_contenedor_ambar'] }};">{{ $seguridad }}</p>
                                    </td>
                                </tr>
                            </table>

                            @if ($aviso)
                                <p class="ag-texto2" style="margin: 16px 0 0; font-size: 13px; line-height: 18px; color: {{ $c['texto2'] }};">{{ $aviso }}</p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding: 20px 4px 0; font-family: {!! $sans !!}; font-size: 13px; line-height: 20px;">
                            <p class="ag-texto2" style="margin: 0; color: {{ $c['texto2'] }};">{{ $pie }}</p>
                            <p style="margin: 4px 0 0;"><a href="{{ $sitio }}" class="ag-enlace" style="color: {{ $c['primario'] }}; text-decoration: none; font-weight: 600;">{{ $sitioVisible }}</a></p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
