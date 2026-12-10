<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroDuplicado;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\ProveedorResource;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Registro público de proveedores (ADR 0032, punto 1; especificación §10.2).
 * Adaptador delgado (ADR 0008): la regla vive en {@see RegistrarProveedor}.
 */
#[OA\Tag(
    name: 'Proveedores',
    description: 'Registro, personal, documentos y reenvío a revisión de proveedores del marketplace (ADR 0028, 0032).',
)]
final class RegistroProveedorController
{
    public function __construct(private readonly RegistrarProveedor $registrar) {}

    #[OA\Post(
        path: '/api/proveedores/registro',
        operationId: 'registrarProveedor',
        description: 'Alta pública de un proveedor independiente o tercero. Crea la cuenta (rol `proveedor`, más `operador` si es '
            .'independiente) y deja al proveedor `pendiente`: nadie opera sin aprobación de un administrador. El '
            .'independiente es su propio operador; no se pide licencia de conducir. No devuelve token: la persona ingresa luego por '
            .'`POST /api/auth/token`. Limita los intentos por IP: superado el límite responde 429. Exige el correo de respaldo, la '
            .'declaración de mayoría de edad y las versiones de los términos y la privacidad que la app mostró (las vigentes salen de '
            .'`GET /api/legal/vigentes`); guarda en la cuenta la constancia de la aceptación y de la declaración.',
        summary: 'Registro público de un proveedor',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['tipo', 'nombre', 'username', 'email', 'password', 'telefono', 'razon_social', 'documento_fiscal', 'nombres', 'apellidos', 'documento_identidad', 'fecha_nacimiento', 'mayor_de_edad', 'acepta_terminos_version', 'acepta_privacidad_version'],
                properties: [
                    new OA\Property(property: 'tipo', type: 'string', enum: ['independiente', 'tercero'], example: 'independiente'),
                    new OA\Property(property: 'nombre', description: 'Nombre del titular.', type: 'string', example: 'Carlos Mamani Quispe'),
                    new OA\Property(property: 'username', description: 'Login (nunca un correo): letras, números, punto, guion.', type: 'string', example: 'carlos.mamani'),
                    new OA\Property(property: 'email', description: 'Correo de respaldo, obligatorio: ahí llega el código para recuperar el acceso o cambiar el teléfono. Único entre las cuentas de proveedor.', type: 'string', format: 'email', example: 'carlos.mamani@correo.bo'),
                    new OA\Property(property: 'password', description: 'Mínimo 4 caracteres, sin otras reglas.', type: 'string', format: 'password'),
                    new OA\Property(property: 'telefono', description: 'Teléfono de la cuenta: un celular de Bolivia de 8 dígitos o un número con su código de país. Se guarda en E.164 y es único entre las cuentas de proveedor.', type: 'string', example: '+591 70012345'),
                    new OA\Property(property: 'razon_social', type: 'string', example: 'Mamani Agroservicios'),
                    new OA\Property(property: 'nombres', description: 'Datos de la persona (operador o titular); el administrador los revisa al aprobar.', type: 'string', example: 'Carlos'),
                    new OA\Property(property: 'apellidos', type: 'string', example: 'Mamani Quispe'),
                    new OA\Property(property: 'documento_tipo', description: 'Tipo del documento de la persona (por defecto `ci`).', type: 'string', enum: ['ci', 'pasaporte', 'licencia_conducir'], example: 'ci', nullable: true),
                    new OA\Property(property: 'documento_numero', description: 'Número del documento. Es el nombre nuevo de `documento_identidad`: si llegan los dos, manda este. La persona es única por tipo y número normalizado (mayúsculas, sin espacios ni puntos).', type: 'string', example: '7845123 SC', nullable: true),
                    new OA\Property(property: 'documento_identidad', description: 'Número del documento (nombre histórico de `documento_numero`; obligatorio si no se envía `documento_numero`).', type: 'string', example: '7845123 SC', nullable: true),
                    new OA\Property(property: 'fecha_nacimiento', type: 'string', format: 'date', example: '1988-04-12'),
                    new OA\Property(property: 'documento_fiscal', description: 'NIT o documento de identidad.', type: 'string', example: '4521897012'),
                    new OA\Property(property: 'mayor_de_edad', description: 'Declaración «Soy mayor de 18 años»: debe ser `true`. Se guarda la fecha y hora de la declaración.', type: 'boolean', example: true),
                    new OA\Property(property: 'acepta_terminos_version', description: 'Versión de los términos que la app mostró y la persona aceptó; debe ser la vigente (`GET /api/legal/vigentes`).', type: 'string', example: '2026-2'),
                    new OA\Property(property: 'acepta_privacidad_version', description: 'Versión de la política de privacidad que la app mostró y la persona aceptó; debe ser la vigente.', type: 'string', example: '2026-2'),
                    new OA\Property(property: 'token_de_verificacion', description: 'Token que entregó `GET /api/registro/telefono/{verificacion_id}` al verificar el teléfono por WhatsApp (un solo uso, vence en 30 minutos). El teléfono de la cuenta sale del token y se ignora `telefono`; la cuenta nace con el teléfono verificado. Obligatorio si el servidor tiene `VERIFICACION_TELEFONO_OBLIGATORIA` en verdadero (sin él: `422 verificacion_de_telefono_requerida`); mientras sea falso, sin token la cuenta se crea sin verificar, como antes. Token inválido, vencido o usado: `422 token_de_verificacion_invalido`.', type: 'string', nullable: true),
                    new OA\Property(property: 'uuid_dispositivo', description: 'Identificador del dispositivo (el mismo de `POST /api/auth/token`), opcional: se guarda con la aceptación.', type: 'string', format: 'uuid', nullable: true),
                ],
                type: 'object',
            ),
        ),
        tags: ['Proveedores'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'Proveedor creado en estado `pendiente`.',
                content: new OA\JsonContent(
                    required: ['proveedor'],
                    properties: [new OA\Property(property: 'proveedor', ref: '#/components/schemas/Proveedor')],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 409, description: 'Ese teléfono o esa persona (documento) ya tiene una cuenta de proveedor: `codigo: cuenta_ya_registrada`. No crea nada ni dice cuál de los dos datos chocó; la persona inicia sesión o recupera su acceso.', content: new OA\JsonContent(ref: '#/components/schemas/CuentaYaRegistrada')),
            new OA\Response(response: 422, description: 'Datos inválidos (falta el correo, la declaración de mayoría de edad o una versión aceptada) o login, correo o documento ya registrados. Si una versión aceptada no es la vigente: `codigo: version_legal_desactualizada`, con las vigentes, para que la app recargue los textos. Con `codigo: verificacion_de_telefono_requerida` o `token_de_verificacion_invalido`, la app vuelve a verificar el teléfono (ADR 0071).', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: '#/components/schemas/ErrorValidacion'), new OA\Schema(ref: '#/components/schemas/VersionLegalDesactualizada')])),
            new OA\Response(response: 429, description: 'Demasiados registros desde la misma IP, o demasiados `409` seguidos para esa IP, ese teléfono o ese documento; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar, según la ventana real del límite (cupo por hora o día, intervalo entre códigos, bloqueo del login o frecuencia por IP).', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
        ],
    )]
    public function store(RegistrarProveedorRequest $request): JsonResponse
    {
        try {
            $datos = $request->validated();
            $proveedor = $this->registrar->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Proveedor));
        } catch (CuentaYaRegistrada $excepcion) {
            return response()->json($excepcion->cuerpo(), 409);
        } catch (VersionLegalDesactualizada|TokenDeVerificacionInvalido $excepcion) {
            return response()->json($excepcion->cuerpo(), 422);
        } catch (CuentaDuplicada|RegistroDuplicado $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['proveedor' => new ProveedorResource($proveedor)], 201);
    }
}
