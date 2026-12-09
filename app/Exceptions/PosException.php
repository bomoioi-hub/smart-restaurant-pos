<?php

namespace App\Exceptions;

use RuntimeException;

/** Pelanggaran aturan bisnis POS yang pesannya aman ditampilkan ke kasir. */
class PosException extends RuntimeException {}
