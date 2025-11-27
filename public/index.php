<?php

use App\Kernel;

// Augmenter les limites d'upload pour les documents (nécessaire pour le serveur PHP intégré)
ini_set('upload_max_filesize', '20M');
ini_set('post_max_size', '25M');
ini_set('max_execution_time', '300');
ini_set('max_input_time', '300');

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
