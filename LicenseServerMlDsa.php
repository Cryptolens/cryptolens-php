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
    $parameters['token'] = $token;
    $parameters['ProductId'] = $productId;
    $parameters['Key'] = $licenseKey;
    $parameters['LicenseFormat'] = 'MLDsaV1';

    $curl = curl_init('https://api.cryptolens.io/api/key/' . $action);
    if ($curl === false) { return false; }

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($parameters, '', '&'),
        CURLOPT_FAILONERROR => true
    ]);
    $response = curl_exec($curl);
    curl_close($curl);
    if ($response === false) { return false; }

    return cryptolens_verify_local_ml_dsa_license($response, $trustedPublisherKeyPem, $productId, $licenseKey);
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

// The signer receives the exact proof bytes and a separate FIPS 204 context.
function cryptolens_begin_ml_dsa_delegated_login($parentToken, $machineCode, $appName, $expires, $rawPublicKey, callable $sign)
{
    $parent = json_decode(base64_decode($parentToken, true) ?: '', true);
    $tokenId = filter_var($parent[0] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
    if ($tokenId === false || !$machineCode || !$appName || !is_int($expires) || $expires <= 0
            || !is_string($rawPublicKey) || strlen($rawPublicKey) !== 1312) {
        throw new InvalidArgumentException('Invalid delegated authorization settings.');
    }

    $authorization = base64_encode(random_bytes(30));
    $query = http_build_query([
        'Algorithm'=>1, 'TokenId'=>$tokenId, 'MachineCode'=>$machineCode, 'VendorAppName'=>$appName,
        'Expires'=>$expires, 'PublicKey'=>base64_encode($rawPublicKey), 'AuthorizationToken'=>$authorization,
        'Scope'=>json_encode(['GetLicenseKeys'=>true])
    ], '', '&', PHP_QUERY_RFC3986);

    $consumed = false;
    $complete = function () use ($parentToken, $authorization, $sign, &$consumed) {
        if ($consumed) {
            throw new RuntimeException('The authorization approval was already used.');
        }

        $response = json_decode(cryptolens_delegated_ml_dsa_request('auth/GetChallenge', $parentToken,
            ['AuthorizationToken'=>$authorization]), true);
        if (($response['result'] ?? null) === 1 && ($response['message'] ?? '') === 'The authorization request could not be found.') {
            return null;
        }
        $challenge = base64_decode($response['challenge'] ?? '', true);
        if (($response['result'] ?? null) !== 0 || ($response['algorithm'] ?? null) !== 1 ||
                $challenge === false || strlen($challenge) !== 30) {
            throw new RuntimeException('Invalid ML-DSA approval challenge.');
        }
        $date = time();
        $proof = $sign($challenge . pack('P', $date), 'DevolensDelegatedAccessTokenV1');
        if (!is_string($proof) || strlen($proof) !== 2420) {
            throw new RuntimeException('The provider did not produce an ML-DSA-44 signature.');
        }
        $response = json_decode(cryptolens_delegated_ml_dsa_request('auth/GetToken', $parentToken, [
            'AuthorizationToken'=>$authorization, 'Date'=>$date, 'SignedChallenge'=>base64_encode($proof)
        ]), true);
        if (($response['result'] ?? null) !== 0 || !is_string($response['token'] ?? null) || $response['token'] === '') {
            throw new RuntimeException('Delegated authorization failed.');
        }
        $consumed = true;
        return $response['token'];
    };

    return ['approvalUrl'=>'https://app.cryptolens.io/User/AuthorizeApp?' . $query, 'complete'=>$complete];
}

function cryptolens_verify_ml_dsa_delegated_licenses($response, $publisherPem, $machineCode)
{
    $claims = cryptolens_verify_ml_dsa_envelope($response, $publisherPem, 'MLDsaLicenseKeysV1');
    $date = $claims['signDate'] ?? null;
    $devices = $claims['activatedMachineCodes'] ?? null;
    $licenses = $claims['licenses'] ?? null;
    $now = time();
    if (!is_int($date) || $date < $now - 300 || $date > $now + 30 ||
            !is_array($devices) || !array_is_list($devices) ||
            !is_array($licenses) || !array_is_list($licenses)) {
        return false;
    }
    foreach ($devices as $device) {
        if (!is_string($device)) { return false; }
    }
    if ($devices && !in_array($machineCode, $devices, true)) { return false; }
    foreach ($licenses as $license) {
        if (!is_int($license['ProductId'] ?? null) || $license['ProductId'] <= 0 ||
                !is_string($license['Key'] ?? null) || trim($license['Key']) === '') { return false; }
    }
    return $licenses;
}

function cryptolens_get_ml_dsa_delegated_licenses($token, $publisherPem, $machineCode)
{
    $response = cryptolens_delegated_ml_dsa_request('user/GetLicenseKeys', $token, [
        'MachineCode'=>$machineCode, 'LicenseFormat'=>'MLDsaV1'
    ]);
    return cryptolens_verify_ml_dsa_delegated_licenses($response, $publisherPem, $machineCode);
}

function cryptolens_delegated_ml_dsa_request($endpoint, $token, $parameters)
{
    if (!in_array($endpoint, ['auth/GetChallenge', 'auth/GetToken', 'user/GetLicenseKeys'], true)) {
        throw new InvalidArgumentException('Unsupported delegated endpoint.');
    }
    $curl = curl_init('https://api.cryptolens.io/api/' . $endpoint);
    $parameters['token'] = $token;
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_TIMEOUT=>15,
        CURLOPT_POSTFIELDS=>http_build_query($parameters, '', '&'),
        CURLOPT_FOLLOWLOCATION=>false
    ]);
    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($status !== 200 || !is_string($response) || strlen($response) > 8 * 1024 * 1024) {
        throw new RuntimeException('The delegated request failed.');
    }
    return $response;
}

// Verify signature and identity. The caller must enforce machine, expiry and lease policy.
function cryptolens_verify_local_ml_dsa_license($responseJson, $trustedPublicKeyPem, $productId, $licenseKey)
{
    $signed = cryptolens_verify_ml_dsa_envelope($responseJson, $trustedPublicKeyPem, 'MLDsaV1');
    $claims = $signed['license'] ?? null;
    if (!is_int($claims['ProductId'] ?? null) || $claims['ProductId'] !== $productId
            || !is_string($claims['Key'] ?? null) || $claims['Key'] !== $licenseKey) {
        return false;
    }
    return $claims;
}

function cryptolens_verify_ml_dsa_envelope($responseJson, $trustedPublicKeyPem, $format)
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

    if ($format === 'MLDsaLicenseKeysV1') {
        $shape = json_decode($payload);
        if (!is_array($shape->activatedMachineCodes ?? null) || !is_array($shape->licenses ?? null)) {
            return false;
        }
    }

    $signed = json_decode($payload, true);
    if (($signed['format'] ?? null) !== $format || ($signed['algorithm'] ?? null) !== 'ML-DSA-44'
            || ($signed['keyId'] ?? null) !== hash('sha256', $der)) {
        return false;
    }
    return $signed;
}
