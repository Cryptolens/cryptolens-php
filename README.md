# Cryptolens PHP

This repository contains functions for interacting with the Cryptolens
Web API from PHP. Currently only activation of keys is supported.

## Code example

```php
<?php
require_once('Cryptolens.php');

$activate = cryptolens_activate(
      // Access token
      'WyI0NjUiLCJBWTBGTlQwZm9WV0FyVnZzMEV1Mm9LOHJmRDZ1SjF0Vk52WTU0VzB2Il0='
      // Product Id
    , 3646
      // License Key
    , 'MPDWY-PQAOW-FKSCH-SGAAU'
      // Machine code
    , '289jf2afs3'
    );

// $activate is now a boolean indicating if the activation attempt was successful or not

?>
```

The code above uses our testing access token, product id, license key and machine code.
In a real values for you can be obtained as follows:

 * Access tokens can be created at https://app.cryptolens.io/User/AccessToken (remember to check 'Activate' and keep everything else unchanged)
 * The product id is found by selecting the relevant product from the list of products
   (https://app.cryptolens.io/Product), and then the product id is found above the list
   of keys.
 * The license key would be obtained from the user in an application dependant way.
 * Currently the PHP library does not compute the machine code, either the machine
   code can be computed by the application, or a dummy value can be used. In a future
   release the library itself will compute the machine code.

## Devolens License Server ML-DSA pilot

With PHP 8.4 or later and OpenSSL 3.5 or later, include `LicenseServerMlDsa.php` and call `cryptolens_verify_local_ml_dsa_license` with the response JSON, pinned public key PEM, product ID and license key.

Request the pilot format from the on-premises License Server with `LicenseFormat=MLDsaV1` on the form POST to `Activate` or `GetKey`. Apply the application's machine, lease and expiry rules to the authenticated claims. Existing RSA requests use the established SDK methods.

## Hosted ML-DSA licenses

Include `LicenseServerMlDsa.php` and call `cryptolens_activate_hosted_ml_dsa_license($token, $publisherKeyPem, $productId, $licenseKey, $machineCode)` or `cryptolens_get_hosted_ml_dsa_license($token, $publisherKeyPem, $productId, $licenseKey)`. Both return verified claims or `false`.

These methods send `LicenseFormat=MLDsaV1` to `https://api.cryptolens.io` and verify the response using your trusted publisher public key before returning claims. Use GetKey to retrieve license state without activating a device. Your application still applies its license policy to the verified claims.

### Verifying ML-DSA activation files

Call `cryptolens_verify_ml_dsa_activation_file` with the downloaded `.skm` path, the trusted publisher public key in SubjectPublicKeyInfo PEM, the expected product ID, and the expected license key. The file loader accepts files up to 8 MiB and returns the verified license claims.

For a response signed by a local License Server, use `cryptolens_verify_local_ml_dsa_license` with the trusted License Server response public key. If the server forwards a hosted response, verify it with the trusted publisher public key. Apply the application's expiry, machine, and lease rules to the authenticated claims.

## ML-DSA delegated login

Use `cryptolens_begin_ml_dsa_delegated_login($parentToken, $machineCode, $appName, $expires, $rawPublicKey, $sign)`. Supply an ephemeral raw ML-DSA-44 public key and a signer callback that accepts the proof bytes and a separate FIPS 204 context. For example, an OpenSSL 3.5+ signer can use the `context-string` option. Open the returned `approvalUrl` in the user's browser. Call the `complete` closure until it returns the token. Use `cryptolens_get_ml_dsa_delegated_licenses($token, $publisherPem, $machineCode)` to retrieve the verified collection.

Use a parent token authorized for delegated login. The approval opens in the user's browser, and only the requested GetLicenseKeys scope is included. The verified collection covers the license claims, authorized machines, and signing time. Existing RSA licensing calls keep their current behavior.


## ML-KEM offline usage uploads

Require `OfflineUsageMlKem.php` on 64-bit PHP 7.4 or newer with the OpenSSL and cURL extensions. The default encapsulation provider uses `openssl` 3.5 or newer on the executable search path. Call `cryptolens_create_ml_kem_usage_upload($pem, $productId, $licenseKey, $batchId, [['dataObjectId' => 123, 'increment' => 2]])`, then `cryptolens_submit_ml_kem_usage_upload($token, $upload)`. An optional encapsulation callback accepts the PEM and returns the binary shared secret and encapsulation as a two-element array.

Copy the offline usage encryption public key from the Devolens Security page. Use a new nonzero UUID for each batch of 1 to 1000 counter updates and keep the prepared upload for retries. Each entry contains a data object ID and a signed increment. Uploads go to the hosted API over HTTPS and require a token with the applicable increment or decrement scope. Check the API result and retain the batch until Devolens confirms success.
