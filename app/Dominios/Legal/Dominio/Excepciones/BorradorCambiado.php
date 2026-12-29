<?php

namespace App\Dominios\Legal\Dominio\Excepciones;

use RuntimeException;

/** El borrador ya no es el que se abrió: otra pestaña o persona lo guardó o publicó. */
final class BorradorCambiado extends RuntimeException {}
