<?php

namespace App\Services\Pointages\Synchronisation;

use RuntimeException;

/**
 * La source de pointages est injoignable, refuse les identifiants ou répond autrement que prévu. Le message est
 * écrit pour être lu tel quel par ceux qui suivent la synchronisation.
 */
class ErreurPointeuse extends RuntimeException {}
