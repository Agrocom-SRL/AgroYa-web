<?php

namespace App\Dominios\Flota\Contratos;

use RuntimeException;

/** La foto no se pudo aprobar ni rechazar (falta el motivo del rechazo o la foto ya no existe). El mensaje es para la persona. */
final class FotoDeDronNoRevisada extends RuntimeException {}
