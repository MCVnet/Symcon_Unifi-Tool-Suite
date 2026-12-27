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
    $form = json_decode(IPS_GetConfigurationForm($instance), true, 512, JSON_THROW_ON_ERROR);
    $author = array_pop($form['actions']);
    $row = array_pop($form['actions']);
    if ($author['type'] !== 'Label' || $row['type'] !== 'RowLayout' || count($row['items']) < 2
        || array_unique(array_column($row['items'], 'type')) !== ['Button']) {
        throw new Exception('Anordnung der Buttons und Autorenzeile prüfen');
    }
    $button = end($row['items']);
    if ($author['caption'] !== 'Autor: Matthias Vogel' || $button['type'] !== 'Button'
        || !$button['link'] || !str_contains($button['caption'], '📖')
        || $button['onClick'] !== 'echo "https://github.com/MCVnet/Symcon_Unifi-Tool-Suite/blob/main/README.md";') {
        throw new Exception('Fehler in der Fußzeile von '.$meta['name']);
    }
    if ($meta['name'] === 'UTS Presence') {
        if (count(IPS_GetChildrenIDs($instance)) !== 1) {
            throw new Exception('Zusätzliche Variablen in der einfachen Ansicht');
        }
        $original = IPS_GetObjectIDByIdent('M020000000001_Present', $instance);
        $manual = IPS_CreateVariable(0);
        IPS_SetParent($manual, $instance);
        IPS_SetIdent($manual, 'M020000000001_Custom');
        IPS_SetProperty($instance, 'Diagnostics', true);
        IPS_ApplyChanges($instance);
        $counter = IPS_GetObjectIDByIdent('ChangeCount', $instance);
        IPS_SetProperty($instance, 'Diagnostics', false);
        IPS_ApplyChanges($instance);
        if (!IPS_GetObject($counter)['ObjectIsHidden']) {
            throw new Exception('Diagnose nicht ausgeblendet');
        }
        IPS_SetProperty($instance, 'Targets', json_encode([['Mac'=>'02:00:00:00:00:02']]));
        IPS_ApplyChanges($instance);
        if (!IPS_VariableExists($manual) || IPS_VariableExists($original)) {
            throw new Exception('Eigentümerprüfung beim Gerätewechsel fehlgeschlagen');
        }
    }
    echo $meta['name']." OK\n";
}
