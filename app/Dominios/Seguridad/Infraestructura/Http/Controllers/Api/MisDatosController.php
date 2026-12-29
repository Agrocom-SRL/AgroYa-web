<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\ConsultarMisDatos;
use App\Dominios\Seguridad\Aplicacion\EditarMisDatos;
use App\Dominios\Seguridad\Dominio\Excepciones\EdicionDeDatosNoPermitida;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\EditarMisDatosRequest;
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
    description: 'Datos propios de la cuenta con sesión. Un campo que el modelo no tiene o la cuenta no declaró es `null`. Nunca incluye selfie, imágenes de documentos ni sus URLs, token, ni datos de otras personas.',
    required: ['tipo_cuenta', 'username', 'nombre_completo', 'nombres', 'apellidos', 'documento_identidad', 'telefono', 'telefono_verificado', 'correo_respaldo', 'registrado_en', 'aprobacion', 'verificacion', 'cliente', 'proveedor', 'estado', 'documentos_faltantes', 'documentos_por_subir', 'siguiente_paso', 'verificada_por_oficina', 'en_espera', 'permisos', 'edicion'],
    properties: [
        new OA\Property(property: 'tipo_cuenta', type: 'string', enum: ['cliente', 'proveedor'], example: 'cliente'),
        new OA\Property(property: 'username', description: 'Usuario con el que entra; `null` en las cuentas creadas por celular verificado (ADR 0082).', type: 'string', nullable: true, example: 'camila.rojas'),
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
            new OA\Property(property: 'documentos_faltantes', description: 'Tipos obligatorios sin una foto aprobada y vigente. Incluye los que ya se subieron y esperan revisión: para saber qué queda realmente por subir, usa `documentos_por_subir`.', type: 'array', items: new OA\Items(type: 'string'), example: ['selfie', 'cedula_anverso', 'cedula_reverso']),
            new OA\Property(property: 'documentos_por_subir', description: 'Lo que todavía hay que subir de verdad: los `documentos_faltantes` sin una foto en revisión. Una foto enviada sale de esta lista al instante (ya espera a la oficina); vuelve si la oficina la rechaza.', type: 'array', items: new OA\Items(type: 'string'), example: ['selfie', 'cedula_anverso', 'cedula_reverso']),
            new OA\Property(property: 'verificada_por_oficina', description: 'La oficina comprobó la identidad en persona y aprobó la cuenta sin todos sus documentos, y todavía le faltan (cliente, ADR 0046; operador de una empresa, ADR 0062). `null` en el titular de un proveedor y si no hay ficha.', type: 'boolean', nullable: true),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'cliente', description: 'Ficha de cliente; `null` en una cuenta de proveedor.', properties: [
            new OA\Property(property: 'tipo', type: 'string', enum: ['persona', 'empresa'], example: 'persona'),
            new OA\Property(property: 'razon_social', type: 'string', example: 'Camila Rojas Pinto'),
            new OA\Property(property: 'empresa', description: 'Dato de referencia opcional que la persona declaró al registrarse o editó desde acá (ADR 0096); no es una organización formal. `null` si no la declaró.', type: 'string', nullable: true, example: 'Agropecuaria Los Andes'),
            new OA\Property(property: 'documento_fiscal', type: 'string', nullable: true, example: '1029384027'),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'proveedor', description: 'Registro de proveedor; `null` en una cuenta de cliente. Con `tipo: independiente` (su propio operador, ADR 0093) `rol` es siempre `titular`, `razon_social` es el nombre de la persona y `documento_fiscal` es `null`: no se le piden, y la app no los muestra. Los departamentos donde trabaja el proveedor no se guardan en el modelo y no se entregan.', properties: [
            new OA\Property(property: 'rol', description: '`titular` (dueño del proveedor) u `operador` (vinculado a una empresa).', type: 'string', enum: ['titular', 'operador'], example: 'titular'),
            new OA\Property(property: 'tipo', description: 'Tipo de proveedor del titular o de la empresa del operador.', type: 'string', example: 'independiente'),
            new OA\Property(property: 'razon_social', type: 'string', example: 'Drones del Valle'),
            new OA\Property(property: 'empresa', description: 'Dato de referencia opcional que declaró el titular al registrarse o editó desde acá (ADR 0096); no es una organización formal. Siempre `null` para un operador vinculado a una empresa: ya pertenece a una.', type: 'string', nullable: true, example: 'Agroservicios del Sur'),
            new OA\Property(property: 'documento_fiscal', description: 'Siempre `null` para un operador de empresa: no ve el de la empresa.', type: 'string', nullable: true),
            new OA\Property(property: 'siguiente_paso', description: 'Qué sigue, con el mismo vocabulario y los mismos pasos de dron que `GET /api/proveedores/mi` (ADR 0046, punto 26): incluye `registrar_dron`, `subir_fotos_dron` y `esperar_revision_dron` para cualquier cuenta que opere drones: el titular independiente o tercero, y también el operador de una empresa o de Agrocom (la cuenta que entra es la unidad, ADR 0101). Es la fuente del `siguiente_paso` de nivel superior.', type: 'string', enum: ['listo', 'subir_documentos', 'registrar_dron', 'subir_fotos_dron', 'esperar_revision_dron', 'en_revision', 'corregir', 'suspendido', 'baja'], example: 'subir_documentos'),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'estado', description: 'Estado de aprobación de la cuenta (el mismo de `aprobacion.estado`), a la mano para decidir la pantalla de inicio; `null` si la cuenta no tiene ficha. Entrar a la app no exige documentos completos.', type: 'string', enum: ['pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja'], nullable: true, example: 'aprobado'),
        new OA\Property(property: 'documentos_faltantes', description: 'Los mismos tipos de `verificacion.documentos_faltantes` (vacío si no hay ficha): sin una foto aprobada y vigente, aunque ya haya una subida y en revisión. Una cuenta aprobada por la oficina con documentos faltantes recibe recordatorios hasta que los suba.', type: 'array', items: new OA\Items(type: 'string'), example: ['selfie', 'cedula_anverso', 'cedula_reverso']),
        new OA\Property(property: 'documentos_por_subir', description: 'Los mismos tipos de `verificacion.documentos_por_subir` (vacío si no hay ficha): lo que todavía hay que subir de verdad, sin contar lo que ya espera revisión. Un documento rechazado sigue contando. Es lo que la app debería mostrar como pendiente, en vez de `documentos_faltantes`.', type: 'array', items: new OA\Items(type: 'string'), example: ['selfie', 'cedula_anverso', 'cedula_reverso']),
        new OA\Property(property: 'siguiente_paso', description: 'Qué sigue, con el mismo vocabulario que ya usan `GET /api/verificacion` y `GET /api/proveedores/mi` (ADR 0046, punto 26; ADR 0100): `subir_documentos` (con `documentos_por_subir`), `en_revision` (pendiente con todo subido), `corregir` (rechazada: corrige y vuelve a revisión al completarla), `suspendido`, `baja` o `listo` (aprobada y, de proveedor, sin ningún paso de dron pendiente). `null` si la cuenta no tiene ficha. En una cuenta de proveedor es el mismo valor de `proveedor.siguiente_paso`: incluye sus pasos de dron (`registrar_dron`, `subir_fotos_dron`, `esperar_revision_dron`) para cualquier cuenta que opere drones (titular u operador, de una empresa o de Agrocom, ADR 0101), también con la cuenta ya `aprobado` si agrega un dron nuevo.', type: 'string', enum: ['listo', 'subir_documentos', 'registrar_dron', 'subir_fotos_dron', 'esperar_revision_dron', 'en_revision', 'corregir', 'suspendido', 'baja'], nullable: true, example: 'subir_documentos'),
        new OA\Property(property: 'verificada_por_oficina', description: 'Verdadero si la oficina aprobó la cuenta sin todos los documentos y todavía faltan (cliente y operador). `false` en el titular de un proveedor.', type: 'boolean', example: false),
        new OA\Property(property: 'en_espera', description: 'Un administrador puso la cuenta «en espera» (ADR 0066); `null` si no lo está. No es un bloqueo: el cliente no publica solicitudes nuevas y el proveedor u operador no recibe ni ofrece sobre solicitudes nuevas; todo lo demás sigue igual.', properties: [
            new OA\Property(property: 'desde', type: 'string', format: 'date-time'),
            new OA\Property(property: 'motivo', description: 'Lo que escribió el administrador; se puede mostrar.', type: 'string', nullable: true),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'permisos', description: 'Lo que la cuenta puede hacer hoy, calculado por el servidor: la app solo habilita o deshabilita. `puede_publicar` es de cliente (aprobada, sin espera, sin publicación limitada ni restricción); `recibe_solicitudes` (el aviso de solicitudes nuevas) y `puede_ofertar` son de proveedor u operador (aprobada, sin espera ni restricción); `ve_solicitudes`, de proveedor u operador sin espera y aprobada, en revisión o rechazada (ADR 0094: la cuenta en revisión ve el mapa y el detalle, pero no oferta). Cada uno es falso en el otro tipo de cuenta.', required: ['puede_publicar', 'recibe_solicitudes'], properties: [
            new OA\Property(property: 'puede_publicar', type: 'boolean', example: true),
            new OA\Property(property: 'recibe_solicitudes', type: 'boolean', example: false),
            new OA\Property(property: 've_solicitudes', type: 'boolean', example: false),
            new OA\Property(property: 'puede_ofertar', type: 'boolean', example: false),
        ], type: 'object'),
        new OA\Property(property: 'requisitos', description: 'Los documentos obligatorios de la cuenta con el estado de cada uno, para explicarle a la persona qué le falta (ADR 0103); vacío si no hay ficha. `aprobado` también si hay un reemplazo esperando revisión.', type: 'array', items: new OA\Items(required: ['codigo', 'estado', 'motivo_rechazo'], properties: [
            new OA\Property(property: 'codigo', type: 'string', example: 'cedula_anverso'),
            new OA\Property(property: 'estado', type: 'string', enum: ['sin_subir', 'pendiente_verificacion', 'aprobado', 'rechazado'], example: 'rechazado'),
            new OA\Property(property: 'motivo_rechazo', description: 'Solo con `rechazado`: lo que escribió quien lo revisó; se puede mostrar.', type: 'string', nullable: true, example: 'La foto está borrosa.'),
        ], type: 'object')),
        new OA\Property(property: 'drones', description: 'Los drones de la cuenta de operador, sin los dados de baja; siempre vacío en una cuenta de cliente. `faltan_fotos` es solo un aviso: con el dron aprobado no impide ofertar (ADR 0103).', type: 'array', items: new OA\Items(required: ['id', 'nombre', 'estado', 'fotos', 'faltan_fotos', 'principal'], properties: [
            new OA\Property(property: 'id', type: 'integer', example: 7),
            new OA\Property(property: 'nombre', description: 'Marca y modelo.', type: 'string', example: 'DJI Agras T40'),
            new OA\Property(property: 'estado', type: 'string', enum: ['pendiente', 'aprobado', 'suspendido', 'rechazado'], example: 'aprobado'),
            new OA\Property(property: 'fotos', description: 'Fotos aprobadas o en revisión; las rechazadas no cuentan.', type: 'integer', example: 0),
            new OA\Property(property: 'faltan_fotos', type: 'boolean', example: true),
            new OA\Property(property: 'principal', description: 'El dron con el que oferta por defecto; a lo sumo uno, siempre aprobado (ADR 0105). Se cambia con `PUT /api/proveedores/drones/{id}/principal`.', type: 'boolean', example: true),
        ], type: 'object')),
        new OA\Property(property: 'aptitud', description: 'Si hoy hay un equipo apto para ofertar (la misma regla que responde `422 equipo_no_apto`) y, si no, por qué; `null` en una cuenta de cliente o sin ficha. No mira la espera ni las restricciones: esas van en `en_espera` y `permisos`.', required: ['apto', 'motivos'], properties: [
            new OA\Property(property: 'apto', type: 'boolean', example: false),
            new OA\Property(property: 'motivos', description: 'Códigos estables, vacío si es apto.', type: 'array', items: new OA\Items(type: 'string', enum: ['proveedor_no_aprobado', 'operador_no_aprobado', 'dron_no_aprobado', 'documentos_operador_incompletos', 'sin_dron', 'sin_equipo', 'fuera_de_vigencia']), example: ['dron_no_aprobado']),
        ], type: 'object', nullable: true),
        new OA\Property(property: 'edicion', description: 'Qué puede cambiar la cuenta con `PATCH /api/cuenta/mis-datos`, por campo del contrato: `editable` y, si no lo es, `motivo` en español listo para mostrar (`null` si es editable). `requiere_password` (solo en `correo_respaldo`) es siempre `false`: las cuentas de las apps no tienen contraseña (ADR 0082) y el campo se conserva por las apps ya instaladas. Los nombres se editan libres hasta que un administrador aprueba la cuenta (ADR 0093); después van por `POST /api/cuenta/datos/solicitudes`. `empresa` (ADR 0096, punto 3) la edita el cliente y el proveedor titular siempre, sin depender de la aprobación; un operador de una empresa no tiene una propia que editar.', properties: [
            new OA\Property(property: 'nombres', ref: '#/components/schemas/CampoEditable'),
            new OA\Property(property: 'apellidos', ref: '#/components/schemas/CampoEditable'),
            new OA\Property(property: 'correo_respaldo', description: 'Editable siempre, sin contraseña.', properties: [
                new OA\Property(property: 'editable', type: 'boolean', example: true),
                new OA\Property(property: 'motivo', type: 'string', nullable: true, example: null),
                new OA\Property(property: 'requiere_password', description: 'Siempre `false` (ADR 0082); se conserva por compatibilidad.', type: 'boolean', example: false),
            ], type: 'object'),
            new OA\Property(property: 'empresa', ref: '#/components/schemas/CampoEditable'),
            new OA\Property(property: 'documento_identidad', ref: '#/components/schemas/CampoEditable'),
            new OA\Property(property: 'username', ref: '#/components/schemas/CampoEditable'),
            new OA\Property(property: 'telefono', ref: '#/components/schemas/CampoEditable'),
        ], type: 'object'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CampoEditable',
    title: 'Campo editable',
    description: 'Si un dato propio se puede editar y, si no, por qué.',
    required: ['editable', 'motivo'],
    properties: [
        new OA\Property(property: 'editable', type: 'boolean', example: false),
        new OA\Property(property: 'motivo', description: 'Texto en español listo para mostrar; `null` si es editable.', type: 'string', nullable: true, example: 'Tu nombre ya fue verificado con tu documento. Para corregirlo, escribe a soporte.'),
    ],
    type: 'object',
)]
final class MisDatosController
{
    public function __construct(
        private readonly ConsultarMisDatos $misDatos,
        private readonly EditarMisDatos $editar,
    ) {}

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

    #[OA\Patch(
        path: '/api/cuenta/mis-datos',
        operationId: 'editarMisDatos',
        description: 'Actualización parcial de los datos propios: solo cambia lo que se envía. `nombres` y `apellidos` se editan mientras la identidad no esté verificada (cuenta aprobada por un administrador o verificada por la oficina); después responden `422 identidad_verificada`. `correo_respaldo` se edita siempre y no pide contraseña: las cuentas de las apps no tienen (ADR 0082) y la sesión del dispositivo, abierta con el celular verificado, es la autenticación; el correo debe ser válido y no estar en otra cuenta del mismo tipo. Al cambiarlo, el correo anterior recibe un aviso y el nuevo queda sin verificar (se verifica con `POST /api/cuenta/correo/verificacion`); si el correo era el único contacto verificado responde `422 ultimo_contacto_verificado` (ADR 0087, paso 4). `empresa` (ADR 0096, punto 3) es opcional, nula o hasta 150 caracteres, y la edita el cliente y el proveedor titular en cualquier estado; un operador de una empresa no tiene una propia y responde `422 no_editable`. Se escribe por los contratos de `Solicitudes` o `Proveedores` según el tipo de cuenta, nunca por un modelo ajeno (ADR 0003). Enviar documento, usuario, teléfono, tipo de cuenta o estado de aprobación responde `422` con el motivo de cada campo. Vale para cuentas de cliente y de proveedor (la persona de la cuenta y, en `empresa`, su dato de referencia opcional). Responde lo mismo que `GET /api/cuenta/mis-datos`, ya actualizado. Límite: 10 por minuto.',
        summary: 'Editar mis datos',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'nombres', type: 'string', maxLength: 80, example: 'Camila Andrea'),
            new OA\Property(property: 'apellidos', type: 'string', maxLength: 80, example: 'Rojas Pinto'),
            new OA\Property(property: 'correo_respaldo', type: 'string', format: 'email', example: 'camila.nuevo@example.com'),
            new OA\Property(property: 'empresa', description: 'Dato de referencia opcional (ADR 0096, punto 3); no exige una organización formal. Envía `null` para borrarla.', type: 'string', maxLength: 150, nullable: true, example: 'Agropecuaria Los Andes'),
            new OA\Property(property: 'password', description: 'Obsoleto: ya no se exige ni se comprueba (ADR 0082). Se acepta y se ignora por las apps ya instaladas.', type: 'string', format: 'password', deprecated: true, nullable: true),
        ], type: 'object')),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'Los datos de la cuenta, ya actualizados.', content: new OA\JsonContent(required: ['datos'], properties: [new OA\Property(property: 'datos', ref: '#/components/schemas/MisDatos')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: '`cuenta_en_eliminacion` o la cuenta no es de cliente ni de proveedor.'),
            new OA\Response(response: 422, description: 'Validación (`errors` por campo), `identidad_verificada` (nombre ya verificado), `ultimo_contacto_verificado` (cambiar el correo dejaría la cuenta sin contacto verificado), `no_editable` (p. ej. `empresa` enviada por un operador de una empresa), `correo_en_uso` (otra cuenta del mismo tipo tomó el correo mientras se guardaba) o un campo no editable. Nombres y apellidos se editan libres hasta la aprobación (ADR 0093); `edicion_agotada` ya no se responde.', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Tu nombre ya fue verificado con tu documento. Para corregirlo, escribe a soporte.'),
                new OA\Property(property: 'codigo', type: 'string', enum: ['identidad_verificada', 'correo_en_uso', 'ultimo_contacto_verificado', 'no_editable', 'edicion_agotada'], example: 'identidad_verificada'),
                new OA\Property(property: 'errors', description: 'Solo en la validación de forma: mensajes por campo.', type: 'object', nullable: true),
            ], type: 'object')),
            new OA\Response(response: 429, description: 'Más de 10 ediciones por minuto.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
        ],
    )]
    public function update(EditarMisDatosRequest $request): JsonResponse
    {
        /** @var SecUser $cuenta */
        $cuenta = $request->user('sanctum');

        try {
            $datos = $this->editar->ejecutar($cuenta, $request->safe()->only(['nombres', 'apellidos', 'correo_respaldo', 'empresa']));
        } catch (EdicionDeDatosNoPermitida $falla) {
            return response()->json(['message' => $falla->getMessage(), 'codigo' => $falla->codigo, 'errors' => [$falla->campo => [$falla->getMessage()]]], 422);
        }

        abort_if($datos === null, 403, __('aprobacion.errores.sin_permiso'));

        return response()->json(['datos' => $datos]);
    }
}
