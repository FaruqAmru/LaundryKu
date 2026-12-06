<?php

function normalisasi_nomor_wa($nomor)
{
    $angka = preg_replace('/\D+/', '', (string) $nomor);

    if (strpos($angka, '0') === 0) {
        $angka = '62' . substr($angka, 1);
    } elseif (strpos($angka, '8') === 0) {
        $angka = '62' . $angka;
    }

    return preg_match('/^62[0-9]{8,13}$/', $angka) ? $angka : '';
}

/** Format tampilan lokal Indonesia (08...) untuk halaman dan struk. */
function format_nomor_wa_lokal($nomor)
{
    $nomorNormal = normalisasi_nomor_wa($nomor);
    return $nomorNormal !== '' ? '0' . substr($nomorNormal, 2) : (string) $nomor;
}

function tautan_whatsapp($nomor, $pesan = '')
{
    $nomorNormal = normalisasi_nomor_wa($nomor);
    if ($nomorNormal === '') {
        return '';
    }

    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $mobile = preg_match('/Android|iPhone|iPad|iPod|Mobile/i', $userAgent) === 1;
    $url = $mobile
        ? 'https://wa.me/' . $nomorNormal
        : 'https://web.whatsapp.com/send?phone=' . $nomorNormal;
    if ($pesan !== '') {
        $url .= ($mobile ? '?' : '&') . 'text=' . rawurlencode($pesan);
    }

    return $url;
}

