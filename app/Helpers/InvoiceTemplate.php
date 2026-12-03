<?php

function buat_template_invoice(array $pesanan): string
{
    $nama = htmlspecialchars(
        $pesanan['nama_pelanggan'],
        ENT_QUOTES,
        'UTF-8'
    );
    $sapaan = $nama === '' ? 'Halo!' : "Halo, {$nama}!";

    $nomor = htmlspecialchars(
        $pesanan['nomor'],
        ENT_QUOTES,
        'UTF-8'
    );

    $meja = htmlspecialchars(
        (string) $pesanan['no_meja'],
        ENT_QUOTES,
        'UTF-8'
    );

    $itemsHtml = '';

    foreach ($pesanan['items'] as $item) {
        $namaMenu = htmlspecialchars(
            $item['nama_menu'],
            ENT_QUOTES,
            'UTF-8'
        );

        $jumlah = (int) $item['jumlah'];

        $harga = number_format(
            $item['harga'],
            0,
            ',',
            '.'
        );

        $subtotalItem = number_format(
            $item['subtotal'],
            0,
            ',',
            '.'
        );

        $catatan = htmlspecialchars(
            $item['catatan'] ?? '',
            ENT_QUOTES,
            'UTF-8'
        );

        $itemsHtml .= "
            <tr>
                <td style='padding:16px 10px;border-bottom:1px solid #F5E6D3;color:#2E1F1A;font-size:14px'>
                    <strong>{$namaMenu}</strong>
                    " . (!empty($catatan) ? "<br><span style='font-size:12px;color:#9CA3AF'>{$catatan}</span>" : "") . "
                </td>
                <td style='padding:16px 8px;text-align:center;border-bottom:1px solid #F5E6D3;color:#9CA3AF;font-size:14px'>
                    {$jumlah}
                </td>
                <td style='padding:16px 10px;text-align:right;border-bottom:1px solid #F5E6D3;color:#6F4E37;font-size:14px'>
                    Rp {$harga}
                </td>
                <td style='padding:16px 10px;text-align:right;border-bottom:1px solid #F5E6D3;color:#2E1F1A;font-size:14px'>
                    Rp {$subtotalItem}
                </td>
            </tr>
        ";
    }

    $subtotal = number_format(
        $pesanan['subtotal'],
        0,
        ',',
        '.'
    );

    $pajak = number_format(
        $pesanan['pajak'],
        0,
        ',',
        '.'
    );

    $total = number_format(
        $pesanan['total_harga'],
        0,
        ',',
        '.'
    );

    return "
    <!DOCTYPE html>
    <html lang='id'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Invoice Quick Brew</title>
    </head>

    <body style='margin:0;padding:0;background-color:#FFFFFF;font-family:Arial,Helvetica,sans-serif;color:#2E1F1A'>

        <table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0' style='background-color:#FFFFFF;padding:30px 12px'>
            <tr>
                <td align='center'>

                    <table role='presentation' width='600' cellpadding='0' cellspacing='0' border='0' style='max-width:600px;width:100%;background:#FFFFFF;border:1px solid #F5E6D3;border-radius:12px;overflow:hidden'>

                        <!-- Header -->
                        <tr>
                            <td align='center' style='background-color:#FFFFFF;padding:35px 25px 25px;border-bottom:1px solid #F5E6D3'>

                                <img
                                    src='cid:quickbrew_logo'
                                    alt='Quick Brew'
                                    width='120'
                                    style='display:block;width:120px;max-width:100%;height:auto;margin:0 auto 20px'
                                >

                                <p style='margin:0;color:#D2A679;font-size:11px;letter-spacing:3px;text-transform:uppercase'>
                                    Scan · Order · Enjoy
                                </p>

                                <h1 style='margin:18px 0 8px;color:#6F4E37;font-size:26px;font-weight:bold'>
                                    Thank You for Your Order
                                </h1>

                                <p style='margin:0;color:#6F4E37;font-size:14px;line-height:1.6'>
                                    A little coffee moment, made just for you.
                                </p>

                            </td>
                        </tr>

                        <!-- Intro -->
                        <tr>
                            <td style='padding:30px 30px 20px'>

                                <p style='margin:0 0 8px;color:#6F4E37;font-size:12px;letter-spacing:1.5px;text-transform:uppercase'>
                                    Payment Confirmation
                                </p>

                                <h2 style='margin:0 0 15px;color:#2E1F1A;font-size:22px;font-weight:600'>
                                    {$sapaan}
                                </h2>

                                <p style='margin:0;color:#6F4E37;font-size:14px;line-height:1.8'>
                                    Pembayaran pesanan Anda telah berhasil. Berikut adalah rincian pesanan yang dapat Anda simpan sebagai bukti transaksi.
                                </p>

                            </td>
                        </tr>

                        <!-- Order Info -->
                        <tr>
                            <td style='padding:10px 30px 25px'>

                                <table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0' style='background:#FDF8F3;border:1px solid #F5E6D3;border-radius:8px'>
                                    <tr>
                                        <td style='padding:18px 20px'>

                                            <table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0'>
                                                <tr>
                                                    <td style='padding-bottom:14px'>
                                                        <span style='font-size:11px;color:#6F4E37;letter-spacing:1px;text-transform:uppercase'>Nomor Pesanan</span>
                                                        <br>
                                                        <strong style='display:inline-block;margin-top:5px;color:#6F4E37;font-size:16px'>{$nomor}</strong>
                                                    </td>

                                                    <td align='right' style='padding-bottom:14px'>
                                                        <span style='font-size:11px;color:#6F4E37;letter-spacing:1px;text-transform:uppercase'>Meja</span>
                                                        <br>
                                                        <strong style='display:inline-block;margin-top:5px;color:#2E1F1A;font-size:16px'>{$meja}</strong>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td colspan='2' style='border-top:1px solid #F5E6D3;padding-top:14px'>

                                                        <table role='presentation' cellpadding='0' cellspacing='0' border='0'>
                                                            <tr>
                                                                <td style='padding-right:10px'>
                                                                    <span style='display:inline-block;background:#DCFCE7;color:#16A34A;padding:7px 14px;border-radius:20px;font-size:11px;font-weight:bold;letter-spacing:1px'>
                                                                        PAYMENT SUCCESSFUL
                                                                    </span>
                                                                </td>
                                                            </tr>
                                                        </table>

                                                    </td>
                                                </tr>
                                            </table>

                                        </td>
                                    </tr>
                                </table>

                            </td>
                        </tr>

                        <!-- Order Details -->
                        <tr>
                            <td style='padding:0 30px'>

                                <h3 style='margin:0 0 15px;color:#2E1F1A;font-size:17px;font-weight:600'>
                                    Rincian Pesanan
                                </h3>

                                <table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0' style='border-collapse:collapse'>

                                    <thead>
                                        <tr style='background:#F5E6D3'>
                                            <th style='padding:12px 10px;text-align:left;color:#6F4E37;font-size:12px;font-weight:bold'>Menu</th>
                                            <th style='padding:12px 8px;text-align:center;color:#6F4E37;font-size:12px;font-weight:bold'>Qty</th>
                                            <th style='padding:12px 10px;text-align:right;color:#6F4E37;font-size:12px;font-weight:bold'>Harga</th>
                                            <th style='padding:12px 10px;text-align:right;color:#6F4E37;font-size:12px;font-weight:bold'>Subtotal</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {$itemsHtml}
                                    </tbody>

                                </table>

                            </td>
                        </tr>

                        <!-- Summary -->
                        <tr>
                            <td style='padding:25px 30px 10px'>

                                <table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0'>
                                    <tr>
                                        <td style='padding:8px 12px;color:#2E1F1A;font-size:14px'>Subtotal</td>
                                        <td align='right' style='padding:8px 12px;color:#2E1F1A;font-size:14px'>Rp {$subtotal}</td>
                                    </tr>

                                    <tr>
                                        <td style='padding:8px 12px 16px;color:#2E1F1A;font-size:14px'>Pajak</td>
                                        <td align='right' style='padding:8px 12px 16px;color:#2E1F1A;font-size:14px'>Rp {$pajak}</td>
                                    </tr>

                                    <tr style='background-color:#F5E6D3'>
                                        <td style='padding:14px 12px;color:#2E1F1A;font-size:16px;font-weight:bold'>Total Pembayaran</td>
                                        <td align='right' style='padding:14px 12px;color:#2E1F1A;font-size:20px;font-weight:bold'>Rp {$total}</td>
                                    </tr>
                                </table>

                            </td>
                        </tr>

                        <!-- Note -->
                        <tr>
                            <td style='padding:25px 30px 35px'>

                                <table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0' style='background:#FDF8F3;border-left:3px solid #D2A679'>
                                    <tr>
                                        <td style='padding:16px 18px'>
                                            <p style='margin:0;color:#6F4E37;font-size:13px;line-height:1.8'>
                                                Simpan email ini sebagai bukti pembayaran Anda. Terima kasih telah memilih Quick Brew untuk menemani momen Anda.
                                            </p>
                                        </td>
                                    </tr>
                                </table>

                            </td>
                        </tr>

                        <!-- Footer -->
                        <tr>
                            <td align='center' style='background-color:#FFFFFF;padding:25px 20px;border-top:1px solid #F5E6D3'>

                                <p style='margin:0 0 8px;color:#6F4E37;font-size:13px;font-weight:bold;letter-spacing:1px'>
                                    QUICK BREW
                                </p>

                                <p style='margin:0;color:#6F4E37;font-size:12px;line-height:1.8'>
                                    Scan, Order, Enjoy.<br>
                                    Thank you for being part of our coffee moment.
                                </p>

                            </td>
                        </tr>

                    </table>

                </td>
            </tr>
        </table>

    </body>
    </html>
    ";
}
