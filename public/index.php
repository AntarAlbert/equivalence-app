<?php

declare(strict_types=1);

use App\Kernel;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static function (array $context): Kernel {
    $env = (string) ($context['APP_ENV'] ?? 'prod');
    $debug = $env !== 'prod' && (bool) ($context['APP_DEBUG'] ?? false);

    return new Kernel($env, $debug);
};
