<?php

namespace App\Dominios\Solicitudes\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/** Una operación sobre una solicitud o un terreno que las reglas del cliente no permiten. */
final class SolicitudInvalida extends RuntimeException
{
    /** `esAjeno`: el registro existe pero no es del cliente que pregunta; la API responde 404 (invariante 5). */
    private function __construct(string $mensaje, public readonly bool $esAjeno = false, public readonly ?string $campo = null)
    {
        parent::__construct($mensaje);
    }

    public static function sinCliente(): self
    {
        return new self(Texto::de('solicitudes.errores.sin_cliente'));
    }

    public static function clienteSuspendido(): self
    {
        return new self(Texto::de('solicitudes.errores.cliente_suspendido'));
    }

    /** La cuenta ya está verificada: no hay nada que subir (ADR 0046, punto 13). */
    public static function verificacionYaResuelta(): self
    {
        return new self(Texto::de('solicitudes.errores.verificacion_ya_resuelta'));
    }

    /** La selfie se toma con la cámara en el momento: una captura vieja, del futuro o sin fecha no se acepta (ADR 0046, punto 14). */
    public static function selfieNoReciente(int $minutos): self
    {
        return new self(Texto::de('solicitudes.errores.selfie_no_reciente', ['minutos' => $minutos]), false, 'capturada_en');
    }

    public static function clienteYaEnEseEstado(): self
    {
        return new self(Texto::de('solicitudes.errores.cliente_ya_en_ese_estado'));
    }

    public static function publicacionLimitada(): self
    {
        return new self(Texto::de('solicitudes.errores.publicacion_limitada'));
    }

    public static function terrenoAjeno(): self
    {
        return new self(Texto::de('solicitudes.errores.terreno_ajeno'), true);
    }

    /** El rango de inicio propuesto no es válido (ADR 0058): `inicio_hasta` antes de `inicio_desde`, o ya pasado. */
    public static function rangoDeInicioInvalido(): self
    {
        return new self(Texto::de('solicitudes.errores.rango_de_inicio_invalido'), false, 'inicio_hasta');
    }

    public static function causaInvalida(): self
    {
        return new self(Texto::de('solicitudes.errores.causa_invalida'), false, 'causa');
    }

    public static function solicitudAjena(): self
    {
        return new self(Texto::de('solicitudes.errores.solicitud_ajena'), true);
    }

    /** El terreno de la solicitud cancelada ya no existe: no hay qué republicar (ADR 0064). */
    public static function terrenoNoDisponible(): self
    {
        return new self(Texto::de('solicitudes.errores.terreno_no_disponible'), false, 'terreno_id');
    }

    public static function uuidEnUso(): self
    {
        return new self(Texto::de('solicitudes.errores.uuid_en_uso'), false, 'uuid_cliente');
    }

    /** Un `uuid_cliente` de terreno que ya usó OTRO cliente: no se revela ese terreno. */
    public static function uuidDeTerrenoEnUso(): self
    {
        return new self(Texto::de('solicitudes.errores.uuid_de_terreno_en_uso'), false, 'uuid_cliente');
    }

    public static function hectareasExcedenTerreno(string $solicitadas, string $disponibles): self
    {
        return new self(Texto::de('solicitudes.errores.hectareas_exceden_terreno', [
            'solicitadas' => $solicitadas,
            'disponibles' => $disponibles,
        ]), false, 'hectareas_solicitadas');
    }

    /** `$campo` es `ventana_desde` cuando la vencida es el inicio de la fecha deseada (la regla real: nunca hacia atrás). */
    public static function ventanaVencida(string $campo = 'ventana_hasta'): self
    {
        return new self(Texto::de('solicitudes.errores.ventana_vencida'), false, $campo);
    }

    public static function ventanaFueraDeRango(int $maximoDias, string $campo = 'ventana_hasta'): self
    {
        return new self(Texto::de('solicitudes.errores.ventana_fuera_de_rango', ['dias' => $maximoDias]), false, $campo);
    }

    /** `urgente` sin `fecha_limite` (`negociacion-contrato.md` §3.10). */
    public static function fechaLimiteRequerida(): self
    {
        return new self(Texto::de('solicitudes.errores.fecha_limite_requerida'), false, 'fecha_limite');
    }

    public static function fechaLimitePasada(): self
    {
        return new self(Texto::de('solicitudes.errores.fecha_limite_pasada'), false, 'fecha_limite');
    }

