<?php

function cryptolens_activate_hosted_ml_dsa_license($token, $trustedPublisherKeyPem, $productId, $licenseKey, $machineCode)
{
    return cryptolens_request_hosted_ml_dsa_license('Activate', $token, $trustedPublisherKeyPem,
        $productId, $licenseKey, ['MachineCode' => $machineCode]);
}

function cryptolens_get_hosted_ml_dsa_license($token, $trustedPublisherKeyPem, $productId, $licenseKey)
{
    return cryptolens_request_hosted_ml_dsa_license('GetKey', $token, $trustedPublisherKeyPem,
        $productId, $licenseKey, []);
}

function cryptolens_request_hosted_ml_dsa_license($action, $token, $trustedPublisherKeyPem, $productId, $licenseKey, $parameters)
{
    if ($action !== 'Activate' && $action !== 'GetKey') { return false; }
    $der = cryptolens_ml_dsa_44_public_key_der($trustedPublisherKeyPem);
    if ($der === false || cryptolens_import_ml_dsa_public_key($der) === false) { return false; }

    $parameters['token'] = $token;
    $parameters['ProductId'] = $productId;
    $parameters['Key'] = $licenseKey;
    $parameters['LicenseFormat'] = 'MLDsaV1';

    $response = cryptolens_request_signed_license('https://api.cryptolens.io', $action, $parameters);
    return $response === false ? false
        : cryptolens_verify_local_ml_dsa_license($response, $trustedPublisherKeyPem, $productId, $licenseKey);
}

function cryptolens_request_signed_license($serverUrl, $action, $parameters)
{
    $curl = curl_init($serverUrl . '/api/key/' . $action);
    if ($curl === false) { return false; }

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($parameters, '', '&'),
        CURLOPT_FAILONERROR => true
    ]);
    $response = curl_exec($curl);
    curl_close($curl);
    return $response;
}

// Read a hosted .skm file and verify it with the trusted publisher key.
function cryptolens_verify_ml_dsa_activation_file($path, $trustedPublisherKeyPem, $productId, $licenseKey)
{
    if (!stream_is_local($path) || !is_file($path)) { return false; }
    $maxSize = 8 * 1024 * 1024;
    $json = file_get_contents($path, false, null, 0, $maxSize + 1);
    if ($json === false || strlen($json) > $maxSize) { return false; }

    return cryptolens_verify_local_ml_dsa_license($json, $trustedPublisherKeyPem, $productId, $licenseKey);
}

// Return the canonical DER only for a recognized ML-DSA-44 public key.
function cryptolens_ml_dsa_44_public_key_der($publicKey)
{
    if (!is_string($publicKey)) { return false; }
    $keyText = trim($publicKey);
    if (str_starts_with($keyText, '-----BEGIN')) {
        if (!preg_match('/\A-----BEGIN PUBLIC KEY-----\s+([A-Za-z0-9+\/=\s]+)-----END PUBLIC KEY-----\s*\z/',
                        $keyText, $pem)) {
            return false;
        }
        $keyText = preg_replace('/\s+/', '', $pem[1]);
    }
    $der = base64_decode($keyText, true);
    if ($der === false || base64_encode($der) !== $keyText) {
        return false;
    }
    // RFC 9881 SubjectPublicKeyInfo header for a 1312-byte ML-DSA-44 key with absent parameters.
    $header = hex2bin('30820532300b06096086480165030403110382052100');
    if ($der === false || strlen($der) !== strlen($header) + 1312 || strpos($der, $header) !== 0) {
        return false;
    }
    return $der;
}

function cryptolens_import_ml_dsa_public_key($der)
{
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
    return openssl_pkey_get_public($pem);
}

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

    $der = cryptolens_ml_dsa_44_public_key_der($trustedPublicKeyPem);
    if ($der === false) { return false; }
    $key = cryptolens_import_ml_dsa_public_key($der);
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
