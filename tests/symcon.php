<?php

require $argv[1].'/autoload.php';
IPS\Kernel::reset();
IPS\ModuleLoader::loadLibrary(__DIR__.'/../library.json');
foreach (glob(__DIR__.'/../*/module.json') as $file) {
    $meta = json_decode(file_get_contents($file), true);
    $instance = IPS_CreateInstance($meta['id']);
    if (isset(json_decode(IPS_GetConfiguration($instance), true)['Targets'])) {
        IPS_SetProperty($instance, 'Targets', json_encode([['Mac' => '02:00:00:00:00:01', 'Port' => 4]]));
    }
    IPS_ApplyChanges($instance);
    if ($meta['type'] === 3 && !IPS_GetInstance($instance)['ConnectionID']) {
        throw new Exception('Fehlender Controller');
    }
    json_decode(IPS_GetConfigurationForm($instance), true, 512, JSON_THROW_ON_ERROR);
    echo $meta['name']." OK\n";
}