    public static function fechaLimiteFueraDeRango(int $maximoDias): self
    {
        return new self(Texto::de('solicitudes.errores.fecha_limite_fuera_de_rango', ['dias' => $maximoDias]), false, 'fecha_limite');
    }

    public static function ventanaPosteriorAFechaLimite(): self
    {
        return new self(Texto::de('solicitudes.errores.ventana_posterior_a_fecha_limite'), false, 'ventana_hasta');
    }

    /** El terreno de la solicitud no tiene departamento: no se puede publicar sin ubicación (ADR 0045). */
    public static function terrenoSinDepartamento(): self
    {
        return new self(Texto::de('solicitudes.errores.terreno_sin_departamento'), false, 'departamento_codigo');
    }

    public static function terrenoSinProvincia(): self
    {
        return new self(Texto::de('solicitudes.errores.terreno_sin_provincia'), false, 'provincia_codigo');
    }

    /** La provincia del terreno no pertenece a su departamento (o ya no está en el catálogo). */
    public static function provinciaNoEsDelDepartamento(): self
    {
        return new self(Texto::de('solicitudes.errores.provincia_no_es_del_departamento'), false, 'provincia_codigo');
    }

    public static function motivoRequerido(): self
    {
        return new self(Texto::de('solicitudes.errores.motivo_requerido'), false, 'motivo');
    }

    public static function noSePuedeEditar(): self
    {
        return new self(Texto::de('solicitudes.errores.no_se_puede_editar'));
    }

    public static function terrenoConSolicitudesVivas(): self
    {
        return new self(Texto::de('solicitudes.errores.terreno_con_solicitudes_vivas'));
    }

    public static function sinTelefono(): self
    {
        return new self(Texto::de('solicitudes.errores.sin_telefono'), false, 'telefono');
    }

    public static function precioRequerido(): self
    {
        return new self(Texto::de('solicitudes.errores.precio_requerido'), false, 'precio_ha_propuesto');
    }

    public static function precioExcedeMaximo(string $maximo): self
    {
        return new self(Texto::de('solicitudes.errores.precio_excede_maximo', ['maximo' => $maximo]), false, 'precio_ha_propuesto');
    }

    public static function precioNoEditable(): self
    {
        return new self(Texto::de('solicitudes.errores.precio_no_editable'));
    }

    public static function productoRequerido(): self
    {
        return new self(Texto::de('solicitudes.errores.producto_requerido'), false, 'producto_indicado');
    }

    public static function productoNoEsDelTipo(): self
    {
        return new self(Texto::de('solicitudes.errores.producto_no_es_del_tipo'), false, 'productos');
    }

    public static function fotosDeTerrenoLlenas(int $maximo): self
    {
        return new self(Texto::de('solicitudes.errores.fotos_de_terreno_llenas', ['maximo' => $maximo]), false, 'archivo');
    }

    public static function fotoDeTerrenoAjena(): self
    {
        return new self(Texto::de('solicitudes.errores.foto_de_terreno_ajena'), true);
    }

    public static function avanceAjeno(): self
    {
        return new self(Texto::de('solicitudes.errores.avance_ajeno'), true);
    }

    public static function avancesLlenos(int $maximo): self
    {
        return new self(Texto::de('solicitudes.errores.avances_llenos', ['maximo' => $maximo]), false, 'archivo');
    }

    /** El servidor no puede leer la foto de avance para quitarle los metadatos: no se guarda (ADR 0104). */
    public static function fotoDeAvanceIlegible(): self
    {
        return new self(Texto::de('solicitudes.errores.avance_ilegible'), false, 'archivo');
    }

    /** El `uuid_cliente` de una foto de avance ya se usó en otro trabajo, por otra cuenta o en una foto quitada. */
    public static function uuidDeAvanceEnUso(): self
    {
        return new self(Texto::de('solicitudes.errores.uuid_de_avance_en_uso'), false, 'uuid_cliente');
    }

    public static function contactoAjeno(): self
    {
        return new self(Texto::de('solicitudes.errores.contacto_ajeno'), true);
    }

    /** El `contacto_id` enviado en una solicitud no es de un contacto vigente del cliente. */
    public static function contactoNoValido(): self
    {
        return new self(Texto::de('solicitudes.errores.contacto_no_valido'), false, 'contacto_id');
    }

    public static function contactoRequerido(): self
    {
        return new self(Texto::de('solicitudes.errores.contacto_requerido'), false, 'contacto_id');
    }

    public static function ultimoContactoDeEmpresa(): self
    {
        return new self(Texto::de('solicitudes.errores.ultimo_contacto_de_empresa'));
    }
}
