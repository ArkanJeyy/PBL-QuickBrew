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

/**
 * Kirim invoice melalui Brevo HTTP API (port 443 HTTPS, aman untuk PaaS yang memblokir SMTP 587/465).
 */
function kirim_invoice_brevo(
    array $pesanan,
    string $apiKey,
    string $fromEmail,
    string $fromName
): bool {
    $html = buat_template_invoice($pesanan);
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== '' && !preg_match('/[\r\n\s\/]/', $host)) {
        $scheme  = (defined('TRUSTED_PROXY') && TRUSTED_PROXY)
            || (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            ? 'https'
            : 'http';
        $logoUrl = $scheme . '://' . $host . '/assets/images/logo-transparan.png';
        $html    = str_replace('cid:quickbrew_logo', htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'), $html);
    }

    $textContent = 'Invoice pemesanan Quick Brew. '
        . 'Nomor pesanan: ' . $pesanan['nomor']
        . '. Total pembayaran: Rp '
        . number_format($pesanan['total_harga'], 0, ',', '.')
        . '. Status pembayaran: Lunas.';

    $payload = json_encode([
        'sender' => [
            'email' => $fromEmail,
            'name'  => $fromName !== '' ? $fromName : 'Quick Brew',
        ],
        'to' => [[
            'email' => (string) $pesanan['email_pelanggan'],
            'name'  => trim((string) ($pesanan['nama_pelanggan'] ?? '')) ?: (string) $pesanan['email_pelanggan'],
        ]],
        'subject'     => 'Invoice Pemesanan Quick Brew',
        'htmlContent' => $html,
        'textContent' => $textContent,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    if ($ch === false) {
        error_log('Gagal mengirim invoice Brevo: curl_init gagal.');
        return false;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTPHEADER     => [
            'accept: application/json',
            'content-type: application/json',
            'api-key: ' . $apiKey,
        ],
    ]);

    $response = curl_exec($ch);
    $errno    = curl_errno($ch);
    $errStr   = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0 || $httpCode < 200 || $httpCode >= 300) {
        error_log(sprintf(
            'Gagal mengirim invoice Brevo (HTTP %d, errno %d): %s %s',
            $httpCode,
            $errno,
            $errStr,
            is_string($response) ? $response : ''
        ));
        return false;
    }

    return true;
}

function kirim_invoice_email(array $pesanan): bool
{
    if (function_exists('env') && strtolower(trim((string) env('EMAIL_ENABLED', 'true'))) === 'false') {
        return false;
    }

    $emailConfig = konfigurasi_email();
    $brevoKey    = function_exists('env') ? trim((string) env('BREVO_API_KEY', '')) : '';

    if ($brevoKey !== '') {
        $fromEmail = trim((string) (function_exists('env') ? env('SMTP_FROM_EMAIL', '') : ''));
        if ($fromEmail === '' && $emailConfig !== null) {
            $fromEmail = $emailConfig['from_email'];
        }
        $fromName = trim((string) (function_exists('env') ? env('SMTP_FROM_NAME', '') : ''));
        if ($fromName === '' && $emailConfig !== null) {
            $fromName = $emailConfig['from_name'];
        }

        if ($fromEmail !== '') {
            return kirim_invoice_brevo(
                $pesanan,
                $brevoKey,
                $fromEmail,
                $fromName !== '' ? $fromName : 'Quick Brew'
            );
        }
    }

    if ($emailConfig === null) {
        error_log('Gagal mengirim invoice: konfigurasi email (config/email.php, SMTP_*, atau BREVO_API_KEY) belum diisi.');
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
        $mail->Timeout = 5;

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
            APP_ROOT . '/public/assets/images/logo-transparan.png',
            'quickbrew_logo',
            'logo-transparan.png'
        );
        
        $mail->send();

        return true;
    } catch (Exception $e) {
        error_log('Gagal mengirim invoice: ' . $mail->ErrorInfo);

        return false;
    }
}