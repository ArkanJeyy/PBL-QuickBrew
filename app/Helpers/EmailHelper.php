<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/app/Helpers/InvoiceTemplate.php';

/**
 * Muat konfigurasi SMTP dari config/email.php bila ada, atau fallback ke variabel environment SMTP_*.
 *
 * @return array{host:string, port:int, username:string, password:string, from_email:string, from_name:string}|null
 */
function konfigurasi_email(): ?array
{
    $emailFile = APP_ROOT . '/config/email.php';
    if (is_file($emailFile)) {
        $cfg = require $emailFile;
        if (is_array($cfg)) {
            $host      = trim((string) ($cfg['host'] ?? ''));
            $username  = trim((string) ($cfg['username'] ?? ''));
            $password  = (string) ($cfg['password'] ?? '');
            $fromEmail = trim((string) ($cfg['from_email'] ?? $username));
            if ($host !== '' && $username !== '' && $password !== '' && $fromEmail !== '') {
                return [
                    'host'       => $host,
                    'port'       => (int) ($cfg['port'] ?? 587),
                    'username'   => $username,
                    'password'   => $password,
                    'from_email' => $fromEmail,
                    'from_name'  => trim((string) ($cfg['from_name'] ?? 'Quick Brew')) ?: 'Quick Brew',
                ];
            }
        }
    }

    if (!function_exists('env')) {
        return null;
    }

    $host      = trim((string) env('SMTP_HOST', ''));
    $username  = trim((string) env('SMTP_USER', ''));
    $password  = (string) env('SMTP_PASS', '');
    $fromEmail = trim((string) env('SMTP_FROM_EMAIL', $username));
    $fromName  = trim((string) env('SMTP_FROM_NAME', 'Quick Brew')) ?: 'Quick Brew';
    $port      = (int) env('SMTP_PORT', 587);

    if ($host === '' || $username === '' || $password === '' || $fromEmail === '') {
        return null;
    }

    return [
        'host'       => $host,
        'port'       => $port > 0 ? $port : 587,
        'username'   => $username,
        'password'   => $password,
        'from_email' => $fromEmail,
        'from_name'  => $fromName,
    ];
}

function kirim_invoice_email(array $pesanan): bool
{
    $emailConfig = konfigurasi_email();
    if ($emailConfig === null) {
        error_log('Gagal mengirim invoice: konfigurasi email (config/email.php atau SMTP_*) belum diisi.');
        return false;
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $emailConfig['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $emailConfig['username'];
        $mail->Password = $emailConfig['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $emailConfig['port'];

        $mail->CharSet = 'UTF-8';

        $mail->setFrom(
            $emailConfig['from_email'],
            $emailConfig['from_name']
        );

        $mail->addAddress(
            $pesanan['email_pelanggan'],
            $pesanan['nama_pelanggan']
        );

        $mail->isHTML(true);
        $mail->Subject = 'Invoice Pemesanan Quick Brew';

        $mail->Body = buat_template_invoice($pesanan);

        $mail->AltBody = 'Invoice pemesanan Quick Brew. '
            . 'Nomor pesanan: ' . $pesanan['nomor']
            . '. Total pembayaran: Rp '
            . number_format($pesanan['total_harga'], 0, ',', '.')
            . '. Status pembayaran: Lunas.';

        $mail->addEmbeddedImage(
            APP_ROOT . '/public/assets/images/logo.png',
            'quickbrew_logo',
            'logo.png'
        );
        
        $mail->send();

        return true;
    } catch (Exception $e) {
        error_log('Gagal mengirim invoice: ' . $mail->ErrorInfo);

        return false;
    }
}