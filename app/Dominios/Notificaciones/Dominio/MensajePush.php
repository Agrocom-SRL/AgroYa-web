<?php

namespace App\Dominios\Notificaciones\Dominio;

/**
 * Lo que sale hacia el sistema operativo (ADR 0059). Carga mínima: título y cuerpo cortos y el `data` que la app
 * usa para enrutar el toque; nunca ubicación, teléfono, documento ni datos del cliente.
 */
final readonly class MensajePush
{
    /**
     * @param  array<string, string>  $datos  FCM solo admite cadenas
     * @param  PerfilSonoroPush|null  $perfil  canal y sonido propios (ADR 0068); sin perfil, el canal sin sonido propio
     * @param  bool  $alarma  el aviso debe sonar como alarma (nueva solicitud del operador)
     * @param  CategoriaDeAviso|null  $categoria  categoría fina del aviso (ADR 0072): fija el canal de Android y la categoría de iOS
     * @param  bool  $sonido  canal del aviso de la cuenta (ADR 0099 punto 5 bis): `false` envía el push sin sonido propio
     * @param  bool  $vibracion  canal del aviso de la cuenta (ADR 0099 punto 5 bis): `false` pide no vibrar; Android puede
     *                           seguir vibrando si el canal local de la app ya lo trae fijado (limitación del SO, no de este contrato)
     */
    public function __construct(
        public string $titulo,
        public string $cuerpo,
        public CanalPush $canal,
        public array $datos,
        public ?PerfilSonoroPush $perfil = null,
        public bool $alarma = false,
        public ?CategoriaDeAviso $categoria = null,
        public bool $sonido = true,
        public bool $vibracion = true,
    ) {}
}
