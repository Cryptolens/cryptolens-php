<?php

/**
 * Encapsulate with OpenSSL 3.5+ without writing the shared secret to disk.
 * The CLI streams the shared secret on stdout and writes the public ciphertext.
 */
function cryptolens_openssl_ml_kem_768_encapsulate(string $publicKeyPem): array
{
    $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cryptolens-' . bin2hex(random_bytes(16));
    if (!mkdir($directory, 0700)) {
        throw new RuntimeException('Could not create an offline usage work directory.');
    }
    $publicKey = $directory . DIRECTORY_SEPARATOR . 'public.pem';
    $encapsulation = $directory . DIRECTORY_SEPARATOR . 'encapsulation.bin';
    try {
        if (file_put_contents($publicKey, $publicKeyPem) === false) {
            throw new RuntimeException('Could not write the offline usage public key.');
        }
        $process = proc_open(
            ['openssl', 'pkeyutl', '-encap', '-pubin', '-inkey', $publicKey, '-out', $encapsulation, '-secret', '-'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $directory
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start OpenSSL for offline usage encryption.');
        }
        fclose($pipes[0]);
        $secret = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || !is_file($encapsulation)) {
            throw new RuntimeException('ML-KEM-768 encapsulation requires OpenSSL 3.5 or later.');
        }
        return [$secret, file_get_contents($encapsulation)];
    } finally {
        if (is_file($publicKey)) {
            unlink($publicKey);
        }
        if (is_file($encapsulation)) {
            unlink($encapsulation);
        }
        rmdir($directory);
    }
}

function cryptolens_create_ml_kem_usage_upload(
    string $publicKeyPem,
    int $productId,
    string $licenseKey,
    string $batchId,
    array $entries,
    ?callable $encapsulate = null
): array {
    $format = 'MLKem768Aes256GcmV1';
    if ($productId <= 0 || $productId > 2147483647 || trim($licenseKey) === ''
        || !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $batchId)
        || $batchId === '00000000-0000-0000-0000-000000000000'
        || count($entries) < 1 || count($entries) > 1000) {
        throw new InvalidArgumentException('Invalid offline usage batch.');
    }
    $values = [];
    foreach ($entries as $entry) {
        if (!is_array($entry) || !is_int($entry['dataObjectId'] ?? null) || $entry['dataObjectId'] <= 0
            || !is_int($entry['increment'] ?? null) || $entry['increment'] < -2147483647
            || $entry['increment'] > 2147483647) {
            throw new InvalidArgumentException('Invalid offline usage entry.');
        }
        $values[] = ['dataObjectId' => $entry['dataObjectId'], 'increment' => $entry['increment']];
    }
    if (!preg_match('/\A-----BEGIN PUBLIC KEY-----\s+([A-Za-z0-9+\/=\s]+)-----END PUBLIC KEY-----\z/', trim($publicKeyPem), $match)) {
        throw new InvalidArgumentException('Expected an ML-KEM-768 public key in PEM format.');
    }
    $der = base64_decode($match[1], true);
    if ($der === false || strlen($der) !== 1206
        || bin2hex(substr($der, 0, 22)) !== '308204b2300b0609608648016503040402038204a100') {
        throw new InvalidArgumentException('Expected an ML-KEM-768 public key in PEM format.');
    }

    $plaintext = json_encode(['batchId' => strtolower($batchId), 'entries' => $values], JSON_THROW_ON_ERROR);
    $nonce = random_bytes(12);
    [$secret, $encapsulation] = ($encapsulate ?? 'cryptolens_openssl_ml_kem_768_encapsulate')($publicKeyPem);
    try {
        if (!is_string($secret) || strlen($secret) !== 32
            || !is_string($encapsulation) || strlen($encapsulation) !== 1088) {
            throw new RuntimeException('Invalid ML-KEM-768 encapsulation.');
        }
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $secret, OPENSSL_RAW_DATA, $nonce, $tag,
            $format . "\n" . $productId . "\n" . $licenseKey, 16);
        if ($ciphertext === false) {
            throw new RuntimeException('Could not encrypt offline usage.');
        }
        return [
            'ProductId' => $productId,
            'Key' => $licenseKey,
            'DataFormat' => $format,
            'Data' => base64_encode($encapsulation . $nonce . $ciphertext . $tag),
        ];
    } finally {
        if (is_string($secret) && function_exists('sodium_memzero')) {
            sodium_memzero($secret);
        }
    }
}

function cryptolens_submit_ml_kem_usage_upload(string $token, array $upload): array
{
    $handle = curl_init('https://api.cryptolens.io/api/data/UploadValuesToKey');
    if ($handle === false) {
        throw new RuntimeException('Could not initialize the offline usage request.');
    }
    try {
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'token' => $token,
                'ProductId' => $upload['ProductId'],
                'Key' => $upload['Key'],
                'DataFormat' => 'MLKem768Aes256GcmV1',
                'Data' => $upload['Data'],
            ], '', '&'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        if ($response === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('Offline usage upload failed with HTTP status ' . $status . '.');
        }
        return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } finally {
        curl_close($handle);
    }
}
