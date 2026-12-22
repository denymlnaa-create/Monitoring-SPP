<?php

return [
    /*
    | Berkas yang masih "Dalam Proses" dianggap tertahan bila tanggal tahap terakhirnya
    | sudah lebih lama dari jumlah hari ini. Ubah lewat SPP_BATAS_TERTAHAN_HARI di .env.
    */
    'batas_tertahan_hari' => (int) env('SPP_BATAS_TERTAHAN_HARI', 3),
];
