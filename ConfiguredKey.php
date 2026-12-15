<?php

require_once __DIR__ . '/LicenseServerMlDsa.php';

/** Activates or retrieves licenses with a configured trusted signing key. */
final class CryptolensKeyClient
{
    private $publicKey;
    private $algorithm;
    private $serverUrl;

    public function __construct($publicKey, $signatureAlgorithm = null, $serverUrl = 'https://api.cryptolens.io')
    {
        if ($signatureAlgorithm === null) {
            if (cryptolens_ml_dsa_44_public_key_der($publicKey) !== false) {
                $signatureAlgorithm = 'ml-dsa-44';
            } else {
                $key = is_string($publicKey) ? openssl_pkey_get_public($publicKey) : false;
                if ($key === false || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA) {
                    throw new InvalidArgumentException('Supply a trusted RSA or ML-DSA-44 public key.');
                }
                $signatureAlgorithm = 'rsa';
            }
        }
        $parts = parse_url($serverUrl);
        if (!in_array($signatureAlgorithm, ['rsa', 'ml-dsa-44'], true)
                || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('Supply a supported signature algorithm and HTTP or HTTPS base URL.');
        }
        $this->publicKey = $publicKey;
        $this->algorithm = $signatureAlgorithm;
        $this->serverUrl = rtrim($serverUrl, '/');
    }

    public function activate($token, $productId, $licenseKey, $machineCode, $floatingTimeInterval = 0)
    {
        return $this->request('Activate', $token, $productId, $licenseKey,
            ['MachineCode' => $machineCode, 'FloatingTimeInterval' => $floatingTimeInterval]);
    }

    public function getKey($token, $productId, $licenseKey)
    {
        return $this->request('GetKey', $token, $productId, $licenseKey, []);
    }

    private function request($action, $token, $productId, $licenseKey, $parameters)
    {
        $parameters += ['token' => $token, 'ProductId' => $productId, 'Key' => $licenseKey];
        $mlDsa = $this->algorithm === 'ml-dsa-44';
        if ($mlDsa) {
            $der = cryptolens_ml_dsa_44_public_key_der($this->publicKey);
            if ($der === false || cryptolens_import_ml_dsa_public_key($der) === false) { return false; }
        } else {
            $key = openssl_pkey_get_public($this->publicKey);
            if ($key === false || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA) { return false; }
        }

        $parameters += $mlDsa ? ['LicenseFormat' => 'MLDsaV1'] :
            ['Sign' => 'true', 'SignMethod' => 1, 'ModelVersion' => 3];
        $response = cryptolens_request_signed_license($this->serverUrl, $action, $parameters);
        if ($response === false) { return false; }
        if ($mlDsa) {
            return cryptolens_verify_local_ml_dsa_license($response, $this->publicKey, $productId, $licenseKey);
        }

        $envelope = json_decode($response, true);
        $status = $envelope['result'] ?? $envelope['Result'] ?? null;
        $encodedPayload = $envelope['licenseKey'] ?? $envelope['LicenseKey'] ?? null;
        $encodedSignature = $envelope['signature'] ?? $envelope['Signature'] ?? null;
        if ($status !== 0 || !is_string($encodedPayload) || !is_string($encodedSignature)) {
            return false;
        }
        $payload = base64_decode($encodedPayload, true);
        $signature = base64_decode($encodedSignature, true);
        if ($payload === false || $signature === false
                || openssl_verify($payload, $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            return false;
        }
        $claims = json_decode($payload, true);
        if (($claims['ProductId'] ?? null) !== $productId || ($claims['Key'] ?? null) !== $licenseKey) {
            return false;
        }
        return $claims;
    }
}
