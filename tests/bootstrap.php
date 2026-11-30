<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Im Debug-Betrieb sollen Konsole und Webserver gegenseitig in angelegte Verzeichnisse schreiben dürfen.
if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
