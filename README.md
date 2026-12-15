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

## Choose the signature algorithm in configuration

The configured Activate and GetKey methods return verified claims. When the signature algorithm is omitted, the configured client detects it from the public key. RSA uses PEM. To use ML-DSA-44, supply the trusted public key as a PEM string or a single line of standard Base64 containing its DER SubjectPublicKeyInfo, without the PEM header and footer. The existing ML-DSA verification helpers accept both key encodings.

Replace the example strings with your trusted public key, access token, and license key. Set the machine code and product ID for your application. For on-premises licensing, set `serverUrl` to the local License Server address, such as `http://licenses.internal:8080`. Use the publisher key for hosted or relayed signatures and the server response key for locally signed licenses. Apply the application's machine, expiry and lease policy after verification.

`CryptolensKeyClient` selects the online algorithm from the trusted key. Use RSA PEM for RSA or a PEM or one-line key for ML-DSA-44. The file loader in this example expects an ML-DSA file and verifies the expected product ID and license key. Use the existing RSA offline verification path for RSA files. Check each result for `false` before using it.

Call the operation you need. Activate can assign a device, GetKey reads the license, and loading a file works offline.

```php
require_once 'ConfiguredKey.php';

$publicKey = 'YOUR_ONE_LINE_ML_DSA_44_PUBLIC_KEY';
$token = 'YOUR_ACTIVATE_AND_GET_KEY_ACCESS_TOKEN';
$key = 'YOUR_LICENSE_KEY';
$productId = 1234;

$client = new CryptolensKeyClient($publicKey);
$activated = $client->activate($token, $productId, $key, $machineCode);
$current = $client->getKey($token, $productId, $key);
$loaded = cryptolens_verify_ml_dsa_activation_file(
    'license.skm', $publicKey, $productId, $key
);
```

### Verifying ML-DSA activation files

Call `cryptolens_verify_ml_dsa_activation_file` with the downloaded `.skm` path, the trusted publisher public key in SubjectPublicKeyInfo PEM, the expected product ID, and the expected license key. The file loader accepts files up to 8 MiB and returns the verified license claims.

For a response signed by a local License Server, use `cryptolens_verify_local_ml_dsa_license` with the trusted License Server response public key. If the server forwards a hosted response, verify it with the trusted publisher public key. Apply the application's expiry, machine, and lease rules to the authenticated claims.
