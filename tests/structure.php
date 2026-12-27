<?php

require_once __DIR__.'/../libs/Bus.php';

function metadata(string $path): array
{
    return json_decode(file_get_contents(__DIR__.'/../'.$path), true, 512, JSON_THROW_ON_ERROR);
}

$library = metadata('library.json');
$controller = metadata('Controller/module.json');
$ids = [$library['id']];
$prefixes = [];
if ($controller['id'] !== UTSBus::CONTROLLER || $controller['type'] !== 2 ||
    $controller['implemented'] !== [UTSBus::REQUEST] || count($controller['childRequirements']) !== 1) {
    throw new Exception('Controller-Schnittstelle prüfen');
}
foreach (glob(__DIR__.'/../*/module.json') as $file) {
    $module = metadata(basename(dirname($file)).'/module.json');
    if (in_array($module['id'], $ids, true) || in_array($module['prefix'], $prefixes, true)) {
        throw new Exception('Doppelte GUID oder doppeltes Präfix');
    }
    $ids[] = $module['id'];
    $prefixes[] = $module['prefix'];
    if ($module['id'] !== $controller['id'] && ($module['type'] !== 3 ||
        $module['parentRequirements'] !== $controller['implemented'] ||
        $module['implemented'] !== $controller['childRequirements'])) {
        throw new Exception('Schnittstellen prüfen bei '.$module['name']);
    }
}
if (count($prefixes) !== 8) {
    throw new Exception('Unvollständige Modulsammlung');
}
foreach (glob(__DIR__.'/../*/*.php') as $file) {
    if (basename(dirname($file)) === 'tests') {
        continue;
    }
    foreach (token_get_all(file_get_contents($file), TOKEN_PARSE) as $token) {
        if (is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), ['ips_logmessage','ips_createcategory'], true)) {
            throw new Exception('Unzulässiger Aufruf in '.$file);
        }
    }
}
echo "Struktur, Schnittstellen und Präfixe OK\n";
