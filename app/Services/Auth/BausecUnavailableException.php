<?php

namespace App\Services\Auth;

use RuntimeException;

/** Bausec tidak bisa dihubungi, timeout, 5xx, atau membalas 2xx tanpa data user. */
class BausecUnavailableException extends RuntimeException {}
