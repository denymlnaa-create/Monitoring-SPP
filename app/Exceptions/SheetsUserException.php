<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Error Google Sheets yang pesannya ditulis untuk pengguna dan aman ditampilkan
 * (mis. "Data dengan NO SPP ... tidak ditemukan", "Spreadsheet tidak ditemukan").
 *
 * Error lain (balasan mentah Google API, path file, dll.) TIDAK ditampilkan ke pengguna:
 * pesannya hanya dicatat di log, lihat Controller::sheetsErrorResponse().
 */
class SheetsUserException extends RuntimeException {}
