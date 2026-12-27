<?php

final class UTSForm
{
    public static function footer(): array
    {
        return [
            'type' => 'RowLayout',
            'items' => [
                ['type' => 'Label', 'caption' => 'Autor: Matthias Vogel'],
                [
                    'type' => 'Button',
                    'caption' => '📖 GitHub-Dokumentation',
                    'link' => true,
                    'onClick' => 'echo "https://github.com/MCVnet/Symcon_Unifi-Tool-Suite/blob/main/README.md";'
                ]
            ]
        ];
    }
}
