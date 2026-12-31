<?php

return [
    /*
    | Berkas yang masih "Dalam Proses" dianggap tertahan bila tanggal tahap terakhirnya
    | sudah lebih lama dari jumlah hari ini. Ubah lewat SPP_BATAS_TERTAHAN_HARI di .env.
    */
    'batas_tertahan_hari' => (int) env('SPP_BATAS_TERTAHAN_HARI', 3),
    'pdf_max_mb' => max(1, (int) env('SPP_PDF_MAX_MB', 500)),
    'pdf_chunk_kb' => min(8192, max(128, (int) env('SPP_PDF_CHUNK_KB', 1024))),
];
