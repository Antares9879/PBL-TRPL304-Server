<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * Admin mengubah akunnya sendiri secara terlarang → 422 (dirender renderer ValidationException yang sudah ada).
 * Subclass khusus agar UserService bisa membedakannya dari validasi biasa untuk audit result=failed.
 */
class AksiDiriSendiriDitolakException extends ValidationException {}
