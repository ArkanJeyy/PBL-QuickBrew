<?php

final class MenuImageHelper
{
    private const MAX_SIZE = 2 * 1024 * 1024;

    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public static function upload(array $file): array
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        // Validasi status upload.
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException(
                'Foto menu wajib diunggah.',
                400
            );
        }

        if (in_array($error, [
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE
        ], true)) {
            throw new InvalidArgumentException(
                'Ukuran foto maksimal 2 MB.',
                413
            );
        }

        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException(
                'Upload foto tidak berhasil.',
                400
            );
        }

        $tmpName = $file['tmp_name'] ?? null;

        if (!is_string($tmpName) || !is_uploaded_file($tmpName)) {
            throw new InvalidArgumentException(
                'File upload tidak valid.',
                400
            );
        }

        // Validasi ukuran file sebenarnya.
        $size = filesize($tmpName);

        if ($size === false || $size <= 0) {
            throw new InvalidArgumentException(
                'File foto kosong atau tidak valid.',
                400
            );
        }

        if ($size > self::MAX_SIZE) {
            throw new InvalidArgumentException(
                'Ukuran foto maksimal 2 MB.',
                413
            );
        }

        // Validasi MIME berdasarkan isi file.
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpName);

        if (!isset(self::ALLOWED_MIME[$mime])) {
            throw new InvalidArgumentException(
                'Format foto harus JPG, PNG, atau WEBP.',
                415
            );
        }

        // Pastikan file memiliki struktur gambar yang dikenali.
        $imageInfo = @getimagesize($tmpName);

        if (
            $imageInfo === false ||
            ($imageInfo['mime'] ?? null) !== $mime
        ) {
            throw new InvalidArgumentException(
                'File bukan gambar yang valid.',
                415
            );
        }

        // Tentukan direktori penyimpanan.
        $directory = APP_ROOT . '/public/assets/images/menu/';

        if (!is_dir($directory)) {
            if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException(
                    'Direktori penyimpanan foto tidak dapat dibuat.'
                );
            }
        }

        if (!is_writable($directory)) {
            throw new RuntimeException(
                'Direktori penyimpanan foto tidak dapat ditulis.'
            );
        }

        // Nama file dibuat oleh server, bukan dari nama asli.
        $extension = self::ALLOWED_MIME[$mime];

        do {
            $filename = 'menu-' . bin2hex(random_bytes(16))
                . '.' . $extension;

            $destination = $directory . $filename;
        } while (file_exists($destination));

        // Simpan file.
        if (!move_uploaded_file($tmpName, $destination)) {
            throw new RuntimeException(
                'Foto menu gagal disimpan.'
            );
        }

        return [
            'filename' => $filename,
            'image'    => 'images/menu/' . $filename,
            'mime'     => $mime,
            'size'     => $size,
        ];
    }
}