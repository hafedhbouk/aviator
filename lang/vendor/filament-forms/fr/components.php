<?php

// Clés absentes de la traduction française livrée par Filament 5 (lot L14 de la phase 4),
// fusionnées par Laravel avec celles du paquet. Parité testée : tests/Feature/Setup/FilamentTranslationTest.php.

return [
    'builder' => [
        'actions' => [
            'edit' => [
                'modal' => ['actions' => ['save' => ['label' => 'Enregistrer les modifications']]],
            ],
        ],
        'reordering' => [
            'item' => 'Bloc',
            'position' => ':label, position :position sur :count',
            'moved' => ':label déplacé en position :position sur :count',
        ],
        'block_picker' => [
            'no_search_results_message' => 'Aucun bloc ne correspond à votre recherche.',
            'search_prompt' => 'Rechercher un bloc',
        ],
    ],
    'checkbox_list' => [
        'required_description' => 'Sélectionnez au moins une option.',
    ],
    'color_picker' => [
        'panel_label' => 'Sélecteur de couleur',
    ],
    'date_time_picker' => [
        'month_select' => [
            'label' => 'Mois',
        ],
        'year_input' => [
            'label' => 'Année',
        ],
        'hour_input' => [
            'label' => 'Heure',
        ],
        'minute_input' => [
            'label' => 'Minute',
        ],
        'second_input' => [
            'label' => 'Seconde',
        ],
    ],
    'file_upload' => [
        'placeholder' => 'Aucun fichier déposé',
        'actions' => [
            'download' => [
                'label' => 'Télécharger',
            ],
            'open' => [
                'label' => 'Ouvrir dans un nouvel onglet',
            ],
        ],
        'editor' => [
            'actions' => ['save' => ['label' => 'Enregistrer']],
            'label' => 'Éditeur d\'image',
        ],
    ],
    'key_value' => [
        'actions' => [
            'move_down' => [
                'label' => 'Descendre',
            ],
            'move_up' => [
                'label' => 'Monter',
            ],
        ],
        'columns' => [
            'actions' => [
                'label' => 'Actions',
            ],
            'reorder' => [
                'label' => 'Réordonner',
            ],
        ],
        'reordering' => [
            'row' => 'Ligne',
            'position' => ':label, position :position sur :count',
            'moved' => ':label déplacé en position :position sur :count',
        ],
    ],
    'repeater' => [
        'reordering' => [
            'item' => 'Élément',
            'position' => ':label, position :position sur :count',
            'moved' => ':label déplacé en position :position sur :count',
        ],
        'columns' => [
            'actions' => [
                'label' => 'Actions',
            ],
            'reorder' => [
                'label' => 'Réordonner',
            ],
        ],
    ],
    'rich_editor' => [
        'actions' => [
            'close_panel' => [
                'label' => 'Fermer le panneau',
            ],
            'custom_block' => [
                'modal' => ['actions' => ['save' => ['label' => 'Enregistrer']]],
            ],
        ],
        'mentions' => [
            'search_prompt' => 'Commencez à taper pour rechercher',
            'searching_message' => 'Recherche en cours…',
        ],
        'custom_blocks' => [
            'actions' => [
                'delete' => [
                    'label' => 'Supprimer le bloc',
                ],
                'edit' => [
                    'label' => 'Modifier le bloc',
                ],
            ],
            'no_search_results_message' => 'Aucun bloc ne correspond à votre recherche.',
            'search_label' => 'Rechercher un bloc',
            'search_prompt' => 'Rechercher un bloc',
        ],
        'toolbar' => [
            'label' => 'Barre d\'outils de l\'éditeur',
        ],
        'uploading_file_message' => 'Envoi du fichier…',
    ],
    'select' => [
        'actions' => [
            'clear' => [
                'label' => 'Effacer la sélection',
            ],
            'edit_option' => [
                'modal' => ['actions' => ['save' => ['label' => 'Enregistrer']]],
            ],
            'remove_option' => [
                'label' => 'Retirer :label',
            ],
        ],
        'loading_message' => 'Chargement…',
        'searching_message' => 'Recherche en cours…',
        'search_prompt' => 'Commencez à taper pour rechercher',
        'error_message' => 'Les options n\'ont pas pu être chargées. Réessayez.',
        'required_description' => 'Sélectionnez une option.',
        'search_label' => 'Rechercher',
    ],
    'tags_input' => [
        'tag_added' => 'Ajouté : :tag',
        'tag_removed' => 'Retiré : :tag',
    ],
    'toggle_buttons' => [
        'required_description' => 'Sélectionnez au moins une option.',
    ],
];
