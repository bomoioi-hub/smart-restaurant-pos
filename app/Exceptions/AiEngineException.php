<?php

namespace App\Exceptions;

use RuntimeException;

/** Kegagalan layanan AI. Tidak pernah memengaruhi transaksi kasir. */
class AiEngineException extends RuntimeException {}
