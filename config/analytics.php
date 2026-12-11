<?php

return [
    'modules' => [

        // 1. DOKÜMAN YÖNETİMİ MODÜLÜ
        'documents' => [
            'label'       => 'Doküman Yönetimi',
            'model'       => \App\Models\Document::class,
            'date_column' => 'created_at',
            'groupings'   => [
                'status' => [
                    'label' => 'Statüye Göre',
                    'col'   => 'status',
                ],
                'type' => [
                    'label'       => 'Belge Tipine Göre',
                    'col'         => 'document_type_id',
                    'relation'    => 'documentType',
                    'display_col' => 'name',
                ],
                'department' => [
                    'label'       => 'Departmana Göre',
                    'col'         => 'related_department_id',
                    'relation'    => 'relatedDepartment',
                    'display_col' => 'name',
                    'limit'       => 15,
                ],
                'folder' => [
                    'label'       => 'Klasöre Göre (İlk 15)',
                    'col'         => 'folder_id',
                    'relation'    => 'folder',
                    'display_col' => 'name',
                    'limit'       => 15,
                ],
                'privacy' => [
                    'label' => 'Gizlilik Seviyesine Göre',
                    'col'   => 'privacy_level',
                ],
                'monthly' => [
                    'label' => 'Aylık Yükleme Trendi',
                    'col'   => 'created_at',
                    'mode'  => 'monthly',
                ],
                'user' => [
                    'label'       => 'Yükleyen Personele Göre (İlk 10)',
                    'col'         => 'id',
                    'relation'    => 'currentVersion.createdBy',
                    'display_col' => 'name',
                ],
            ],
        ],

        // 2. GÖREV VE SÜREÇLER MODÜLÜ
        'tasks' => [
            'label'       => 'Süreç ve Görevler',
            'model'       => \App\Models\Task::class,
            'date_column' => 'created_at',
            'groupings'   => [
                'status' => [
                    'label' => 'Süreç Durumuna Göre',
                    'col'   => 'status',
                ],
                'template' => [
                    'label'       => 'Süreç Şablonuna Göre',
                    'col'         => 'process_template_id',
                    'relation'    => 'template',
                    'display_col' => 'name',
                ],
                'creator' => [
                    'label'       => 'Başlatan Personele Göre (İlk 10)',
                    'col'         => 'creator_id',
                    'relation'    => 'creator',
                    'display_col' => 'name',
                    'limit'       => 10,
                ],
                'monthly' => [
                    'label' => 'Aylık Süreç Trendi',
                    'col'   => 'created_at',
                    'mode'  => 'monthly',
                ],
            ],
        ],

    ],
];
