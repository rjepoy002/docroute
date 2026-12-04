<?php

return [
    'max_files' => (int) env('DOCUMENT_ATTACHMENT_MAX_FILES', 10),
    'max_file_kib' => (int) env('DOCUMENT_ATTACHMENT_MAX_FILE_KIB', 10240),
    'max_total_kib' => (int) env('DOCUMENT_ATTACHMENT_MAX_TOTAL_KIB', 51200),
    'mime_types' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'],
];
