<?php

final class UTSForm
{
    public static function actions(array $actions): array
    {
        $buttons = [];
        $labels = [];
        foreach ($actions as $action) {
            if ($action['type'] === 'Button') {
                $buttons[] = $action;
            } else {
                $labels[] = $action;
            }
        }
        $buttons[] = [
            'type' => 'Button',
            'caption' => '📖 GitHub-Dokumentation',
            'link' => true,
            'onClick' => 'echo "https://github.com/MCVnet/Symcon_Unifi-Tool-Suite/blob/main/README.md";'
        ];
        $labels[] = ['type' => 'RowLayout', 'items' => $buttons];
        $labels[] = ['type' => 'Label', 'caption' => 'Autor: Matthias Vogel'];
        return $labels;
    }
}
