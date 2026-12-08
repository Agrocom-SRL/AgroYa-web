<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\ConsultarMisDatos;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * «Mis datos»: lectura de los datos propios de la cuenta con sesión (adaptador delgado, ADR 0008). El alcance sale del token; la
 * regla de qué se entrega vive en {@see ConsultarMisDatos}.
 */
#[OA\Schema(
    schema: 'MisDatos',
    title: 'Mis datos',
    description: 'Datos propios de la cuenta con sesión, solo lectura. Un campo que el modelo no tiene o la cuenta no declaró es `null`. Nunca incluye selfie, imágenes de documentos ni sus URLs, token, ni datos de otras personas.',
    required: ['tipo_cuenta', 'username', 'nombre_completo', 'nombres', 'apellidos', 'documento_identidad', 'telefono', 'telefono_verificado', 'correo_respaldo', 'registrado_en', 'aprobacion', 'verificacion', 'cliente', 'proveedor'],
    properties: [
        new OA\Property(property: 'tipo_cuenta', type: 'string', enum: ['cliente', 'proveedor'], example: 'cliente'),
        new OA\Property(property: 'username', description: 'Usuario con el que entra.', type: 'string', example: 'camila.rojas'),
        new OA\Property(property: 'nombre_completo', description: 'Nombre para mostrar (`name` de la cuenta); es lo que hay si la persona no tiene nombres y apellidos separados.', type: 'string', example: 'Camila Rojas Pinto'),
        new OA\Property(property: 'nombres', description: 'Nombres de la persona de la cuenta; `null` si la cuenta no tiene persona enlazada.', type: 'string', nullable: true, example: 'Camila'),
        new OA\Property(property: 'apellidos', description: 'Apellidos de la persona de la cuenta; `null` si la cuenta no tiene persona enlazada.', type: 'string', nullable: true, example: 'Rojas Pinto'),
        new OA\Property(property: 'documento_identidad', description: 'Documento de identidad declarado al registrarse; `null` si la cuenta no tiene persona enlazada.', properties: [
            new OA\Property(property: 'tipo', type: 'string', enum: ['ci', 'pasaporte', 'licencia_conducir'], example: 'ci'),
            new OA\Property(property: 'numero', type: 'string', example: '7654321'),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'telefono', description: 'Teléfono de la cuenta en E.164.', type: 'string', nullable: true, example: '+59170012345'),
        new OA\Property(property: 'telefono_verificado', description: 'Si se probó la posesión del teléfono con un código.', type: 'boolean', example: false),
        new OA\Property(property: 'correo_respaldo', description: 'Correo de respaldo para recuperar el acceso.', type: 'string', nullable: true, example: 'camila@example.com'),
        new OA\Property(property: 'registrado_en', description: 'Fecha de alta de la cuenta (ISO 8601).', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'aprobacion', description: 'Estado de aprobación de la ficha de la cuenta (la del operador de una empresa es la suya, no la de la empresa). `null` si la cuenta no tiene ficha.', properties: [
            new OA\Property(property: 'estado', type: 'string', enum: ['pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja'], example: 'pendiente'),
            new OA\Property(property: 'motivo', description: 'Motivo del rechazo, suspensión o baja; `null` en `pendiente` y `aprobado`.', type: 'string', nullable: true),
            new OA\Property(property: 'aprobado_en', description: 'Cuándo la aprobó un administrador.', type: 'string', format: 'date-time', nullable: true),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'verificacion', description: 'Lo que falta de la verificación de identidad y los documentos obligatorios. No incluye imágenes.', properties: [
            new OA\Property(property: 'documentos_faltantes', description: 'Tipos obligatorios sin una foto aprobada y vigente.', type: 'array', items: new OA\Items(type: 'string'), example: ['selfie', 'documento_identidad']),
            new OA\Property(property: 'verificada_por_oficina', description: 'Solo en cuentas de cliente; `null` en proveedor.', type: 'boolean', nullable: true),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'cliente', description: 'Ficha de cliente; `null` en una cuenta de proveedor.', properties: [
            new OA\Property(property: 'tipo', type: 'string', enum: ['persona', 'empresa'], example: 'persona'),
            new OA\Property(property: 'razon_social', type: 'string', example: 'Camila Rojas Pinto'),
            new OA\Property(property: 'documento_fiscal', type: 'string', nullable: true, example: '1029384027'),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'proveedor', description: 'Registro de proveedor; `null` en una cuenta de cliente. Los departamentos donde trabaja el proveedor no se guardan en el modelo y no se entregan.', properties: [
            new OA\Property(property: 'rol', description: '`titular` (dueño del proveedor) u `operador` (vinculado a una empresa).', type: 'string', enum: ['titular', 'operador'], example: 'titular'),
            new OA\Property(property: 'tipo', description: 'Tipo de proveedor del titular o de la empresa del operador.', type: 'string', example: 'independiente'),
            new OA\Property(property: 'razon_social', type: 'string', example: 'Drones del Valle'),
            new OA\Property(property: 'documento_fiscal', description: 'Siempre `null` para un operador de empresa: no ve el de la empresa.', type: 'string', nullable: true),
        ], type: 'object', nullable: true),
    ],
    type: 'object',
)]
final class MisDatosController
{
    public function __construct(private readonly ConsultarMisDatos $misDatos) {}

    #[OA\Get(
        path: '/api/cuenta/mis-datos',
        operationId: 'verMisDatos',
        description: 'Los datos propios de la cuenta con sesión, para la página «Mis datos» (solo lectura): persona, documento de identidad, teléfono, correo de respaldo, fecha de registro y el estado de aprobación y verificación de su ficha. Vale para cuenta de cliente y de proveedor (titular u operador de empresa) y responde aunque la cuenta no esté aprobada. Un operador de empresa ve sus datos personales y el nombre de su empresa, nunca los de otros operadores. No entrega selfie ni imágenes de documentos.',
        summary: 'Mis datos',
        security: [['tokenDispositivo' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'Los datos de la cuenta.', content: new OA\JsonContent(required: ['datos'], properties: [new OA\Property(property: 'datos', ref: '#/components/schemas/MisDatos')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'La cuenta no es de cliente ni de proveedor.'),
        ],
    )]
    public function show(Request $request): JsonResponse
    {
        /** @var SecUser $cuenta */
        $cuenta = $request->user('sanctum');

        $datos = $this->misDatos->ejecutar($cuenta);

        abort_if($datos === null, 403, __('aprobacion.errores.sin_permiso'));

        return response()->json(['datos' => $datos]);
    }
}
