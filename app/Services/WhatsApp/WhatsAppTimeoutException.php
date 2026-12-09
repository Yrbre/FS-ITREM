<?php

namespace App\Services\WhatsApp;

use RuntimeException;

/** Request sudah sampai server tapi respons tidak datang: pesan mungkin terkirim, jadi jangan retry otomatis. */
class WhatsAppTimeoutException extends RuntimeException {}
