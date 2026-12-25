<?php

return [
    /*
     * Alamat proxy (dipisah koma, boleh CIDR) yang boleh meneruskan IP pengunjung, misalnya Cloudflare.
     * Kosong berarti tidak ada proxy yang dipercaya. Jangan pakai "*": pengunjung bisa memalsukan IP
     * untuk menghindari pembatasan percobaan bila server dapat dihubungi langsung.
     */
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
