<?php

// Verify signature and identity. The caller must enforce machine, expiry and lease policy.
function cryptolens_verify_local_ml_dsa_license($responseJson, $trustedPublicKeyPem, $productId, $licenseKey)
{
    $response = json_decode($responseJson, true);
    if (($response['result'] ?? null) !== 0 || !is_string($response['signedPayload'] ?? null)
            || !is_string($response['signature'] ?? null)) {
        return false;
    }
    $payload = base64_decode($response['signedPayload'], true);
    $signature = base64_decode($response['signature'], true);
    if ($payload === false || $signature === false || strlen($signature) !== 2420) {
        return false;
    }

    if (!preg_match('/\A-----BEGIN PUBLIC KEY-----\s+([A-Za-z0-9+\/=\s]+)-----END PUBLIC KEY-----\s*\z/',
                    trim($trustedPublicKeyPem), $pem)) {
        return false;
    }
    $der = base64_decode($pem[1], true);
    // RFC 9881 SubjectPublicKeyInfo header for a 1312-byte ML-DSA-44 key with absent parameters.
    $header = hex2bin('30820532300b06096086480165030403110382052100');
    if ($der === false || strlen($der) !== strlen($header) + 1312 || strpos($der, $header) !== 0) {
        return false;
    }

    $key = openssl_pkey_get_public($trustedPublicKeyPem);
    if ($key === false || openssl_verify($payload, $signature, $key, 0) !== 1) {
        return false;
    }

    $signed = json_decode($payload, true);
    $claims = $signed['license'] ?? null;
    if (($signed['format'] ?? null) !== 'MLDsaV1' || ($signed['algorithm'] ?? null) !== 'ML-DSA-44'
            || ($signed['keyId'] ?? null) !== hash('sha256', $der)
            || !is_int($claims['ProductId'] ?? null) || $claims['ProductId'] !== $productId
            || !is_string($claims['Key'] ?? null) || $claims['Key'] !== $licenseKey) {
        return false;
    }
    return $claims;
}
