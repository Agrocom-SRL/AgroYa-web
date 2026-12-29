<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Negociacion\Contratos\TrabajoEnMarcha;
use App\Dominios\Proveedores\Aplicacion\AlcanceDelSolicitante;
use App\Dominios\Proveedores\Aplicacion\CambiarDisponibilidad;
use App\Dominios\Proveedores\Aplicacion\ReenviarARevision;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Dominio\SiguientePasoDelRegistro;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\CambiarDisponibilidadRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\DisponibilidadResource;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\ProveedorResource;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * El proveedor de la cuenta del token: su estado de aprobación, lo que le
 * falta para operar y si hoy puede recibir ofertas. El alcance sale del titular
 * autenticado, nunca de un id del request (invariante 5).
 */
final class MiProveedorController
{
    use Autorizado;

    private const PERMISO = 'proveedores.cuenta.gestionar';

    /** Solo lectura: el operador de un proveedor ve a qué proveedor pertenece. */
    private const PERMISO_VER = 'proveedores.cuenta.ver';

    /** Cambiar el interruptor propio: lo tiene el operador, y el titular lo cubre con `PERMISO`. */
    private const PERMISO_DISPONIBILIDAD = 'proveedores.disponibilidad.gestionar';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly AlcanceDelSolicitante $alcance,
        private readonly VerificacionDocumental $estadoDocumental,
        private readonly LecturaEquipos $equipos,
        private readonly LecturaDrones $drones,
        private readonly ReenviarARevision $reenviar,
        private readonly CambiarDisponibilidad $disponibilidad,
        private readonly LecturaCuentas $cuentas,
        private readonly TrabajoEnMarcha $trabajo,
    ) {}

    #[OA\Get(
        path: '/api/proveedores/mi',
        operationId: 'verMiProveedor',
        description: 'El proveedor del que la cuenta es titular: estado de aprobación (con el motivo si fue rechazado o '
            .'suspendido), los documentos obligatorios que aún no tienen uno aprobado y vigente, y si hoy puede '
            .'recibir ofertas (`apto_para_ofertas`: aprobado y con al menos un equipo apto). La app lo consulta para '
            .'mostrar «en revisión», «rechazado» o «listo para ponerte en línea». El operador de un proveedor (por ejemplo, el '
            .'operador propio de Agrocom) lo consulta en solo lectura: recibe el proveedor al que pertenece, con su propio nombre si es un `tercero` del que no es titular, '
            .'y `documentos_faltantes` son los suyos como operador. `disponibilidad` es el interruptor de la propia cuenta '
            .'(el del proveedor para el titular, el suyo para el operador, con quién y cuándo lo cambió) y '
            .'`disponibilidad_proveedor` el de su proveedor.',
        summary: 'Mi proveedor y su estado de verificación',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Perfil del proveedor.',
                content: new OA\JsonContent(
                    required: ['proveedor', 'documentos_faltantes', 'documentos_por_subir', 'apto_para_ofertas', 'disponibilidad', 'disponibilidad_proveedor'],
                    properties: [
                        new OA\Property(property: 'proveedor', ref: '#/components/schemas/Proveedor'),
                        new OA\Property(property: 'documentos_faltantes', description: 'Tipos de documento obligatorios del proveedor sin uno aprobado y vigente.', type: 'array', items: new OA\Items(type: 'string', example: 'selfie')),
                        new OA\Property(property: 'documentos_por_subir', description: 'Lo que la persona todavía tiene que subir: los `documentos_faltantes` sin una foto en revisión. Una foto enviada sale de esta lista al instante (ya espera a la oficina); vuelve si la oficina la rechaza. Es lo que la app muestra como pendiente.', type: 'array', items: new OA\Items(type: 'string', example: 'selfie')),
                        new OA\Property(property: 'siguiente_paso', description: 'Qué sigue del registro (ADR 0046, punto 26), siempre presente: `subir_documentos` (con `documentos_por_subir`; se suben con `POST /api/proveedores/documentos`), `registrar_dron` (documentos al día y sin ningún dron vivo; `POST /api/proveedores/drones`), `subir_fotos_dron` (con un dron sin ninguna foto subida; `POST /api/proveedores/drones/{id}/fotos`), `esperar_revision_dron` (con las fotos del dron subidas y ningún dron propio aprobado todavía), `en_revision` (pendiente con todo subido), `corregir` (rechazado; se corrige y se reenvía con `POST /api/proveedores/mi/reenviar`), `suspendido`, `baja` o `listo` (aprobado y sin ningún paso de dron pendiente). Orden de los pasos de un proveedor pendiente: documentos, dron, fotos del dron, revisión; `registrar_dron`, `subir_fotos_dron` y `esperar_revision_dron` los pide cualquier cuenta que opere drones (titular independiente o tercero, y también el operador vinculado a otro proveedor o a Agrocom: la cuenta que entra es la unidad, ADR 0101), y también se responden con la cuenta ya `aprobado` si agrega un dron nuevo (un proveedor admite más de uno). Quien intenta registrarse con un teléfono o documento que ya tiene cuenta recibe `409 cuenta_ya_registrada`, inicia sesión y la app sigue desde acá, sin crear otra cuenta.', type: 'string', enum: ['listo', 'subir_documentos', 'registrar_dron', 'subir_fotos_dron', 'esperar_revision_dron', 'en_revision', 'corregir', 'suspendido', 'baja'], example: 'subir_documentos'),
                        new OA\Property(property: 'apto_para_ofertas', type: 'boolean', example: false),
                        new OA\Property(property: 'trabajo_en_marcha', description: 'El trabajo que limita lo que la cuenta puede tomar (ADR 0118), o `null`. `inicio` es su fecha de inicio (`null` sin fecha) y `puede_ofertar_hasta` la última fecha de fin que puede tener otro trabajo (inicio menos 4 días), o `null` si ninguna.', type: 'object', nullable: true, properties: [
                            new OA\Property(property: 'solicitud_id', type: 'integer', example: 41),
                            new OA\Property(property: 'inicio', type: 'string', format: 'date', nullable: true, example: '2027-01-20'),
                            new OA\Property(property: 'puede_ofertar_hasta', type: 'string', format: 'date', nullable: true, example: '2027-01-16'),
                        ]),
                        new OA\Property(property: 'disponibilidad', ref: '#/components/schemas/Disponibilidad'),
                        new OA\Property(property: 'disponibilidad_proveedor', ref: '#/components/schemas/Disponibilidad'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona ni ve un proveedor.'),
            new OA\Response(response: 404, description: 'La cuenta no es titular ni operador de ningún proveedor.'),
        ],
    )]
    public function show(Request $request): JsonResponse
    {
        if (! $this->identidad->tienePermiso($request, self::PERMISO)) {
            return $this->verComoOperador($request);
        }

        $proveedor = $this->alcance->proveedorDelTitular($this->usuarioId($request));

        abort_if($proveedor === null, 404, __('proveedores.errores.sin_proveedor'));

        $faltantes = $this->estadoDocumental->faltantes(TipoSujeto::Proveedor->value, $proveedor->id);

        $porSubir = $this->estadoDocumental->sinSubir(TipoSujeto::Proveedor->value, $proveedor->id);

        return response()->json([
            'proveedor' => new ProveedorResource($proveedor),
            'documentos_faltantes' => $faltantes,
            // Una foto en revisión ya no es tarea de la persona: el paso y lo pendiente salen de lo que falta subir.
            'documentos_por_subir' => $porSubir,
            'siguiente_paso' => $this->siguientePaso($proveedor, $porSubir),
            'apto_para_ofertas' => $this->equipos->tieneEquipoApto($proveedor->id),
            'trabajo_en_marcha' => $this->trabajo->de($this->usuarioId($request)),
            'disponibilidad' => DisponibilidadResource::de($proveedor),
            'disponibilidad_proveedor' => DisponibilidadResource::de($proveedor),
        ]);
    }

    #[OA\Put(
        path: '/api/proveedores/mi/disponibilidad',
        operationId: 'cambiarMiDisponibilidad',
        description: 'Mueve el interruptor de la propia cuenta: el titular el de su proveedor (con `ocupado` o `en_trabajo` no se '
            .'avisa a ningún operador suyo) y el operador vinculado el suyo. `ocupado` y `en_trabajo` dejan de recibir avisos de '
            .'nuevas solicitudes; la cuenta sigue viendo el mapa y puede ofertar. Al volver a `disponible` no llegan avisos '
            .'atrasados. Gana el último cambio; la fila guarda cuándo y quién lo hizo.',
        summary: 'Cambia mi disponibilidad',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['disponibilidad'], properties: [new OA\Property(property: 'disponibilidad', type: 'string', enum: ['disponible', 'ocupado', 'en_trabajo'], example: 'en_trabajo')], type: 'object')),
        tags: ['Proveedores'],
        responses: [
            new OA\Response(response: 200, description: 'El interruptor tras el cambio.', content: new OA\JsonContent(required: ['disponibilidad'], properties: [new OA\Property(property: 'disponibilidad', ref: '#/components/schemas/Disponibilidad')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona su disponibilidad.'),
            new OA\Response(response: 404, description: 'La cuenta no es titular ni operador de ningún proveedor.'),
            new OA\Response(response: 422, description: 'Valor de disponibilidad inválido.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function cambiarDisponibilidad(CambiarDisponibilidadRequest $request): JsonResponse
    {
        abort_unless(
            $this->identidad->tienePermiso($request, self::PERMISO) || $this->identidad->tienePermiso($request, self::PERMISO_DISPONIBILIDAD),
            403,
            __('aprobacion.errores.sin_permiso'),
        );

        $registro = $this->disponibilidad->propia($this->usuarioId($request), Disponibilidad::from((string) $request->validated('disponibilidad')));

        abort_if($registro === null, 404, __('proveedores.errores.sin_proveedor'));

        return response()->json(['disponibilidad' => DisponibilidadResource::de($registro)]);
    }

    #[OA\Post(
        path: '/api/proveedores/mi/reenviar',
        operationId: 'reenviarMiProveedor',
        description: 'Tras un rechazo, el titular corrige lo que se le indicó (documentos, datos) y vuelve a la cola de '
            .'revisión: el proveedor pasa de `rechazado` a `pendiente`. Idempotente: si el proveedor ya está `pendiente` '
            .'porque el último documento obligatorio lo reenvió solo (ADR 0100, punto D.14), responde el mismo éxito sin '
            .'repetir la transición. Solo rechaza si el estado no admite reenviar (aprobado, suspendido o baja).',
        summary: 'Reenvía mi proveedor rechazado a revisión',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        responses: [
            new OA\Response(response: 200, description: 'Proveedor `pendiente` (recién reenviado o ya lo estaba).', content: new OA\JsonContent(required: ['proveedor'], properties: [new OA\Property(property: 'proveedor', ref: '#/components/schemas/Proveedor')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
            new OA\Response(response: 404, description: 'La cuenta no es titular de ningún proveedor.'),
            new OA\Response(response: 422, description: 'El proveedor no está rechazado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function reenviar(Request $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $proveedor = $this->alcance->proveedorDelTitular($this->usuarioId($request));

        abort_if($proveedor === null, 404, __('proveedores.errores.sin_proveedor'));

        try {
            $this->reenviar->ejecutar($this->usuarioId($request), TipoSujeto::Proveedor, $proveedor->id);
        } catch (RegistroInvalido|TransicionDeAprobacionInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['proveedor' => new ProveedorResource($proveedor->refresh())]);
    }

    /**
     * El titular que opera drones propios (independiente o tercero) agrega al registro el dron y sus fotos;
     * Agrocom (`propio`) no tiene una cuenta titular real (ver {@see verComoOperador()}, que desde el ADR 0101
     * pide los mismos pasos a su operador).
     *
     * @param  list<string>  $porSubir  documentos obligatorios sin aprobar ni en revisión.
     */
    private function siguientePaso(Proveedor $proveedor, array $porSubir): string
    {
        if ($proveedor->tipo === TipoProveedor::Propio) {
            return SiguientePasoDelRegistro::de($proveedor->estado, $porSubir)->value;
        }

        return $this->siguientePasoConDron($proveedor->id, $proveedor->estado, $porSubir);
    }

    /**
     * Pasos del dron según lo que ya tiene registrado el proveedor de esa cuenta (titular u operador), sin mirar
     * su tipo (ADR 0101): la cuenta que entra es la unidad.
     *
     * @param  list<string>  $porSubir
     */
    private function siguientePasoConDron(int $proveedorId, EstadoAprobacion $estado, array $porSubir): string
    {
        $conDron = $this->drones->tieneDron($proveedorId);
        $fotosSubidas = $conDron && $this->drones->tieneDronConFotosSubidas($proveedorId);
        $dronAprobado = $conDron && $this->drones->tieneDronAprobado($proveedorId);

        return SiguientePasoDelRegistro::de($estado, $porSubir, $conDron, $fotosSubidas, $dronAprobado)->value;
    }

    /** El operador ve su proveedor en solo lectura; el alcance sale de su propio registro de operador. */
    private function verComoOperador(Request $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO_VER);

        $operador = $this->alcance->operadorDeLaCuenta($this->usuarioId($request));

        abort_if($operador === null, 404, __('proveedores.errores.sin_proveedor'));

        $proveedor = $operador->proveedor;
        $faltantes = $this->estadoDocumental->faltantes(TipoSujeto::Operador->value, $operador->id);

        $porSubir = $this->estadoDocumental->sinSubir(TipoSujeto::Operador->value, $operador->id);

        return response()->json([
            'proveedor' => $this->proveedorParaElOperador($proveedor, $request),
            'documentos_faltantes' => $faltantes,
            'documentos_por_subir' => $porSubir,
            // Decisión del dueño (2026-12-21, ADR 0101): la cuenta operador es la unidad, también para el dron,
            // sin mirar si el proveedor es de una empresa o de Agrocom.
            'siguiente_paso' => $this->siguientePasoConDron($proveedor->id, $operador->estado, $porSubir),
            'apto_para_ofertas' => $this->equipos->tieneEquipoApto($proveedor->id),
            'trabajo_en_marcha' => $this->trabajo->de($this->usuarioId($request)),
            'disponibilidad' => DisponibilidadResource::de($operador),
            'disponibilidad_proveedor' => DisponibilidadResource::de($proveedor),
        ]);
    }

    /**
     * El proveedor como lo ve un operador vinculado: en un `tercero` del que no es titular, el nombre y el teléfono son
     * los suyos y no los de la persona titular (ADR 0115).
     *
     * @return array<string, mixed>
     */
    private function proveedorParaElOperador(Proveedor $proveedor, Request $request): array
    {
        $datos = (new ProveedorResource($proveedor))->resolve($request);
        $usuarioId = $this->usuarioId($request);

        if ($proveedor->tipo === TipoProveedor::Tercero && $proveedor->usuario_titular_id !== $usuarioId) {
            $cuenta = $this->cuentas->porIds([$usuarioId])[$usuarioId] ?? null;
            $datos['nombre'] = $cuenta->nombre ?? (string) __('proveedores.nombre_sin_operador');
            $datos['telefono'] = $cuenta?->telefono;
        }

        return $datos;
    }
}
