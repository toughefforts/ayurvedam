<?php

/** Validate the uploaded bytes as well as the file extension before storage. */
function upload_matches_allowed_mime(array $file, array $mimeByExtension, int $maxBytes): bool
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return false;
    }

    $temporaryPath = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

    if (
        $temporaryPath === ''
        || !is_uploaded_file($temporaryPath)
        || $size <= 0
        || $size > $maxBytes
        || !isset($mimeByExtension[$extension])
        || !function_exists('finfo_open')
    ) {
        return false;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $actualMime = $finfo ? finfo_file($finfo, $temporaryPath) : false;
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowedMimes = (array) $mimeByExtension[$extension];
    return is_string($actualMime) && in_array($actualMime, $allowedMimes, true);
}
