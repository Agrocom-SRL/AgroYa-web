<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Proveedores\Aplicacion\AlcanceDelSolicitante;
use App\Dominios\Proveedores\Aplicacion\CambiarDisponibilidad;
use App\Dominios\Proveedores\Aplicacion\ReenviarARevision;
use App\Dominios\Proveedores\Aplicacion\SujetosEquivalentes;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Dominio\SiguientePasoDelRegistro;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\CambiarDisponibilidadRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\DisponibilidadResource;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\ProveedorResource;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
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
        private readonly SujetosEquivalentes $equivalentes,
    ) {}

    #[OA\Get(
        path: '/api/proveedores/mi',
        operationId: 'verMiProveedor',
        description: 'El proveedor del que la cuenta es titular: estado de aprobación (con el motivo si fue rechazado o '
            .'suspendido), los documentos obligatorios que aún no tienen uno aprobado y vigente, y si hoy puede '
            .'recibir ofertas (`apto_para_ofertas`: aprobado y con al menos un equipo apto). La app lo consulta para '
            .'mostrar «en revisión», «rechazado» o «listo para ponerte en línea». El operador de un proveedor (por ejemplo, el '
            .'operador propio de Agrocom) lo consulta en solo lectura: recibe el proveedor al que pertenece, sin el documento fiscal, '
            .'y `documentos_faltantes` son los suyos como operador. `disponibilidad` es el interruptor de la propia cuenta '
            .'(el del proveedor para el titular, el suyo para el operador, con quién y cuándo lo cambió) y '
            .'`disponibilidad_empresa` el de su proveedor. `categoria_habilitacion` es el dato de habilitación '
            .'del propio registro de operador: el del titular independiente (su propio operador) o el del '
            .'operador que consulta; `null` si todavía no lo cargó o si el titular no es un independiente.',
        summary: 'Mi proveedor y su estado de verificación',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Perfil del proveedor.',
                content: new OA\JsonContent(
                    required: ['proveedor', 'documentos_faltantes', 'documentos_por_subir', 'apto_para_ofertas', 'disponibilidad', 'disponibilidad_empresa'],
                    properties: [
                        new OA\Property(property: 'proveedor', ref: '#/components/schemas/Proveedor'),
                        new OA\Property(property: 'documentos_faltantes', description: 'Tipos de documento obligatorios del proveedor sin uno aprobado y vigente.', type: 'array', items: new OA\Items(type: 'string', example: 'selfie')),
                        new OA\Property(property: 'documentos_por_subir', description: 'Lo que la persona todavía tiene que subir: los `documentos_faltantes` sin una foto en revisión. Una foto enviada sale de esta lista al instante (ya espera a la oficina); vuelve si la oficina la rechaza. Es lo que la app muestra como pendiente.', type: 'array', items: new OA\Items(type: 'string', example: 'selfie')),
                        new OA\Property(property: 'siguiente_paso', description: 'Qué sigue del registro (ADR 0046, punto 26), siempre presente: `subir_documentos` (pendiente con `documentos_por_subir`; se suben con `POST /api/proveedores/documentos`), `registrar_dron` (pendiente, documentos subidos y sin ningún dron; `POST /api/proveedores/drones`), `subir_fotos_dron` (pendiente con un dron sin ninguna foto subida; `POST /api/proveedores/drones/{id}/fotos`), `en_revision` (pendiente con todo subido), `corregir` (rechazado; se corrige y se reenvía con `POST /api/proveedores/mi/reenviar`), `suspendido`, `baja` o `listo` (aprobado). Orden de los pasos de un proveedor pendiente: documentos, dron, fotos del dron, revisión; `registrar_dron` y `subir_fotos_dron` solo los pide el titular independiente o tercero (el operador de una empresa y Agrocom nunca). Quien intenta registrarse con un teléfono o documento que ya tiene cuenta recibe `409 cuenta_ya_registrada`, inicia sesión y la app sigue desde acá, sin crear otra cuenta.', type: 'string', enum: ['listo', 'subir_documentos', 'registrar_dron', 'subir_fotos_dron', 'en_revision', 'corregir', 'suspendido', 'baja'], example: 'subir_documentos'),
                        new OA\Property(property: 'apto_para_ofertas', type: 'boolean', example: false),
                        new OA\Property(property: 'disponibilidad', ref: '#/components/schemas/Disponibilidad'),
                        new OA\Property(property: 'disponibilidad_empresa', ref: '#/components/schemas/Disponibilidad'),
                        new OA\Property(property: 'categoria_habilitacion', description: 'Categoría de habilitación del propio registro de operador (licencia/categoría), para el titular independiente o para el operador. Nulo si no la cargó, o si el titular no es un independiente (no tiene registro de operador propio).', type: 'string', example: 'RPAS agrícola', nullable: true),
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
            'disponibilidad' => DisponibilidadResource::de($proveedor),
            'disponibilidad_empresa' => DisponibilidadResource::de($proveedor),
            'categoria_habilitacion' => $this->categoriaHabilitacionDelTitular($proveedor),
        ]);
    }

    #[OA\Put(
        path: '/api/proveedores/mi/disponibilidad',
        operationId: 'cambiarMiDisponibilidad',
        description: 'Mueve el interruptor de la propia cuenta: el titular el de su proveedor (con `ocupado` o `en_trabajo` no se '
            .'avisa a ningún operador suyo) y el operador de una empresa el suyo. `ocupado` y `en_trabajo` dejan de recibir avisos de '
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
            .'revisión: el proveedor pasa de `rechazado` a `pendiente`. Solo aplica a un proveedor rechazado.',
        summary: 'Reenvía mi proveedor rechazado a revisión',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        responses: [
            new OA\Response(response: 200, description: 'Proveedor otra vez `pendiente`.', content: new OA\JsonContent(required: ['proveedor'], properties: [new OA\Property(property: 'proveedor', ref: '#/components/schemas/Proveedor')], type: 'object')),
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
     * El titular que opera drones propios (independiente o tercero) agrega al registro el dron y sus fotos; Agrocom (`propio`) los
     * carga la oficina, y el operador de una empresa nunca los pide (ver {@see verComoOperador()}).
     *
     * @param  list<string>  $porSubir  documentos obligatorios sin aprobar ni en revisión.
     */
    private function siguientePaso(Proveedor $proveedor, array $porSubir): string
    {
        if ($proveedor->tipo === TipoProveedor::Propio) {
            return SiguientePasoDelRegistro::de($proveedor->estado, $porSubir)->value;
        }

        $conDron = $this->drones->tieneDron($proveedor->id);

        return SiguientePasoDelRegistro::de($proveedor->estado, $porSubir, $conDron, $conDron && $this->drones->tieneDronConFotosSubidas($proveedor->id))->value;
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
            'proveedor' => [...(new ProveedorResource($proveedor))->resolve($request), 'documento_fiscal' => null],
            'documentos_faltantes' => $faltantes,
            'documentos_por_subir' => $porSubir,
            'siguiente_paso' => SiguientePasoDelRegistro::de($operador->estado, $porSubir)->value,
            'apto_para_ofertas' => $this->equipos->tieneEquipoApto($proveedor->id),
            'disponibilidad' => DisponibilidadResource::de($operador),
            'disponibilidad_empresa' => DisponibilidadResource::de($proveedor),
            'categoria_habilitacion' => $operador->categoria_habilitacion,
        ]);
    }

    /**
     * La categoría de habilitación es un dato del registro de OPERADOR (`prv_operadores.categoria_habilitacion`),
     * no del de proveedor: el titular solo tiene uno propio cuando es un independiente (su propio operador,
     * {@see SujetosEquivalentes}); un titular `tercero` no tiene fila de operador para sí mismo.
     */
    private function categoriaHabilitacionDelTitular(Proveedor $proveedor): ?string
    {
        $par = $this->equivalentes->otro(TipoSujeto::Proveedor, $proveedor->id);

        return $par === null ? null : Operador::query()->find($par['id'])?->categoria_habilitacion;
    }
}
